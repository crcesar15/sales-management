<?php

declare(strict_types=1);

namespace App\Http\Resources\ActivityLog;

use App\Enums\AdjustmentReason;
use App\Enums\CashMovementType;
use App\Enums\CashRegisterShiftStatus;
use App\Enums\CashRegisterStatus;
use App\Enums\DiscountType;
use App\Enums\MarginType;
use App\Enums\PaymentMethod;
use App\Enums\PurchaseOrderReceiptStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Enums\UserLocale;
use App\Enums\UserTheme;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MeasurementUnit;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Support\Collection;

final class ActivityLogProjection
{
    /**
     * Exact fixed action descriptions safe for both display and search.
     *
     * @var list<string>
     */
    public const SAFE_DESCRIPTIONS = [
        'created',
        'updated',
        'deleted',
        'restored',
        'closed',
        'cancelled',
        'completed',
        'marked as paid',
        'opening_inventory_finalized',
        'status_changed',
        'user_assigned',
        'user_removed',
        'store_assigned',
        'store_removed',
        'Cost changes reviewed',
        'Sales receipt reassigned',
    ];

    /**
     * Reviewed status values across audited modules (enums + StockTransferService states).
     *
     * @var list<string>
     */
    private const REVIEWED_STATUS_VALUES = [
        'active',
        'inactive',
        'archived',
        'pending',
        'requested',
        'picked',
        'in_transit',
        'received',
        PurchaseOrderStatus::DRAFT->value,
        PurchaseOrderStatus::APPROVED->value,
        PurchaseOrderStatus::CLOSED->value,
        PurchaseOrderStatus::CANCELLED->value,
        SalesOrderStatus::VALIDATED->value,
        SalesOrderStatus::FULFILLED->value,
        SalesOrderStatus::COMPLETED->value,
        CashRegisterShiftStatus::OPEN->value,
        CashRegisterShiftStatus::FORCED_CLOSE->value,
        PurchaseOrderReceiptStatus::NOT_RECEIVED->value,
        PurchaseOrderReceiptStatus::PARTIALLY_RECEIVED->value,
        PurchaseOrderReceiptStatus::FULLY_RECEIVED->value,
        SalesOrderPaymentStatus::PARTIALLY_PAID->value,
        SalesOrderPaymentStatus::PAID->value,
        SalesOrderPaymentStatus::VOIDED->value,
    ];

    /**
     * Verified ReplacementCostEvent.source values from ReplacementCostService.
     *
     * @var list<string>
     */
    private const REPLACEMENT_COST_SOURCES = [
        'manual_selection',
        'purchase_order',
        'catalog',
        'legacy',
    ];

    /**
     * Verified Batch.cost_source values from StockAdjustmentService, ReceptionOrderService, and StockTransferService.
     *
     * @var list<string>
     */
    private const BATCH_COST_SOURCES = [
        'opening_inventory',
        'purchase_receipt',
        'transfer',
    ];

    /**
     * Verified Catalog.payment_terms values from StoreCatalogRequest, UpdateCatalogRequest, and Vendor requests.
     *
     * @var list<string>
     */
    private const CATALOG_PAYMENT_TERMS = [
        'immediate',
        'credit',
        'both',
    ];

    /**
     * Bounded allowlist of reviewed `(subject, field)` pairs eligible for value-free
     * human-text change markers on `updated` events with top-level `old`/`attributes` diffs.
     *
     * @var array<class-string, list<string>>
     */
    private const SUBJECT_TEXT_CHANGE_FIELDS = [
        User::class => ['first_name', 'last_name', 'email', 'username', 'phone'],
        Brand::class => ['name'],
        Category::class => ['name'],
        MeasurementUnit::class => ['name', 'abbreviation'],
    ];

