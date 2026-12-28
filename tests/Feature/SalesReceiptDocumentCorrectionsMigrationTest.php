<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

trait UsesPrivateReceiptMigrationDatabase
{
    /** @return array{} */
    protected function setUpTraits(): array
    {
        if (self::receiptMigrationScratch() === false) {
            self::markTestSkipped('Provide a private, network-disabled MySQL 8.4+ scratch instance.');
        }

        // The global Feature hooks seed permissions on SQLite. Do not use their reset command.
        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));
        self::assertNull(config('database.connections.sqlite.url'));
        self::assertSame(0, Artisan::call('migrate', ['--database' => 'sqlite', '--path' => [
            'database/migrations/2025_07_06_153117_create_permission_tables.php',
            'database/migrations/2025_07_08_030009_add_category_column_to_permissions_table.php',
        ]]));

        return [];
    }

    private static function receiptMigrationScratch(): string|false
    {
        return getenv('RECEIPT_MIGRATION_MYSQL_SCRATCH');
    }
}

abstract class SalesReceiptDocumentCorrectionsMigrationTest extends TestCase
{
    use UsesPrivateReceiptMigrationDatabase;

    final public static function connectToPrivateDatabase(): Connection
    {
        $scratch = self::receiptMigrationScratch();
        if ($scratch === false) {
            self::fail('The private MySQL scratch directory is missing.');
        }
        $socket = $scratch . '/mysql.sock';
        expect($scratch)->toMatch('#^/tmp/sales49\.[a-zA-Z0-9]+$#');
        expect(fileperms($scratch) & 0777)->toBe(0700);
        expect(filetype($socket))->toBe('socket');

        $pdo = new PDO('mysql:unix_socket=' . $socket, 'root', '');
        $statement = $pdo->query('SELECT VERSION() AS version, @@socket AS socket, @@datadir AS directory,
            @@skip_networking AS networking_disabled, @@default_storage_engine AS engine');
        if ($statement === false) {
            self::fail('Cannot inspect the private MySQL instance.');
        }
        $server = $statement->fetch(PDO::FETCH_ASSOC);
        expect($server['version'])->not->toContain('MariaDB');
        expect(version_compare($server['version'], '8.4.0', '>='))->toBeTrue();
        expect($server)->toMatchArray([
            'socket' => $socket, 'directory' => $scratch . '/data/', 'networking_disabled' => 1, 'engine' => 'InnoDB',
        ]);

        $database = 'receipt_migration_' . bin2hex(random_bytes(8));
        $pdo->exec('CREATE DATABASE ' . $database);
        config(['database.connections.receipt_migration' => [
            'driver' => 'mysql', 'unix_socket' => $socket, 'database' => $database,
            'username' => 'root', 'password' => '', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci',
            'strict' => true, 'prefix' => '',
        ]]);
        $connection = DB::connection('receipt_migration');
        expect((array) $connection->selectOne('SELECT DATABASE() AS db, @@socket AS socket, @@foreign_key_checks AS fk'))
            ->toBe(['db' => $database, 'socket' => $socket, 'fk' => 1]);

        return $connection;
    }
}

uses(UsesPrivateReceiptMigrationDatabase::class);

const RECEIPT_CORRECTION_TABLE = 'sales_receipt_document_corrections';
const RECEIPT_CORRECTION_MIGRATION = '2026_12_28_120000_create_or_complete_sales_receipt_document_corrections_table';
const RECEIPT_CORRECTION_LEGACY_FK = 'sales_receipt_document_corrections_sales_receipt_id_foreign';

/** @param array{'--path'?: list<string>} $options */
function migrateReceiptSchema(array $options = []): int
{
    return Artisan::call('migrate', ['--database' => 'receipt_migration', ...$options]);
}

function prepareReceiptMigrationParents(Connection $db): void
{
    $migrations = glob('database/migrations/*.php');
    if ($migrations === false) {
        TestCase::fail('Cannot list the baseline receipt migrations.');
    }
    $baseline = array_filter($migrations, fn (string $path): bool => basename($path, '.php') !== RECEIPT_CORRECTION_MIGRATION);
    expect(migrateReceiptSchema(['--path' => array_values($baseline)]))->toBe(0);
    seedReceiptMigrationParents($db);
}

function seedReceiptMigrationParents(Connection $db): void
{
    $db->table('users')->insert(['id' => 17, 'first_name' => 'Test', 'last_name' => 'Actor',
        'email' => 'actor@example.test', 'username' => 'synthetic', 'password' => 'fixture']);
    $db->table('stores')->insert(['id' => 18, 'name' => 'Synthetic', 'code' => 'T']);
    $db->table('cash_registers')->insert(['id' => 19, 'store_id' => 18, 'name' => 'Synthetic', 'code' => 'T']);
    $db->table('cash_register_shifts')->insert(['id' => 20, 'cash_register_id' => 19, 'user_id' => 17]);
    $db->table('sales_orders')->insert(['id' => 21, 'store_id' => 18, 'user_id' => 17]);
    $db->table('sales_receipts')->insert([
        'id' => 22, 'operation_id' => '00000000-0000-4000-8000-000000000001', 'operation_fingerprint' => str_repeat('a', 64),
        'sales_order_id' => 21, 'user_id' => 17, 'cash_register_shift_id' => 20, 'receiving_store_id' => 18,
        'payment_method' => 'cash', 'received_amount' => '10.00', 'settlement_rounding' => '0', 'excess_amount' => '0',
        'monetary_precision' => 2, 'effective_business_date' => '2026-12-27', 'registered_at' => '2026-12-27 12:00:00',
    ]);
}

function createReceiptCorrectionFixture(Connection $db, string $state): void
{
    // The observed failure was after the receipt FK, before the remaining keys and unique indexes.
    // Reproduce its resulting schema directly, never replay the failed migration.
    $db->statement('CREATE TABLE sales_receipt_document_corrections (
        id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
        sales_receipt_id bigint unsigned NOT NULL, cash_register_shift_id bigint unsigned NOT NULL,
        actor_id bigint unsigned NOT NULL, version int unsigned NOT NULL, operation_id char(36) NOT NULL,
        operation_fingerprint char(64) NOT NULL, reference varchar(255) NOT NULL, reason text NOT NULL,
        proof_mime varchar(32) NOT NULL, proof_data mediumtext NOT NULL, created_at timestamp(6) NOT NULL,
        CONSTRAINT ' . RECEIPT_CORRECTION_LEGACY_FK . ' FOREIGN KEY (sales_receipt_id) REFERENCES sales_receipts (id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    if ($state === 'complete') {
        $db->statement('ALTER TABLE sales_receipt_document_corrections
            ADD CONSTRAINT fixture_shift_fk FOREIGN KEY (cash_register_shift_id) REFERENCES cash_register_shifts (id) ON DELETE RESTRICT,
            ADD CONSTRAINT fixture_actor_fk FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE RESTRICT,
            ADD UNIQUE KEY fixture_version_unique (sales_receipt_id, version), ADD UNIQUE KEY fixture_operation_unique (operation_id)');
    }
    if ($state === 'wrong column') {
        $db->statement('ALTER TABLE sales_receipt_document_corrections MODIFY proof_data text NOT NULL');
    }
    if ($state === 'ascii reason') {
        $db->statement('ALTER TABLE sales_receipt_document_corrections MODIFY reason TEXT CHARACTER SET ascii NOT NULL');
    }
    $row = receiptCorrectionRow();
    if ($state === 'orphan') {
        $row['actor_id'] = 999;
    }
    $db->table(RECEIPT_CORRECTION_TABLE)->insert($row);
    if ($state === 'duplicate') {
        $db->table(RECEIPT_CORRECTION_TABLE)->insert([...$row, 'id' => 24]);
    }
}

/** @return array<string, int|string> */
function receiptCorrectionRow(): array
{
    return [
        'id' => 23, 'sales_receipt_id' => 22, 'cash_register_shift_id' => 20, 'actor_id' => 17, 'version' => 1,
        'operation_id' => '00000000-0000-4000-8000-000000000002', 'operation_fingerprint' => str_repeat('b', 64),
        'reference' => 'SYNTHETIC-1', 'reason' => 'Synthetic correction', 'proof_mime' => 'image/png',
        'proof_data' => 'synthetic bytes', 'created_at' => '2026-12-27 12:00:00.123456',
    ];
}

function receiptCorrectionDefinition(Connection $db): string
{
    return ((array) $db->selectOne('SHOW CREATE TABLE ' . RECEIPT_CORRECTION_TABLE))['Create Table'];
}

it('migrates and keeps one of each required receipt correction constraint on rerun', function (string $state) {
    $db = SalesReceiptDocumentCorrectionsMigrationTest::connectToPrivateDatabase();
    if ($state === 'clean') {
        expect(migrateReceiptSchema())->toBe(0);
    } else {
        prepareReceiptMigrationParents($db);
        createReceiptCorrectionFixture($db, $state);
        $before = receiptCorrectionDefinition($db);
        expect(migrateReceiptSchema())->toBe(0);
        expect((array) $db->table(RECEIPT_CORRECTION_TABLE)->sole())->toMatchArray(receiptCorrectionRow());
        if ($state === 'complete') {
            expect(receiptCorrectionDefinition($db))->toBe($before);
        }
    }
    expect(Artisan::output())->toContain(RECEIPT_CORRECTION_MIGRATION, 'DONE');
    $schema = $db->getSchemaBuilder();
    $foreignKeys = $schema->getForeignKeys(RECEIPT_CORRECTION_TABLE);
    expect($foreignKeys)->toHaveCount(3);
    $expected = [
        'sales_receipt_id' => ['sales_receipts', $state === 'clean' ? 'srdc_receipt_fk' : RECEIPT_CORRECTION_LEGACY_FK],
        'cash_register_shift_id' => ['cash_register_shifts', $state === 'complete' ? 'fixture_shift_fk' : 'srdc_shift_fk'],
        'actor_id' => ['users', $state === 'complete' ? 'fixture_actor_fk' : 'srdc_actor_fk'],
    ];
    foreach ($foreignKeys as $key) {
        [$target, $name] = $expected[$key['columns'][0]];
        expect($key)->toMatchArray([
            'name' => $name, 'foreign_table' => $target, 'foreign_columns' => ['id'], 'on_delete' => 'restrict',
        ]);
        expect($key['columns'])->toHaveCount(1);
    }
    $unique = array_filter($schema->getIndexes(RECEIPT_CORRECTION_TABLE), fn (array $index): bool => $index['unique']);
    expect(array_column($unique, 'columns'))->toEqualCanonicalizing([['id'], ['operation_id'], ['sales_receipt_id', 'version']]);
    $definition = receiptCorrectionDefinition($db);
    expect($definition)->toContain('ENGINE=InnoDB');
    expect(migrateReceiptSchema())->toBe(0);
    expect(mb_trim(Artisan::output()))->toBe('INFO  Nothing to migrate.');
    expect(receiptCorrectionDefinition($db))->toBe($definition);
    expect($db->table('migrations')->where('migration', RECEIPT_CORRECTION_MIGRATION)->count())->toBe(1);

    $row = receiptCorrectionRow();
    if ($state === 'clean') {
        seedReceiptMigrationParents($db);
        $db->table(RECEIPT_CORRECTION_TABLE)->insert($row);
    }
    $newRow = [...$row, 'id' => 24, 'version' => 2, 'operation_id' => '00000000-0000-4000-8000-000000000003'];
    foreach (['sales_receipt_id', 'cash_register_shift_id', 'actor_id'] as $column) {
        expect(fn () => $db->table(RECEIPT_CORRECTION_TABLE)->insert([...$newRow, $column => 999]))
            ->toThrow(fn (QueryException $error) => expect($error->errorInfo[1] ?? null)->toBe(1452));
    }
    foreach (['version', 'operation_id'] as $column) {
        expect(fn () => $db->table(RECEIPT_CORRECTION_TABLE)->insert([...$newRow, $column => $row[$column]]))
            ->toThrow(fn (QueryException $error) => expect($error->errorInfo[1] ?? null)->toBe(1062));
    }
    expect((array) $db->table(RECEIPT_CORRECTION_TABLE)->sole())->toMatchArray($row);
})->with(['clean', 'partial', 'complete']);

it('preserves the normal clean SQLite migrate path used by the application test suite', function () {
    expect(Artisan::call('migrate', ['--database' => 'sqlite']))->toBe(0);
    $schema = DB::connection('sqlite')->getSchemaBuilder();
    expect($schema->getForeignKeys(RECEIPT_CORRECTION_TABLE))->toHaveCount(3);
    expect($schema->hasIndex(RECEIPT_CORRECTION_TABLE, ['operation_id'], 'unique'))->toBeTrue();
    expect($schema->hasIndex(RECEIPT_CORRECTION_TABLE, ['sales_receipt_id', 'version'], 'unique'))->toBeTrue();
});

it('rejects incompatible corrections without changing schema, rows, or migration history', function (string $state, string $reason) {
    $db = SalesReceiptDocumentCorrectionsMigrationTest::connectToPrivateDatabase();
    prepareReceiptMigrationParents($db);
    createReceiptCorrectionFixture($db, $state);
    $before = receiptCorrectionDefinition($db);
    $rows = $db->table(RECEIPT_CORRECTION_TABLE)->orderBy('id')->get()->all();
    $receipts = $db->table('sales_receipts')->orderBy('id')->get()->all();
    $ledger = $db->table('migrations')->orderBy('id')->get()->all();
    if ($state === 'ascii reason') {
        expect(fn () => $db->statement("UPDATE sales_receipt_document_corrections SET reason = 'corrección' WHERE id = 23"))
            ->toThrow(fn (QueryException $error) => expect($error->errorInfo[1] ?? null)->toBe(1366));
    }
    expect(fn () => migrateReceiptSchema())->toThrow(function (LogicException $error) use ($reason): void {
        expect($error->getMessage())->toBe('Cannot migrate receipt document corrections: ' . $reason . '.');
    });
    expect(receiptCorrectionDefinition($db))->toBe($before);
    expect($db->table(RECEIPT_CORRECTION_TABLE)->orderBy('id')->get()->all())->toEqual($rows);
    expect($db->table('sales_receipts')->orderBy('id')->get()->all())->toEqual($receipts);
    expect($db->table('migrations')->orderBy('id')->get()->all())->toEqual($ledger);
})->with([
    'wrong column' => ['wrong column', 'incompatible columns'],
    'ascii reason' => ['ascii reason', 'incompatible character set for reason (ascii; expected utf8mb4)'],
    'orphan' => ['orphan', 'orphaned actor_id'],
    'duplicate' => ['duplicate', 'duplicate operation_id'],
]);
