<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\CatalogIdentityKey;
use Illuminate\Database\Connection;
use RuntimeException;

final class CatalogIdentityHealthService
{
    private const INDEXES = [
        'products_brand_normalized_name_unique' => ['products', ['brand_id', 'normalized_name']],
        'product_variants_identifier_key_unique' => ['product_variants', ['identifier_key']],
        'product_variants_barcode_key_unique' => ['product_variants', ['barcode_key']],
        'product_variants_identifier_unique' => ['product_variants', ['identifier']],
    ];

    /** @return array<string, int> */
    public function scan(Connection $db, bool $after = false): array
    {
        $this->metadata($db, $after);
        $counts = [
            'products_without_live_brand' => 0,
            'products_without_live_base_unit' => 0,
            'products_without_live_category' => 0,
            'products_with_mixed_category_links' => 0,
            'invalid_identity_keys' => 0,
            'identity_conflicts' => 0,
        ];
        $names = [];
        foreach ($db->table('products as p')->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')
            ->leftJoin('measurement_units as u', 'u.id', '=', 'p.measurement_unit_id')
            ->select('p.id', 'p.name', 'p.brand_id', 'p.normalized_name', 'b.deleted_at as brand_deleted', 'b.id as live_brand_id',
                'u.deleted_at as unit_deleted', 'u.id as live_unit_id')->orderBy('p.id')->cursor() as $product) {
            $counts['products_without_live_brand'] += (int) ($product->live_brand_id === null || $product->brand_deleted !== null);
            $counts['products_without_live_base_unit'] += (int) ($product->live_unit_id === null || $product->unit_deleted !== null);
            $categories = $db->table('category_product as cp')->join('categories as c', 'c.id', '=', 'cp.category_id')
                ->where('cp.product_id', $product->id)->selectRaw('SUM(c.deleted_at IS NULL) AS live_count, SUM(c.deleted_at IS NOT NULL) AS retired_count')->firstOrFail();
            $live = (int) $categories->live_count;
            $retired = (int) $categories->retired_count;
            $counts['products_without_live_category'] += (int) ($live === 0);
            $counts['products_with_mixed_category_links'] += (int) ($live > 0 && $retired > 0);
            $key = CatalogIdentityKey::productName($product->name);
            if ($key === null || $key === '' || mb_strlen($key, '8bit') > 2304 || ($after && $key !== $product->normalized_name)) {
                $counts['invalid_identity_keys']++;

                continue;
            }
            $encoded = base64_encode((string) $product->brand_id . "\0" . $key);
            $counts['identity_conflicts'] += (int) isset($names[$encoded]);
            $names[$encoded] = true;
        }
        $codes = ['identifier' => [], 'barcode' => []];
        foreach ($db->table('product_variants')->select('identifier', 'barcode', 'identifier_key', 'barcode_key')->cursor() as $variant) {
            foreach (['identifier' => 200, 'barcode' => 400] as $field => $limit) {
                $key = CatalogIdentityKey::code($variant->$field);
                $keyField = $field . '_key';
                if (($key !== null && mb_strlen($key, '8bit') > $limit) || ($after && $key !== $variant->$keyField)) {
                    $counts['invalid_identity_keys']++;

                    continue;
                }
                if ($key !== null) {
                    $encoded = base64_encode($key);
                    $counts['identity_conflicts'] += (int) isset($codes[$field][$encoded]);
                    $codes[$field][$encoded] = true;
                }
            }
        }

        return $counts;
    }

    /** @param array<string, int> $counts */
    public function blocked(array $counts): bool
    {
        unset($counts['products_with_mixed_category_links']);

        return array_sum($counts) !== 0;
    }

    private function metadata(Connection $db, bool $after): void
    {
        foreach (['products' => ['normalized_name' => 2304], 'product_variants' => ['identifier_key' => 200, 'barcode_key' => 400]] as $table => $columns) {
            foreach ($columns as $column => $length) {
                $rows = $db->select('SELECT COLUMN_TYPE AS type, IS_NULLABLE AS nullable, EXTRA AS extra, GENERATION_EXPRESSION AS generation_expression FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);
                if (count($rows) !== 1 || mb_strtolower($rows[0]->type) !== "varbinary($length)" || $rows[0]->nullable !== 'YES'
                    || ! is_string($rows[0]->extra) || ! is_string($rows[0]->generation_expression)
                    || $rows[0]->generation_expression !== ''
                    || preg_match('/(?:^|\s)(?:STORED|VIRTUAL)\s+GENERATED(?:\s|$)/i', $rows[0]->extra) !== 0) {
                    throw new RuntimeException('metadata');
                }
            }
        }
        foreach (self::INDEXES as $name => [$table, $columns]) {
            $rows = $db->select('SELECT SEQ_IN_INDEX AS seq_no, COLUMN_NAME AS col, NON_UNIQUE AS non_unique, SUB_PART AS sub_part, EXPRESSION AS expr, COLLATION AS direction, INDEX_TYPE AS type, IS_VISIBLE AS visible FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? ORDER BY SEQ_IN_INDEX', [$table, $name]);
            $required = $after ? $name !== 'product_variants_identifier_unique' : $name === 'product_variants_identifier_unique';
            if (($required && count($rows) !== count($columns)) || (! $required && $rows !== [])) {
                throw new RuntimeException('metadata');
            }
            foreach ($rows as $i => $row) {
                if ((int) $row->seq_no !== $i + 1 || $row->col !== $columns[$i] || (int) $row->non_unique !== 0
                    || $row->sub_part !== null || $row->expr !== null || $row->direction !== 'A'
                    || mb_strtoupper($row->type) !== 'BTREE' || $row->visible !== 'YES') {
                    throw new RuntimeException('metadata');
                }
            }
        }
        $checkpoint = $db->table('migrations')->where('migration', '2026_12_04_120100_enforce_catalog_identity_keys')->count();
        if ($checkpoint !== ($after ? 1 : 0)) {
            throw new RuntimeException('metadata');
        }
    }
}
