<?php

declare(strict_types=1);

use App\Support\CatalogIdentityKey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PRODUCT_INDEX = 'products_brand_normalized_name_unique';

    private const IDENTIFIER_INDEX = 'product_variants_identifier_key_unique';

    private const BARCODE_INDEX = 'product_variants_barcode_key_unique';

    private const OLD_INDEX = 'product_variants_identifier_unique';

    public function up(): void
    {
        $this->guard();
        $indexes = $this->indexes();
        if (! $indexes[self::OLD_INDEX] && (! $indexes[self::PRODUCT_INDEX] || ! $indexes[self::IDENTIFIER_INDEX] || ! $indexes[self::BARCODE_INDEX])) {
            throw new RuntimeException('Catalog identity index checkpoint is incomplete; keep writers fenced.');
        }

        try {
            $this->reconcile();
        } catch (Throwable) {
            throw new RuntimeException('Catalog identity reconciliation failed; keep writers fenced and investigate without exposing catalog data.');
        }

        if (! $indexes[self::PRODUCT_INDEX]) {
            $this->ddl(fn () => Schema::table('products', fn (Blueprint $table) => $table->unique(['brand_id', 'normalized_name'], self::PRODUCT_INDEX)));
        }
        if (! $indexes[self::IDENTIFIER_INDEX]) {
            $this->ddl(fn () => Schema::table('product_variants', fn (Blueprint $table) => $table->unique('identifier_key', self::IDENTIFIER_INDEX)));
        }
        if (! $indexes[self::BARCODE_INDEX]) {
            $this->ddl(fn () => Schema::table('product_variants', fn (Blueprint $table) => $table->unique('barcode_key', self::BARCODE_INDEX)));
        }

        $indexes = $this->indexes();
        if (! $indexes[self::PRODUCT_INDEX] || ! $indexes[self::IDENTIFIER_INDEX] || ! $indexes[self::BARCODE_INDEX]) {
            throw new RuntimeException('Catalog identity indexes were not verified; keep writers fenced.');
        }
        if ($indexes[self::OLD_INDEX]) {
            $this->ddl(fn () => Schema::table('product_variants', fn (Blueprint $table) => $table->dropUnique(self::OLD_INDEX)));
        }
        if ($this->indexes()[self::OLD_INDEX]) {
            throw new RuntimeException('Obsolete identifier index remains; keep writers fenced.');
        }
    }

    public function down(): void
    {
        $this->guard();
        $indexes = $this->indexes();
        if (! $indexes[self::OLD_INDEX] && (! $indexes[self::PRODUCT_INDEX] || ! $indexes[self::IDENTIFIER_INDEX] || ! $indexes[self::BARCODE_INDEX])) {
            throw new RuntimeException('Catalog identity rollback checkpoint is incompatible; keep writers fenced.');
        }
        if (DB::table('product_variants')->whereNotNull('identifier')->select('identifier')->groupBy('identifier')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Catalog identity rollback is incompatible with existing identifiers; forward-only operator repair is required.');
        }

        if (DB::connection()->getDriverName() === 'mysql' && $indexes[self::PRODUCT_INDEX]) {
            if (! $this->brandSupportIndexExists()) {
                $this->ddl(fn () => Schema::table('products', fn (Blueprint $table) => $table->index('brand_id', 'products_brand_id_foreign')));
            }
            if (! $this->brandSupportIndexExists()) {
                throw new RuntimeException('Product brand support index was not verified; keep writers fenced.');
            }
        }

        if (! $indexes[self::OLD_INDEX]) {
            $this->ddl(fn () => Schema::table('product_variants', fn (Blueprint $table) => $table->unique('identifier', self::OLD_INDEX)));
        }
        if (! $this->indexes()[self::OLD_INDEX]) {
            throw new RuntimeException('Original identifier index was not verified; keep writers fenced.');
        }

        if ($indexes[self::PRODUCT_INDEX]) {
            $this->ddl(fn () => Schema::table('products', fn (Blueprint $table) => $table->dropUnique(self::PRODUCT_INDEX)));
        }
        if ($indexes[self::IDENTIFIER_INDEX]) {
            $this->ddl(fn () => Schema::table('product_variants', fn (Blueprint $table) => $table->dropUnique(self::IDENTIFIER_INDEX)));
        }
        if ($indexes[self::BARCODE_INDEX]) {
            $this->ddl(fn () => Schema::table('product_variants', fn (Blueprint $table) => $table->dropUnique(self::BARCODE_INDEX)));
        }

        $indexes = $this->indexes();
        if (! $indexes[self::OLD_INDEX] || $indexes[self::PRODUCT_INDEX] || $indexes[self::IDENTIFIER_INDEX] || $indexes[self::BARCODE_INDEX]) {
            throw new RuntimeException('Catalog identity rollback was not verified; keep writers fenced.');
        }
    }

    /**
     * This operator assertion is not evidence of a fence or rollout approval.
     * Production use additionally requires CAT-11 or equivalent compatibility
     * evidence, separate rollout authorization, and an actual fence on all writers.
     */
    private function guard(): void
    {
        if (getenv('CATALOG_IDENTITY_WRITERS_FENCED') !== '1') {
            throw new RuntimeException('Catalog identity enforcement requires a verified writer fence.');
        }

        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Unsupported catalog identity database driver.');
        }

        foreach (['products' => ['normalized_name' => 2304], 'product_variants' => ['identifier_key' => 200, 'barcode_key' => 400]] as $table => $columns) {
            foreach ($columns as $column => $length) {
                if (DB::connection()->getDriverName() === 'mysql') {
                    $rows = DB::select('SELECT COLUMN_TYPE AS column_type, IS_NULLABLE AS is_nullable FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);
                    $valid = count($rows) === 1 && mb_strtolower((string) $rows[0]->column_type) === "varbinary({$length})" && $rows[0]->is_nullable === 'YES';
                } else {
                    $rows = DB::select('SELECT type, [notnull] AS not_null FROM pragma_table_info(?) WHERE name = ?', [$table, $column]);
                    $valid = count($rows) === 1 && mb_strtoupper((string) $rows[0]->type) === 'BLOB' && (int) $rows[0]->not_null === 0;
                }
                if (! $valid) {
                    throw new RuntimeException('Catalog identity column metadata is incompatible.');
                }
            }
        }
    }

    /**
     * Return whether an index exists; reject a same-named index with different
     * semantics rather than treating it as a completed DDL checkpoint.
     *
     * @param  list<string>  $columns
     */
    private function indexExists(string $table, string $name, array $columns): bool
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            $rows = DB::select(
                'SELECT SEQ_IN_INDEX AS seq_no, COLUMN_NAME AS column_name, NON_UNIQUE AS non_unique, SUB_PART AS sub_part, EXPRESSION AS expression_value, COLLATION AS direction, INDEX_TYPE AS index_type, IS_VISIBLE AS is_visible FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? ORDER BY SEQ_IN_INDEX',
                [$table, $name],
            );

            if ($rows === []) {
                return false;
            }

            if (count($rows) !== count($columns)) {
                throw new RuntimeException('Catalog identity index metadata is incompatible.');
            }

            foreach ($rows as $i => $row) {
                if ((int) $row->seq_no !== $i + 1 || $row->column_name !== $columns[$i]
                    || (int) $row->non_unique !== 0 || $row->sub_part !== null
                    || $row->expression_value !== null || $row->direction !== 'A'
                    || mb_strtoupper((string) $row->index_type) !== 'BTREE' || $row->is_visible !== 'YES') {
                    throw new RuntimeException('Catalog identity index metadata is incompatible.');
                }
            }

            return true;
        }

        $indexes = DB::select('SELECT name, [unique] AS is_unique, origin, partial FROM pragma_index_list(?) WHERE name = ?', [$table, $name]);
        if ($indexes === []) {
            return false;
        }

        if (count($indexes) !== 1 || (int) $indexes[0]->is_unique !== 1
            || $indexes[0]->origin !== 'c' || (int) $indexes[0]->partial !== 0) {
            throw new RuntimeException('Catalog identity index metadata is incompatible.');
        }

        $rows = DB::select('SELECT seqno, cid, name, [desc] AS descending, coll FROM pragma_index_xinfo(?) WHERE [key] = 1 ORDER BY seqno', [$name]);
        if (count($rows) !== count($columns)) {
            throw new RuntimeException('Catalog identity index metadata is incompatible.');
        }

        foreach ($rows as $i => $row) {
            if ((int) $row->seqno !== $i || (int) $row->cid < 0 || $row->name !== $columns[$i]
                || (int) $row->descending !== 0 || mb_strtoupper((string) $row->coll) !== 'BINARY') {
                throw new RuntimeException('Catalog identity index metadata is incompatible.');
            }
        }

        return true;
    }

    /** @return array<string, bool> */
    private function indexes(): array
    {
        return [
            self::PRODUCT_INDEX => $this->indexExists('products', self::PRODUCT_INDEX, ['brand_id', 'normalized_name']),
            self::IDENTIFIER_INDEX => $this->indexExists('product_variants', self::IDENTIFIER_INDEX, ['identifier_key']),
            self::BARCODE_INDEX => $this->indexExists('product_variants', self::BARCODE_INDEX, ['barcode_key']),
            self::OLD_INDEX => $this->indexExists('product_variants', self::OLD_INDEX, ['identifier']),
        ];
    }

    private function brandSupportIndexExists(): bool
    {
        $rows = DB::select(
            'SELECT SEQ_IN_INDEX AS seq_no, COLUMN_NAME AS column_name, NON_UNIQUE AS non_unique, SUB_PART AS sub_part, EXPRESSION AS expression_value, COLLATION AS direction, INDEX_TYPE AS index_type, IS_VISIBLE AS is_visible FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? ORDER BY SEQ_IN_INDEX',
            ['products', 'products_brand_id_foreign'],
        );

        if ($rows === []) {
            return false;
        }

        if (count($rows) !== 1
            || (int) $rows[0]->seq_no !== 1 || $rows[0]->column_name !== 'brand_id'
            || (int) $rows[0]->non_unique !== 1 || $rows[0]->sub_part !== null
            || $rows[0]->expression_value !== null || $rows[0]->direction !== 'A'
            || mb_strtoupper((string) $rows[0]->index_type) !== 'BTREE' || $rows[0]->is_visible !== 'YES') {
            throw new RuntimeException('Product brand support index metadata is incompatible; keep writers fenced.');
        }

        return true;
    }

    private function reconcile(): void
    {
        DB::transaction(function (): void {
            $invalid = DB::table('products as p')
                ->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')
                ->leftJoin('measurement_units as u', 'u.id', '=', 'p.measurement_unit_id')
                ->where(function ($query): void {
                    $query->whereNull('p.name')->orWhereNull('b.id')->orWhereNull('u.id')
                        ->orWhereNotExists(function ($category): void {
                            $category->selectRaw('1')->from('category_product as cp')
                                ->join('categories as c', 'c.id', '=', 'cp.category_id')
                                ->whereColumn('cp.product_id', 'p.id');
                        });
                })->exists();
            if ($invalid) {
                throw new RuntimeException('Catalog identity reconciliation found incomplete or invalid products.');
            }

            DB::table('products')->select(['id', 'name'])->orderBy('id')->chunkById(500, function ($products): void {
                foreach ($products as $product) {
                    $key = CatalogIdentityKey::productName($product->name);
                    if ($key === null || $key === '' || mb_strlen($key, '8bit') > 2304) {
                        throw new RuntimeException('Catalog identity reconciliation found an invalid product key.');
                    }
                    DB::table('products')->where('id', $product->id)->update(['normalized_name' => $key]);
                }
            });

            DB::table('product_variants')->select(['id', 'identifier', 'barcode'])->orderBy('id')->chunkById(500, function ($variants): void {
                foreach ($variants as $variant) {
                    $identifier = CatalogIdentityKey::code($variant->identifier);
                    $barcode = CatalogIdentityKey::code($variant->barcode);
                    if (($identifier !== null && mb_strlen($identifier, '8bit') > 200) || ($barcode !== null && mb_strlen($barcode, '8bit') > 400)) {
                        throw new RuntimeException('Catalog identity reconciliation found an invalid code key.');
                    }
                    DB::table('product_variants')->where('id', $variant->id)->update([
                        'identifier_key' => $identifier,
                        'barcode_key' => $barcode,
                    ]);
                }
            });

            if (DB::table('products')->whereNull('normalized_name')->exists()
                || DB::table('product_variants')->where(function ($query): void {
                    $query->where(function ($q): void {
                        $q->whereNotNull('identifier')->whereNull('identifier_key');
                    })->orWhere(function ($q): void {
                        $q->whereNotNull('barcode')->whereNull('barcode_key');
                    })->orWhere(function ($q): void {
                        $q->whereNull('identifier')->whereNotNull('identifier_key');
                    })->orWhere(function ($q): void {
                        $q->whereNull('barcode')->whereNotNull('barcode_key');
                    });
                })->exists()
                || DB::table('products')->select(['brand_id', 'normalized_name'])->groupBy('brand_id', 'normalized_name')->havingRaw('COUNT(*) > 1')->exists()
                || DB::table('product_variants')->whereNotNull('identifier_key')->select('identifier_key')->groupBy('identifier_key')->havingRaw('COUNT(*) > 1')->exists()
                || DB::table('product_variants')->whereNotNull('barcode_key')->select('barcode_key')->groupBy('barcode_key')->havingRaw('COUNT(*) > 1')->exists()) {
                throw new RuntimeException('Catalog identity reconciliation found incomplete or conflicting keys.');
            }
        });
    }

    private function ddl(Closure $operation): void
    {
        try {
            $operation();
        } catch (Throwable) {
            throw new RuntimeException('Catalog identity DDL failed; keep writers fenced and inspect the schema checkpoint.');
        }
    }
};