    /**
     * Explicit allowlist of reviewed diff fields verified from model fillable/casts/logging
     * with positively verified non-prose representations.
     *
     * @var array<string, string>
     */
    private const SAFE_DIFF_FIELD_TYPES = [
        // Value-free security & boolean flags
        'password_changed' => 'bool',
        'is_active' => 'bool',
        'is_default' => 'bool',
        'is_paid' => 'bool',
        'is_outdated' => 'bool',
        'is_tax_exempt' => 'bool',
        'has_expiration' => 'bool',
        'reference_outdated' => 'bool',
        'pricing_reference' => 'bool',
        'track_inventory' => 'bool',
        'allow_negative_stock' => 'bool',
        'tax_inclusive' => 'bool',

        // Reviewed identifiers
        'id' => 'int',
        'user_id' => 'int',
        'store_id' => 'int',
        'from_store_id' => 'int',
        'to_store_id' => 'int',
        'vendor_id' => 'int',
        'customer_id' => 'int',
        'brand_id' => 'int',
        'category_id' => 'int',
        'catalog_id' => 'int',
        'product_id' => 'int',
        'product_variant_id' => 'int',
        'pricing_catalog_id' => 'int',
        'replacement_cost_event_id' => 'int',
        'measurement_unit_id' => 'int',
        'unit_id' => 'int',
        'sale_unit_id' => 'int',
        'purchase_order_id' => 'int',
        'purchase_order_item_id' => 'int',
        'sales_order_id' => 'int',
        'sales_order_item_id' => 'int',
        'sales_order_payment_id' => 'int',
        'reception_order_id' => 'int',
        'reception_order_product_id' => 'int',
        'reception_order_batch_allocation_id' => 'int',
        'cash_register_id' => 'int',
        'cash_register_shift_id' => 'int',
        'batch_id' => 'int',
        'source_batch_id' => 'int',
        'stock_transfer_id' => 'int',
        'requested_by' => 'int',
        'fulfilled_by' => 'int',
        'approved_by' => 'int',
        'reviewed_by' => 'int',
        'created_by' => 'int',
        'updated_by' => 'int',

        // Numeric stock, quantity, cost, price, and financial fields
        'quantity' => 'numeric',
        'quantity_change' => 'numeric',
        'quantity_requested' => 'numeric',
        'quantity_sent' => 'numeric',
        'quantity_received' => 'numeric',
        'initial_quantity' => 'numeric',
        'remaining_quantity' => 'numeric',
        'missing_quantity' => 'numeric',
        'sold_quantity' => 'numeric',
        'transferred_quantity' => 'numeric',
        'purchase_unit_quantity' => 'numeric',
        'loose_unit_quantity' => 'numeric',
        'base_quantity' => 'numeric',
        'minimum_order_quantity' => 'int',
        'minimum_stock_level' => 'int',
        'lead_time_days' => 'int',
        'sort_order' => 'int',
        'stock' => 'numeric',
        'current_stock' => 'numeric',
        'min_stock' => 'numeric',
        'max_stock' => 'numeric',
        'reserved_stock' => 'numeric',
        'available_stock' => 'numeric',
        'received_quantity' => 'numeric',
        'ordered_quantity' => 'numeric',
        'returned_quantity' => 'numeric',
        'delta' => 'numeric',
        'quantity_delta' => 'numeric',
        'cost' => 'numeric',
        'previous_cost' => 'numeric',
        'purchase_price' => 'numeric',
        'unit_cost' => 'numeric',
        'old_cost' => 'numeric',
        'new_cost' => 'numeric',
        'replacement_cost' => 'numeric',
        'price' => 'numeric',
        'sale_price' => 'numeric',
        'unit_price' => 'numeric',
        'sub_total' => 'numeric',
        'subtotal' => 'numeric',
        'tax' => 'numeric',
        'tax_rate' => 'numeric',
        'tax_amount' => 'numeric',
        'discount' => 'numeric',
        'discount_value' => 'numeric',
        'discount_amount' => 'numeric',
        'line_discount' => 'numeric',
        'line_total' => 'numeric',
        'net_sales_amount' => 'numeric',
        'total' => 'numeric',
        'paid_amount' => 'numeric',
        'amount' => 'numeric',
        'tendered_amount' => 'numeric',
        'change_amount' => 'numeric',
        'opening_balance' => 'numeric',
        'closing_balance' => 'numeric',
        'expected_closing' => 'numeric',
        'expected_balance' => 'numeric',
        'difference' => 'numeric',
        'margin' => 'numeric',
        'margin_value' => 'numeric',
        'conversion_factor' => 'numeric',

        // Typed enum fields
        'status' => 'enum:status',
        'old_status' => 'enum:status',
        'payment_status' => 'enum:payment_status',
        'receipt_status' => 'enum:receipt_status',
        'type' => 'enum:type',
        'source' => 'enum:cost_event_source',
        'cost_source' => 'enum:batch_cost_source',
        'payment_terms' => 'enum:payment_terms',
        'discount_type' => 'enum:discount_type',
        'margin_type' => 'enum:margin_type',
        'payment_method' => 'enum:payment_method',
        'proof_of_payment_type' => 'enum:payment_method',
        'reason' => 'enum:reason',
        'locale' => 'enum:locale',
        'theme' => 'enum:theme',

        // Positively verified date/datetime fields
        'date_of_birth' => 'date',
        'expiry_date' => 'date',
        'order_date' => 'date',
        'expected_date' => 'date',
        'expected_arrival_date' => 'date',
        'reception_date' => 'date',
        'received_at' => 'datetime',
        'paid_at' => 'datetime',
        'validated_at' => 'datetime',
        'fulfilled_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'closed_at' => 'datetime',
        'opened_at' => 'datetime',
        'invalidated_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'opening_inventory_finalized_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Exact finite set of trusted descriptions safe for SQL `WHERE IN` search
     * without regex or wildcard matching over untrusted legacy prose.
     *
     * @return list<string>
     */
    public static function searchableDescriptions(): array
    {
        $statusTransitions = array_map(
            static fn (string $status): string => 'Status changed to ' . $status,
            self::REVIEWED_STATUS_VALUES,
        );

        return [...self::SAFE_DESCRIPTIONS, ...$statusTransitions];
    }

    /**
     * Verify whether a description matches one of the numeric-parameterized trusted patterns.
     */
    public static function isTrustedNumericStructuredDescription(string $description): bool
    {
        if (preg_match('/^Order \d+ (created as draft|updated|reopened for editing|validated|paid|fulfilled)$/', $description) === 1) {
            return true;
        }

        if (preg_match('/^Shift closed\. Difference: -?\d+(?:\.\d+)?$/', $description) === 1) {
            return true;
        }

        $movementTypes = implode('|', array_map(
            static fn (CashMovementType $case): string => preg_quote($case->value, '/'),
            CashMovementType::cases(),
        ));

        return preg_match('/^Movement \((' . $movementTypes . ')\) of -?\d+(?:\.\d+)? added to shift \d+$/', $description) === 1;
    }

    /**
     * Anchored, case-sensitive positive grammar for MySQL `REGEXP_LIKE(..., ?, 'c')`
     * matching the exact numeric-parameterized structured descriptions.
     */
    public static function trustedNumericDescriptionMysqlRegex(): string
    {
        $movementTypes = implode('|', array_map(
            static fn (CashMovementType $case): string => preg_quote($case->value, '/'),
            CashMovementType::cases(),
        ));

        return '^(Order [0-9]+ (created as draft|updated|reopened for editing|validated|paid|fulfilled)'
            . '|Shift closed\. Difference: -?[0-9]+(\.[0-9]+)?'
            . '|Movement \((' . $movementTypes . ')\) of -?[0-9]+(\.[0-9]+)? added to shift [0-9]+)$';
    }

    /**
     * Project a stored description through a fail-closed allowlist of fixed labels and typed patterns.
     */
    public static function projectDescription(?string $description, ?string $event): string
    {
        if ($description !== null && $description !== '') {
            if (in_array($description, self::SAFE_DESCRIPTIONS, true)) {
                return $description;
            }

            if (self::matchesTrustedDescriptionPattern($description)) {
                return $description;
            }
        }

        if ($event !== null && in_array($event, ['created', 'updated', 'deleted', 'restored'], true)) {
            return $event;
        }

        return 'activity';
    }

    /**
     * Project only the reviewed diff buckets (`old` and `attributes`) safely.
     *
     * @return array{old: array<string, mixed>|null, attributes: array<string, mixed>|null}
     */
    public static function projectProperties(mixed $properties): array
    {
        if ($properties instanceof Collection) {
            $properties = $properties->all();
        }

        if (! is_array($properties)) {
            return [
                'old' => null,
                'attributes' => null,
            ];
        }

        return [
            'old' => self::projectDiffBucket($properties['old'] ?? null),
            'attributes' => self::projectDiffBucket($properties['attributes'] ?? null),
        ];
    }

    /**
     * Emit fixed field identifiers for proven human-text changes on reviewed subjects
     * without disclosing either the previous or replacement text value.
     *
     * @return list<string>
     */
    public static function projectTextChangeFields(?string $subjectType, ?string $event, mixed $properties): array
    {
        if ($event !== 'updated' || $subjectType === null) {
            return [];
        }

        $allowedFields = self::SUBJECT_TEXT_CHANGE_FIELDS[$subjectType] ?? null;
        if ($allowedFields === null) {
            return [];
        }

        if ($properties instanceof Collection) {
            $properties = $properties->all();
        }

        if (! is_array($properties)) {
            return [];
        }

        $old = $properties['old'] ?? null;
        $attributes = $properties['attributes'] ?? null;

        if ($old instanceof Collection) {
            $old = $old->all();
        }
        if ($attributes instanceof Collection) {
            $attributes = $attributes->all();
        }

        if (! is_array($old) || ! is_array($attributes)) {
            return [];
        }

        $changedFields = [];

        foreach ($allowedFields as $field) {
            if (! array_key_exists($field, $old) || ! array_key_exists($field, $attributes)) {
                continue;
            }

            $oldValue = $old[$field];
            $newValue = $attributes[$field];

            if (! (is_string($oldValue) || $oldValue === null) || ! (is_string($newValue) || $newValue === null)) {
                continue;
            }

            if ($oldValue !== $newValue) {
                $changedFields[] = $field;
            }
        }

        return $changedFields;
    }

    private static function matchesTrustedDescriptionPattern(string $description): bool
    {
        if (self::isTrustedNumericStructuredDescription($description)) {
            return true;
        }

        $statusValues = implode('|', array_map(
            static fn (string $status): string => preg_quote($status, '/'),
            self::REVIEWED_STATUS_VALUES,
        ));

        return preg_match('/^Status changed to (' . $statusValues . ')$/', $description) === 1;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function projectDiffBucket(mixed $bucket): ?array
    {
        if ($bucket instanceof Collection) {
            $bucket = $bucket->all();
        }

        if (! is_array($bucket)) {
            return null;
        }

        $projected = [];

        foreach ($bucket as $key => $value) {
            if (! is_string($key)) {
                continue;
            }

            $typeSpec = self::SAFE_DIFF_FIELD_TYPES[$key] ?? null;
            if ($typeSpec === null) {
                continue;
            }

            if ($value === null) {
                $projected[$key] = null;

                continue;
            }

            $validated = self::validateTypedValue($value, $typeSpec);
            if ($validated['valid']) {
                $projected[$key] = $validated['value'];
            }
        }

        return $projected;
    }

    /**
     * @return array{valid: bool, value: mixed}
     */
    private static function validateTypedValue(mixed $value, string $typeSpec): array
    {
        return match ($typeSpec) {
            'bool' => is_bool($value)
                ? ['valid' => true, 'value' => $value]
                : ['valid' => false, 'value' => null],
            'int' => self::validateIntValue($value),
            'numeric' => self::validateNumericValue($value),
            'date' => self::validateDateValue($value),
            'datetime' => self::validateDateTimeValue($value),
            default => self::validateEnumValue($value, $typeSpec),
        };
    }

    /**
     * @return array{valid: bool, value: int|null}
     */
    private static function validateIntValue(mixed $value): array
    {
        if (is_int($value)) {
            return ['valid' => true, 'value' => $value];
        }

        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            return ['valid' => true, 'value' => (int) $value];
        }

        return ['valid' => false, 'value' => null];
    }

    /**
     * @return array{valid: bool, value: int|float|string|null}
     */
    private static function validateNumericValue(mixed $value): array
    {
        if (is_int($value) || is_float($value)) {
            return is_float($value) && ! is_finite($value)
                ? ['valid' => false, 'value' => null]
                : ['valid' => true, 'value' => $value];
        }

        if (is_string($value) && preg_match('/^-?\d+(?:\.\d+)?$/', $value) === 1) {
            return ['valid' => true, 'value' => $value];
        }

        return ['valid' => false, 'value' => null];
    }

    /**
     * @return array{valid: bool, value: string|null}
     */
    private static function validateDateValue(mixed $value): array
    {
        if (! is_string($value)) {
            return ['valid' => false, 'value' => null];
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($parsed !== false && $parsed->format('Y-m-d') === $value) {
            return ['valid' => true, 'value' => $value];
        }

        return self::validateDateTimeValue($value);
    }

    /**
     * @return array{valid: bool, value: string|null}
     */
    private static function validateDateTimeValue(mixed $value): array
    {
        if (! is_string($value)) {
            return ['valid' => false, 'value' => null];
        }

        foreach (['Y-m-d H:i', 'Y-m-d H:i:s', DATE_ATOM, 'Y-m-d\TH:i:s.uP', 'Y-m-d\TH:i:s.u\Z'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($parsed !== false && $parsed->format($format) === $value) {
                return ['valid' => true, 'value' => $value];
            }
        }

        return ['valid' => false, 'value' => null];
    }

    /**
     * @return array{valid: bool, value: string|null}
     */
    private static function validateEnumValue(mixed $value, string $typeSpec): array
    {
        if (! is_string($value)) {
            return ['valid' => false, 'value' => null];
        }

        $allowed = match ($typeSpec) {
            'enum:status' => self::REVIEWED_STATUS_VALUES,
            'enum:payment_status' => array_map(static fn (SalesOrderPaymentStatus $c): string => $c->value, SalesOrderPaymentStatus::cases()),
            'enum:receipt_status' => array_map(static fn (PurchaseOrderReceiptStatus $c): string => $c->value, PurchaseOrderReceiptStatus::cases()),
            'enum:type' => [
                'sale',
                'purchase',
                'charge',
                'payment',
                ...array_map(static fn (CashMovementType $c): string => $c->value, CashMovementType::cases()),
                ...array_map(static fn (DiscountType $c): string => $c->value, DiscountType::cases()),
                ...array_map(static fn (MarginType $c): string => $c->value, MarginType::cases()),
                ...array_map(static fn (PaymentMethod $c): string => $c->value, PaymentMethod::cases()),
                ...array_map(static fn (CashRegisterStatus $c): string => $c->value, CashRegisterStatus::cases()),
            ],
            'enum:cost_event_source' => self::REPLACEMENT_COST_SOURCES,
            'enum:batch_cost_source' => self::BATCH_COST_SOURCES,
            'enum:payment_terms' => self::CATALOG_PAYMENT_TERMS,
            'enum:discount_type' => array_map(static fn (DiscountType $c): string => $c->value, DiscountType::cases()),
            'enum:margin_type' => array_map(static fn (MarginType $c): string => $c->value, MarginType::cases()),
            'enum:payment_method' => array_map(static fn (PaymentMethod $c): string => $c->value, PaymentMethod::cases()),
            'enum:reason' => array_map(static fn (AdjustmentReason $c): string => $c->value, AdjustmentReason::cases()),
            'enum:locale' => array_map(static fn (UserLocale $c): string => $c->value, UserLocale::cases()),
            'enum:theme' => array_map(static fn (UserTheme $c): string => $c->value, UserTheme::cases()),
            default => [],
        };

        return in_array($value, $allowed, true)
            ? ['valid' => true, 'value' => $value]
            : ['valid' => false, 'value' => null];
    }
}
