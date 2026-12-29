<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Catalog;
use App\Models\Customer;
use App\Models\CustomerReceivableEntry;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ReceiptReassignment;
use App\Models\SalesOrder;
use App\Models\Store;
use App\Models\User;
use App\Models\Vendor;
use App\Services\CashRegisterShiftService;
use App\Services\SalesOrderService;
use Carbon\CarbonImmutable;

return static function (User $admin): void {
    // This legacy offer has no confirmation or expiry evidence.
    $variant = ProductVariant::factory()->for(Product::factory()->state(['name' => 'Browser Timezone Product', 'status' => 'active']))->create([
        'id' => 62, 'identifier' => 'TZ62-OFFER', 'status' => 'active', 'price' => '20.00',
        'margin_type' => 'percent', 'margin_value' => 25,
    ]);
    $vendor = Vendor::factory()->create(['id' => 62, 'fullname' => 'Browser Timezone Supplier']);
    Catalog::factory()->create([
        'id' => 62, 'product_variant_id' => $variant->id, 'vendor_id' => $vendor->id,
        'price' => '10.00', 'status' => 'active', 'is_outdated' => false,
    ]);

    $admin->givePermissionTo(PermissionsEnum::SALES_CORRECT_RECEIPT->value);
    $store = Store::factory()->create(['name' => 'Browser Timezone Store', 'code' => 'TZ62', 'status' => 'active']);
    $cashier = User::factory()->create(['first_name' => 'Timezone', 'last_name' => 'Cashier']);
    $cashier->givePermissionTo(
        PermissionsEnum::SALES_VIEW->value,
        PermissionsEnum::SALES_MANAGE->value,
        PermissionsEnum::SHIFTS_VIEW->value,
        PermissionsEnum::SHIFTS_CLOSE->value,
    );
    $cashier->stores()->attach($store);
    $register = CashRegister::factory()->for($store)->create(['name' => 'Browser Receipt Register']);
    $outside = CashRegister::factory()->for($store)->create(['name' => 'Browser Outside Period Register']);
    $shifts = app(CashRegisterShiftService::class);
    $close = static function (CashRegisterShift $shift, string $balance) use ($shifts, $cashier): void {
        $review = $shifts->reviewClosing($shift, $cashier, $balance, exceptional: false);
        $token = $review['review_token'] ?? null;
        if (! is_string($token)) {
            throw new RuntimeException('Browser fixture did not receive a closing review token.');
        }

        $shifts->closeShift($shift, $balance, $cashier, reviewToken: $token);
    };

    try {
        // The receipt and close are on February 13 in UTC but February 12 in La Paz.
        CarbonImmutable::setTestNow('2025-02-13T03:10:00Z');
        $shift = $shifts->openShift($register, $cashier, '100.00');
        $sale = SalesOrder::factory()->for($store)->for(Customer::factory()->create())->state([
            'status' => SalesOrderStatus::FULFILLED,
            'fulfilled_at' => '2025-02-13 03:15:00',
            'sub_total' => '10.125', 'total' => '10.125',
        ]);
        $source = $sale->create(['id' => 621, 'user_id' => $cashier->id]);
        $target = $sale->create(['id' => 622, 'user_id' => $admin->id]);

        CarbonImmutable::setTestNow('2025-02-13T03:30:00Z');
        app(SalesOrderService::class)->pay($source, [['payment_method' => 'cash', 'amount' => '10.13']], $cashier);
        CarbonImmutable::setTestNow('2025-02-13T03:40:00Z');
        $close($shift, '110.13');

        // Seed legacy history after the close, leaving the physical receipt and snapshot unchanged.
        CarbonImmutable::setTestNow('2025-02-13T03:50:00Z');
        $payment = $source->payments()->sole();
        $reassignment = ReceiptReassignment::query()->create([
            'receipt_id' => $payment->id,
            'source_sales_order_id' => $source->id,
            'target_sales_order_id' => $target->id,
            'actor_id' => $admin->id,
            'reason' => 'El recibo se aplicó a la venta equivocada del mismo cliente.',
        ]);
        foreach ([[$source, 'charge'], [$target, 'payment']] as [$order, $type]) {
            CustomerReceivableEntry::query()->create([
                'customer_id' => $order->customer_id,
                'sales_order_id' => $order->id,
                'sales_order_payment_id' => $payment->id,
                'receipt_reassignment_id' => $reassignment->id,
                'user_id' => $admin->id,
                'type' => $type,
                'amount' => $payment->amount,
            ]);
        }
        $source->update(['payment_status' => SalesOrderPaymentStatus::PENDING]);
        $target->update([
            'payment_status' => SalesOrderPaymentStatus::PAID,
            'status' => SalesOrderStatus::COMPLETED,
            'paid_at' => now(),
            'completed_at' => now(),
        ]);

        CarbonImmutable::setTestNow('2025-02-13T04:10:00Z');
        $otherShift = $shifts->openShift($outside, $cashier, '100.00');
        CarbonImmutable::setTestNow('2025-02-13T04:40:00Z');
        $close($otherShift, '100.00');
    } finally {
        CarbonImmutable::setTestNow();
    }
};
