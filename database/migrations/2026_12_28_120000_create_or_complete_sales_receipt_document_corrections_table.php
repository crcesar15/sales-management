<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TABLE = 'sales_receipt_document_corrections';

    private const CHARSET = 'utf8mb4';

    private const COLUMNS = [
        'id' => 'bigint unsigned',
        'sales_receipt_id' => 'bigint unsigned',
        'cash_register_shift_id' => 'bigint unsigned',
        'actor_id' => 'bigint unsigned',
        'version' => 'int unsigned',
        'operation_id' => 'char(36)',
        'operation_fingerprint' => 'char(64)',
        'reference' => 'varchar(255)',
        'reason' => 'text',
        'proof_mime' => 'varchar(32)',
        'proof_data' => 'mediumtext',
        'created_at' => 'timestamp(6)',
    ];

    private const FOREIGN_KEYS = [
        'sales_receipt_id' => ['sales_receipts', 'srdc_receipt_fk'],
        'cash_register_shift_id' => ['cash_register_shifts', 'srdc_shift_fk'],
        'actor_id' => ['users', 'srdc_actor_fk'],
    ];

    private const UNIQUE_KEYS = [
        'srdc_operation_unique' => ['operation_id'],
        'receipt_document_correction_version_unique' => ['sales_receipt_id', 'version'],
    ];

    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = $db->getSchemaBuilder();

        // Preserve clean installs in the project's SQLite test suite; recovery is MySQL-only.
        if ($db->getDriverName() === 'sqlite' && ! $schema->hasTable(self::TABLE)) {
            $this->createInSqlite($db);

            return;
        }
        if ($db->getDriverName() !== 'mysql' || (int) $db->scalar('SELECT @@foreign_key_checks') !== 1) {
            $this->reject('recovery requires MySQL with foreign key checks enabled');
        }

        $database = $db->getDatabaseName();
        foreach (self::FOREIGN_KEYS as [$parent]) {
            $id = $schema->hasTable($parent) ? collect($schema->getColumns($parent))->firstWhere('name', 'id') : null;
            if ($this->engine($db, $parent) !== 'InnoDB' || ($id['type'] ?? null) !== 'bigint unsigned'
                || $id['nullable'] || ! $schema->hasIndex($parent, ['id'], 'primary')) {
                $this->reject("incompatible prerequisite {$parent}.id");
            }
        }

        $foreignClauses = [];
        foreach (self::FOREIGN_KEYS as $column => [$parent, $name]) {
            $foreignClauses[$column] = "CONSTRAINT {$name} FOREIGN KEY ({$column}) REFERENCES {$parent} (id) ON DELETE RESTRICT";
        }
        $uniqueClauses = [];
        foreach (self::UNIQUE_KEYS as $name => $columns) {
            $uniqueClauses[] = "UNIQUE KEY {$name} (" . implode(', ', $columns) . ')';
        }

        $engine = $this->engine($db, self::TABLE);
        if ($engine === null) {
            $definitions = [];
            foreach (self::COLUMNS as $name => $type) {
                $definitions[] = "`{$name}` {$type} NOT NULL" . ($name === 'id' ? ' AUTO_INCREMENT PRIMARY KEY' : '');
            }
            $db->statement('CREATE TABLE ' . self::TABLE . ' (' . implode(', ', [...$definitions, ...$foreignClauses, ...$uniqueClauses])
                . ') ENGINE=InnoDB DEFAULT CHARACTER SET ' . self::CHARSET . ' COLLATE utf8mb4_unicode_ci');

            return;
        }
        if ($engine !== 'InnoDB') {
            $this->reject('existing table is not InnoDB');
        }

        $columns = [];
        foreach ($db->select('SELECT COLUMN_NAME AS name, COLUMN_TYPE AS type, IS_NULLABLE AS nullable, COLUMN_DEFAULT AS default_value,
            EXTRA AS extra, CHARACTER_SET_NAME AS character_set FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$database, self::TABLE]) as $column) {
            if ($column->nullable !== 'NO' || $column->default_value !== null || $column->extra !== ($column->name === 'id' ? 'auto_increment' : '')) {
                $this->reject('incompatible columns');
            }
            // A textual column can override the table's UTF-8 default.
            if ($column->character_set !== null && $column->character_set !== self::CHARSET) {
                $this->reject("incompatible character set for {$column->name} ({$column->character_set}; expected " . self::CHARSET . ')');
            }
            $columns[$column->name] = $column->type;
        }
        // Compare the column map without depending on the metadata row order.
        $expectedColumns = self::COLUMNS;
        ksort($columns);
        ksort($expectedColumns);
        if ($columns !== $expectedColumns) {
            $this->reject('incompatible columns');
        }

        $keys = [];
        foreach ($schema->getForeignKeys(self::TABLE) as $key) {
            $column = $key['columns'][0];
            if ($key['columns'] !== [$column] || isset($keys[$column]) || ! isset(self::FOREIGN_KEYS[$column])
                || $key['foreign_schema'] !== $database || $key['foreign_table'] !== self::FOREIGN_KEYS[$column][0]
                || $key['foreign_columns'] !== ['id'] || $key['on_delete'] !== 'restrict'
                || ! in_array($key['on_update'], ['restrict', 'no action'], true)) {
                $this->reject('incompatible foreign keys');
            }
            $keys[$column] = $key['name'];
        }

        $unique = [];
        $nonUnique = [];
        foreach ($db->select('SELECT INDEX_NAME AS name, NON_UNIQUE AS non_unique, COLUMN_NAME AS column_name, SUB_PART AS prefix_length,
            IS_VISIBLE AS visible, INDEX_TYPE AS type FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY INDEX_NAME, SEQ_IN_INDEX', [$database, self::TABLE]) as $index) {
            if ($index->prefix_length !== null || $index->visible !== 'YES' || $index->type !== 'BTREE' || $index->column_name === null) {
                $this->reject('incompatible indexes');
            }
            if ($index->non_unique) {
                $nonUnique[$index->name][] = $index->column_name;
            } else {
                $unique[$index->name][] = $index->column_name;
            }
        }
        if (($unique['PRIMARY'] ?? null) !== ['id']) {
            $this->reject('incompatible primary key');
        }
        unset($unique['PRIMARY']);
        $uniqueColumns = array_values($unique);
        $requiredUniqueColumns = array_values(self::UNIQUE_KEYS);
        sort($uniqueColumns);
        sort($requiredUniqueColumns);
        if (count($keys) === count(self::FOREIGN_KEYS) && $uniqueColumns === $requiredUniqueColumns) {
            return;
        }

        // The original CREATE completed, but the second FK failed before either unique index was added.
        $legacyKey = 'sales_receipt_document_corrections_sales_receipt_id_foreign';
        if ($keys !== ['sales_receipt_id' => $legacyKey] || $nonUnique !== [$legacyKey => ['sales_receipt_id']] || $unique !== []) {
            $this->reject('existing table is neither the observed partial schema nor a compatible complete schema');
        }

        foreach (self::FOREIGN_KEYS as $column => [$parent]) {
            if ($db->table(self::TABLE . ' as correction')->leftJoin($parent . ' as parent', 'parent.id', '=', 'correction.' . $column)
                ->whereNull('parent.id')->exists()) {
                $this->reject('orphaned ' . $column);
            }
        }
        foreach (self::UNIQUE_KEYS as $keyColumns) {
            if ($db->table(self::TABLE)->select($keyColumns)->groupBy($keyColumns)->havingRaw('COUNT(*) > 1')->exists()) {
                $this->reject('duplicate ' . implode(', ', $keyColumns));
            }
        }

        unset($foreignClauses['sales_receipt_id']);
        // One InnoDB DDL statement: a failure cannot leave only some of the new constraints installed.
        $db->statement('ALTER TABLE ' . self::TABLE . ' ADD ' . implode(', ADD ', [...$foreignClauses, ...$uniqueClauses]));
    }

    public function down(): void
    {
        throw new LogicException('Receipt documentary history is forward-only.');
    }

    private function engine(Connection $db, string $table): ?string
    {
        $row = $db->selectOne('SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [$db->getDatabaseName(), $table]);

        return $row === null ? null : ($row->engine ?? 'not a base table');
    }

    private function createInSqlite(Connection $db): void
    {
        $db->getSchemaBuilder()->create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            foreach (self::FOREIGN_KEYS as $column => [$parent, $name]) {
                $table->foreignId($column)->constrained($parent, indexName: $name)->restrictOnDelete();
            }
            $table->unsignedInteger('version');
            $table->uuid('operation_id');
            $table->char('operation_fingerprint', 64);
            $table->string('reference');
            $table->text('reason');
            $table->string('proof_mime', 32);
            $table->mediumText('proof_data');
            $table->timestamp('created_at', 6);
            foreach (self::UNIQUE_KEYS as $name => $columns) {
                $table->unique($columns, $name);
            }
        });
    }

    private function reject(string $reason): never
    {
        throw new LogicException('Cannot migrate receipt document corrections: ' . $reason . '.');
    }
};
