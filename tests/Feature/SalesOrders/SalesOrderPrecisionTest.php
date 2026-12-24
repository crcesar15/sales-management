<?php

declare(strict_types=1);

/** @pest-property \App\Models\Store $store
 * @pest-property \App\Models\User $actor
 * @pest-property \Closure(string, int=, string|null=): array<string, mixed> $line
 */

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PermissionsEnum;
use App\Enums\SalesOrderStatus;
use App\Enums\UserLocale;
use App\Models\Batch;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantUnit;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesOrderPayment;
use App\Models\SalesOrderStockAllocation;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->store = Store::factory()->create(['status' => 'active']);
    $this->actor = User::factory()->create(['locale' => UserLocale::ENGLISH]);
    $this->actor->stores()->attach($this->store);
    $this->actor->givePermissionTo(PermissionsEnum::SALES_CREATE, PermissionsEnum::SALES_MANAGE, PermissionsEnum::SALES_VIEW, PermissionsEnum::POS_ACCESS);
    $this->actingAs($this->actor);
    Setting::factory()->create(['key' => 'decimal_precision', 'value' => '2', 'group' => 'finance']);
    Setting::factory()->create(['key' => 'tax_rate', 'value' => '0', 'group' => 'tax']);

    $this->line = function (string $price, int $quantity = 1, ?string $discount = null): array {
        $variant = ProductVariant::factory()->create([
            'product_id' => Product::factory(), 'price' => 20, 'status' => 'active',
        ]);
        $line = ['product_variant_id' => $variant->id, 'unit_price' => $price, 'quantity' => $quantity];
        if ($discount !== null) {
            $line['line_discount'] = $discount;
        }

        return $line;
    };
});

it('rounds each line before summing and applies one tax to the aggregate net', function (array $prices, string $rate, array $lines, string $subtotal, string $tax, string $total): void {
    Setting::set('tax_rate', $rate);
    $this->post(route('sales-orders.store'), [
        'store_id' => $this->store->id,
        'items' => array_map($this->line, $prices),
    ])->assertSessionHasNoErrors()->assertRedirect();

    $this->get(route('sales-orders.edit', SalesOrder::query()->sole()))->assertInertia(function (AssertableInertia $page) use ($lines, $subtotal, $tax, $total, $rate): void {
        $page->where('order.exact.sub_total', $subtotal)->where('order.exact.tax_amount', $tax)
            ->where('order.exact.total', $total)->where('order.exact.monetary_precision', 2)
            ->where('order.exact.tax_rate_snapshot', $rate)->has('order.items', count($lines))->etc();
        foreach ($lines as $index => $amount) {
            $page->where("order.items.{$index}.exact.line_total", $amount);
        }
    });
})->with([
    'AC-04 midpoint' => [['10.125'], '0', ['10.13'], '10.13', '0.00', '10.13'],
    'AC-05 below midpoint' => [['10.124'], '0', ['10.12'], '10.12', '0.00', '10.12'],
    'AC-06 line rounding' => [['10.125', '6.125', '8.125'], '0', ['10.13', '6.13', '8.13'], '24.39', '0.00', '24.39'],
    'AC-08 aggregate tax' => [['5.05', '5.05'], '10', ['5.05', '5.05'], '10.10', '1.01', '11.11'],
]);

it('saves POS overrides, applies a fixed discount once before rounding, and rounds a percentage discount before tax', function (): void {
    CashRegisterShift::factory()->create([
        'cash_register_id' => CashRegister::factory()->create(['store_id' => $this->store])->id,
        'user_id' => $this->actor->id,
        'status' => CashRegisterShiftStatus::OPEN,
    ]);
    Setting::set('tax_rate', '10');
    $payload = [
        'intent' => 'save', 'is_walk_in' => true, 'discount_type' => 'percentage', 'discount_value' => '10',
        'items' => [($this->line)('5.032499', 2, '0.01')],
    ];
    $this->post(route('pos.sales.store'), $payload)->assertSessionHasNoErrors()->assertRedirect(route('pos'));
    $order = SalesOrder::query()->sole();
    $edit = route('pos.sales.edit', $order);
    $preview = fn (AssertableInertia $page) => $page
        ->where('draft.items.0.exact.unit_price', '5.032499')->where('draft.items.0.exact.line_discount', '0.01')
        ->where('draft.items.0.exact.line_total', '10.05')->where('draft.exact.sub_total', '10.05')
        ->where('draft.exact.discount', '1.01')->where('draft.exact.tax_amount', '0.90')
        ->where('draft.exact.total', '9.94')->where('draft.exact.tax_rate_snapshot', '10')->etc();
    $this->get($edit)->assertInertia($preview);

    Setting::set('decimal_precision', '6');
    Setting::set('tax_rate', '75');
    unset($payload['items'][0]['unit_price'], $payload['items'][0]['line_discount']);
    $payload['customer_id'] = Customer::factory()->create()->id;
    $this->put(route('pos.sales.update', $order), $payload)->assertSessionHasNoErrors()->assertRedirect(route('pos'));
    $this->get($edit)->assertInertia($preview)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('draft.customer_id', $payload['customer_id'])->where('draft.exact.monetary_precision', 2)->etc());
});

it('keeps historical totals and allocated cost when a fulfilled sale is consulted after a precision change', function (): void {
    $order = SalesOrder::factory()->create([
        'user_id' => $this->actor->id, 'store_id' => $this->store->id, 'status' => SalesOrderStatus::FULFILLED,
        'sub_total' => '10.125', 'tax_amount' => '1.013', 'total' => '11.138',
        'tax_rate_snapshot' => '10', 'monetary_precision' => 3,
    ]);
    $line = ($this->line)('10.125');
    $item = SalesOrderItem::factory()->create($line + ['sales_order_id' => $order->id, 'line_total' => '10.125']);
    $batch = Batch::factory()->create(['product_variant_id' => $item->product_variant_id, 'store_id' => $this->store->id]);
    $allocation = SalesOrderStockAllocation::factory()->create([
        'sales_order_item_id' => $item->id, 'batch_id' => $batch->id, 'quantity' => 1, 'unit_cost' => '0.123456789012',
    ]);
    foreach (['0', '6'] as $precision) {
        Setting::set('decimal_precision', $precision);
        $this->get(route('sales-orders.show', $order))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('order.exact.total', '11.138')->where('order.exact.tax_amount', '1.013')
            ->where('order.exact.monetary_precision', 3)->where('order.items.0.exact.unit_price', '10.125')->etc());
        // Costs are intentionally hidden from the sales resource.
        expect($allocation->refresh()->unit_cost)->toBe('0.123456789012');
    }
});

it('preserves prices and totals when consulting or submitting unchanged commercial inputs, then recalculates at current precision and saved tax', function (): void {
    Setting::set('tax_rate', '10');
    $line = ($this->line)('10.125', 1, '0.02');
    $this->post(route('sales-orders.store'), ['store_id' => $this->store->id, 'items' => [$line]])->assertSessionHasNoErrors();
    $order = SalesOrder::query()->sole();
    $item = $order->items()->sole();
    $edit = route('sales-orders.edit', $order);
    $update = route('sales-orders.update', $order);

    Setting::set('tax_rate', '75');
    Setting::set('decimal_precision', '3');
    $historical = fn (AssertableInertia $page) => $page
        ->where('order.exact.monetary_precision', 2)->where('order.exact.tax_rate_snapshot', '10')
        ->where('order.exact.total', '11.12')->where('order.exact.sub_total', '10.11')->where('order.exact.tax_amount', '1.01')
        ->where('order.items.0.id', $item->id)->where('order.items.0.exact.unit_price', '10.125')->etc();
    $this->get($edit)->assertInertia($historical);
    Setting::set('decimal_precision', '0');
    $customer = Customer::factory()->create();
    $payload = [
        'customer_id' => $customer->id, 'is_walk_in' => false, 'notes' => 'Corrected note',
        'discount_type' => 'flat', 'discount_value' => '0.000000',
        'items' => [array_replace($line, ['unit_price' => '10.125000'])],
    ];
    unset($payload['items'][0]['line_discount']);
    $this->put($update, $payload)->assertSessionHasNoErrors()->assertRedirect($edit);
    $this->get($edit)->assertInertia($historical)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('order.notes', 'Corrected note')->where('order.customer_id', $customer->id)->etc());

    Setting::set('decimal_precision', '3');
    $payload['items'][0]['quantity'] = 2;
    $this->put($update, $payload)->assertSessionHasNoErrors()->assertRedirect($edit);
    $this->get($edit)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('order.exact.monetary_precision', 3)->where('order.exact.tax_rate_snapshot', '10')
        ->where('order.items.0.exact.unit_price', '10.125')->where('order.items.0.exact.line_discount', '0.02')
        ->where('order.exact.sub_total', '20.23')->where('order.exact.tax_amount', '2.023')->where('order.exact.total', '22.253')->etc());
});

it('allows legacy metadata edits without a tax rate but rejects recalculation, unlike a saved zero rate', function (?string $rate): void {
    $line = ($this->line)('10.125');
    $this->post(route('sales-orders.store'), ['store_id' => $this->store->id, 'items' => [$line]])->assertSessionHasNoErrors();
    $order = SalesOrder::query()->sole();
    if ($rate === null) {
        $order->update(['tax_rate_snapshot' => null, 'monetary_precision' => null]);
    }
    Setting::set('decimal_precision', '0');
    Setting::set('tax_rate', '75');
    $edit = route('sales-orders.edit', $order);
    $update = route('sales-orders.update', $order);
    $payload = ['is_walk_in' => true, 'discount_type' => 'flat', 'discount_value' => '0', 'notes' => 'Updated', 'items' => [$line]];

    $this->put($update, $payload)->assertSessionHasNoErrors()->assertRedirect($edit);
    $this->get($edit)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('order.notes', 'Updated')->where('order.exact.total', '10.13')->where('order.exact.tax_rate_snapshot', $rate)->etc());
    $payload['items'][0]['quantity'] = 2;
    if ($rate === null) {
        $this->from($edit)->put($update, $payload)->assertRedirect($edit)->assertSessionHasErrors([
            'items' => 'This order cannot be recalculated because its original tax rate is unknown.',
        ]);
        $this->get($edit)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('order.exact.total', '10.13')->where('order.exact.monetary_precision', null)
            ->where('order.exact.tax_rate_snapshot', null)->where('order.items.0.quantity', 1)->etc());
    } else {
        $this->put($update, $payload)->assertSessionHasNoErrors()->assertRedirect($edit);
        $this->get($edit)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('order.exact.total', '20.00')->where('order.exact.monetary_precision', 0)
            ->where('order.exact.tax_rate_snapshot', '0')->where('order.items.0.quantity', 2)->etc());
    }
})->with(['missing' => [null], 'explicit zero' => ['0']]);

it('stores six decimals and rejects invalid inputs or computed overflow without saving a sale', function (): void {
    Setting::set('decimal_precision', '6');
    $store = route('sales-orders.store');
    $line = ($this->line)('10.123456');
    $payload = ['store_id' => $this->store->id, 'items' => [$line]];
    $this->post($store, $payload)->assertSessionHasNoErrors();
    $edit = route('sales-orders.edit', SalesOrder::query()->sole());
    $this->get($edit)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('order.exact.total', '10.123456')->where('order.exact.monetary_precision', 6)
        ->where('order.items.0.exact.unit_price', '10.123456')->etc());

    foreach (['10.1234567', '10000000000'] as $price) {
        $payload['items'][0]['unit_price'] = $price;
        $this->postJson($store, $payload)->assertUnprocessable()->assertJsonValidationErrors('items.0.unit_price');
    }
    $payload['items'][0] = array_replace($line, ['unit_price' => '5000000000', 'quantity' => 2]);
    $this->from($edit)->post($store, $payload)->assertRedirect($edit)->assertSessionHasErrors([
        'items' => 'The calculated amounts exceed the maximum supported sale amount.',
    ]);
    $payload['items'][0] = array_replace($line, ['line_discount' => '10.123457']);
    $this->from($edit)->post($store, $payload)->assertRedirect($edit)->assertSessionHasErrors([
        'items' => 'The line discount must be between zero and the unrounded line amount.',
    ]);
    expect(SalesOrder::query()->count())->toBe(1);
    $this->get($edit)->assertInertia(fn (AssertableInertia $page) => $page->where('order.exact.total', '10.123456')->etc());
});

it('rejects a correction below the exact collected amount without changing the order or payment', function (): void {
    Setting::set('decimal_precision', '6');
    $line = ($this->line)('20.123457');
    $this->post(route('sales-orders.store'), ['store_id' => $this->store->id, 'items' => [$line]])->assertSessionHasNoErrors();
    $order = SalesOrder::query()->sole();
    $payment = SalesOrderPayment::factory()->create(['sales_order_id' => $order->id, 'amount' => '10.123457']);
    $edit = route('sales-orders.edit', $order);
    $payload = [
        'is_walk_in' => true, 'discount_type' => 'flat', 'discount_value' => '0',
        'items' => [array_replace($line, ['unit_price' => '10.123456'])],
    ];
    $this->from($edit)->put(route('sales-orders.update', $order), $payload)
        ->assertRedirect($edit)->assertSessionHasErrors(['items' => 'The corrected total cannot be lower than the amount already collected.']);
    $this->get($edit)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('order.exact.total', '20.123457')->where('order.exact.outstanding_balance', '10.000000')
        ->has('order.payments', 1)->where('order.payments.0.id', $payment->id)
        ->where('order.payments.0.exact.amount', '10.123457')->etc());

    $payload['items'][0]['unit_price'] = '10.123457';
    $this->put(route('sales-orders.update', $order), $payload)->assertSessionHasNoErrors()->assertRedirect($edit);
    $this->get($edit)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('order.exact.total', '10.123457')->where('order.exact.outstanding_balance', '0.00')
        ->has('order.payments', 1)->where('order.payments.0.id', $payment->id)->etc());
});

it('preserves the administrative global discount caps', function (string $type): void {
    $line = ($this->line)('8.12');
    $discount = $type === 'flat' ? '101.12' : '101.123456';
    $this->post(route('sales-orders.store'), ['store_id' => $this->store->id, 'items' => [$line]])->assertSessionHasNoErrors();
    $order = SalesOrder::query()->sole();
    $edit = route('sales-orders.edit', $order);
    $this->put(route('sales-orders.update', $order), [
        'is_walk_in' => true, 'discount_type' => $type, 'discount_value' => $discount, 'items' => [$line],
    ])->assertSessionHasNoErrors()->assertRedirect($edit);
    $this->get($edit)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('order.exact.discount_value', $discount)->where('order.exact.discount', '8.12')
        ->where('order.exact.total', '0.00')->etc());
})->with(['flat', 'percentage']);

it('validates both fixed discount fields at the current precision', function (bool $pos, bool $updating): void {
    if ($pos) {
        CashRegisterShift::factory()->create([
            'cash_register_id' => CashRegister::factory()->create(['store_id' => $this->store])->id,
            'user_id' => $this->actor->id,
            'status' => CashRegisterShiftStatus::OPEN,
        ]);
    }
    $routes = $pos ? 'pos.sales' : 'sales-orders';
    $store = route($routes . '.store');
    $prop = $pos ? 'draft' : 'order';
    $line = ($this->line)('10.125', 1, '1.230000');
    $payload = [
        'intent' => 'save', 'store_id' => $this->store->id, 'is_walk_in' => true,
        'discount_type' => 'flat', 'discount_value' => '1.230000', 'items' => [$line],
    ];
    $order = null;
    if ($updating) {
        $this->post($store, $payload)->assertSessionHasNoErrors()->assertRedirect();
        $order = SalesOrder::query()->sole();
    }
    $action = $order ? route($routes . '.update', $order) : $store;
    $method = $order ? 'PUT' : 'POST';
    $payload['discount_value'] = '1.234';
    $payload['items'][0]['line_discount'] = '1.234';
    $message = 'A fixed discount must fit the current monetary precision (2 decimal places).';

    $this->json($method, $action, $payload)->assertUnprocessable()->assertJsonPath('errors', [
        'discount_value' => [$message],
        'items.0.line_discount' => [$message],
    ]);

    if ($order !== null) {
        $this->get(route($routes . '.edit', $order))->assertInertia(fn (AssertableInertia $page) => $page
            ->where("$prop.exact.discount_value", '1.23')->where("$prop.items.0.exact.line_discount", '1.23')
            ->where("$prop.exact.total", '7.67')->where("$prop.exact.monetary_precision", 2)->etc());
    }
    expect(SalesOrder::query()->count())->toBe($order === null ? 0 : 1);

    Setting::set('decimal_precision', '3');
    $this->call($method, $action, $payload)->assertSessionHasNoErrors()->assertRedirect();
    $edit = route($routes . '.edit', SalesOrder::query()->sole());
    $accepted = fn (AssertableInertia $page) => $page
        ->where("$prop.exact.monetary_precision", 3)->where("$prop.exact.discount_value", '1.234')
        ->where("$prop.items.0.exact.line_discount", '1.234')->where("$prop.items.0.exact.unit_price", '10.125')
        ->where("$prop.exact.sub_total", '8.891')->where("$prop.exact.total", '7.657')->etc();
    $this->get($edit)->assertInertia($accepted);

    if ($pos) {
        $payload['discount_type'] = 'percentage';
        $payload['discount_value'] = '100.000001';
        $this->json($method, $action, $payload)->assertUnprocessable()
            ->assertJsonPath('errors.discount_value.0', 'The discount percentage may not be greater than 100.');
        expect(SalesOrder::query()->count())->toBe(1);
        $this->get($edit)->assertInertia($accepted);
    }
})->with([
    'Sales first save' => [false, false],
    'Sales update' => [false, true],
    'POS first save' => [true, false],
    'POS update' => [true, true],
]);

it('retains historical fixed inputs and reconciles their applied amounts only on commercial recalculation', function (bool $pos): void {
    if ($pos) {
        CashRegisterShift::factory()->create([
            'cash_register_id' => CashRegister::factory()->create(['store_id' => $this->store])->id,
            'user_id' => $this->actor->id,
            'status' => CashRegisterShiftStatus::OPEN,
        ]);
    }
    Setting::set('decimal_precision', '3');
    Setting::set('tax_rate', '100');
    $routes = $pos ? 'pos.sales' : 'sales-orders';
    $prop = $pos ? 'draft' : 'order';
    $payload = [
        'intent' => 'save', 'store_id' => $this->store->id, 'is_walk_in' => true,
        'discount_type' => 'flat', 'discount_value' => '1.235',
        'items' => [($this->line)('10.123', 1, '1.235')],
    ];
    $this->post(route($routes . '.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();
    $order = SalesOrder::query()->sole();
    $edit = route($routes . '.edit', $order);
    $update = route($routes . '.update', $order);
    $itemId = $order->items()->sole()->id;

    Setting::set('decimal_precision', '2');
    Setting::set('tax_rate', '75');
    $payload['customer_id'] = Customer::factory()->create()->id;
    $payload['discount_value'] = '1.235000';
    $payload['items'][0]['line_discount'] = '1.235000';
    $this->put($update, $payload)->assertSessionHasNoErrors()->assertRedirect();
    $this->get($edit)->assertInertia(fn (AssertableInertia $page) => $page
        ->where("$prop.customer_id", $payload['customer_id'])->where("$prop.items.0.id", $itemId)
        ->where("$prop.exact.monetary_precision", 3)->where("$prop.exact.tax_amount", '7.653')
        ->where("$prop.exact.discount", '1.235')->where("$prop.exact.total", '15.306')->etc());

    $payload['items'][0]['quantity'] = 2;
    if (! $pos) {
        unset($payload['items'][0]['line_discount']);
    }
    $this->put($update, $payload)->assertSessionHasNoErrors()->assertRedirect();
    $this->get($edit)->assertInertia(fn (AssertableInertia $page) => $page
        ->where("$prop.exact.monetary_precision", 2)->where("$prop.exact.tax_rate_snapshot", '100')
        ->where("$prop.items.0.exact.line_discount", '1.235')->where("$prop.exact.discount_value", '1.235')
        ->where("$prop.exact.sub_total", '19.01')->where("$prop.exact.discount", '1.24')
        ->where("$prop.exact.tax_amount", '17.77')->where("$prop.exact.total", '35.54')->etc());
})->with(['Sales' => [false], 'POS' => [true]]);

it('accepts tiny numeric JSON sale amounts but rejects a seventh decimal place', function (bool $pos, bool $updating): void {
    if ($pos) {
        CashRegisterShift::factory()->create([
            'cash_register_id' => CashRegister::factory()->create(['store_id' => $this->store])->id,
            'user_id' => $this->actor->id,
            'status' => CashRegisterShiftStatus::OPEN,
        ]);
    }
    Setting::set('decimal_precision', '6');
    $routes = $pos ? 'pos.sales' : 'sales-orders';
    $prop = $pos ? 'draft' : 'order';
    $store = route($routes . '.store');
    $line = ($this->line)('0.000100', 1, '0.000001');
    $payload = [
        'intent' => 'save', 'store_id' => $this->store->id, 'is_walk_in' => true,
        'discount_type' => 'flat', 'discount_value' => '0.000001', 'items' => [$line],
    ];
    $action = $store;
    $method = 'POST';
    if ($updating) {
        $this->postJson($store, $payload)->assertRedirect();
        $action = route($routes . '.update', SalesOrder::query()->sole());
        $method = 'PUT';
    }

    $payload['discount_value'] = 0.000001;
    $payload['items'][0]['unit_price'] = 0.000099;
    $payload['items'][0]['line_discount'] = 0.000001;
    $this->json($method, $action, $payload)->assertRedirect()->assertSessionHasNoErrors();

    $edit = route($routes . '.edit', SalesOrder::query()->sole());
    $saved = fn (AssertableInertia $page) => $page
        ->where("$prop.items.0.exact.unit_price", '0.000099')->where("$prop.items.0.exact.line_discount", '0.000001')
        ->where("$prop.exact.discount_value", '0.000001')->where("$prop.exact.sub_total", '0.000098')
        ->where("$prop.exact.total", '0.000097')->etc();
    $this->get($edit)->assertInertia($saved);

    $payload['discount_value'] = 0.0000001;
    $payload['items'][0]['unit_price'] = 0.0000991;
    $payload['items'][0]['line_discount'] = 0.0000001;
    $this->json($method, $action, $payload)->assertUnprocessable()
        ->assertJsonValidationErrors(['discount_value', 'items.0.unit_price', 'items.0.line_discount']);
    expect(SalesOrder::query()->count())->toBe(1);
    $this->get($edit)->assertInertia($saved);
})->with([
    'Sales first save' => [false, false],
    'Sales update' => [false, true],
    'POS first save' => [true, false],
    'POS update' => [true, true],
]);

it('keeps historical discounts when quantities swap on repeated variants', function (bool $omitDiscount): void {
    Setting::set('decimal_precision', '3');
    $first = ($this->line)('10', 1, '0.125');
    $second = array_replace($first, ['unit_price' => '20', 'quantity' => 2, 'line_discount' => '0.345']);
    $payload = [
        'store_id' => $this->store->id, 'items' => [$first, $second],
        'is_walk_in' => true, 'discount_type' => 'flat', 'discount_value' => '0',
    ];
    $this->post(route('sales-orders.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();
    $order = SalesOrder::query()->sole();

    Setting::set('decimal_precision', '2');
    $payload['items'][0]['quantity'] = 2;
    $payload['items'][1]['quantity'] = 1;
    if ($omitDiscount) {
        unset($payload['items'][0]['line_discount'], $payload['items'][1]['line_discount']);
    }
    $this->put(route('sales-orders.update', $order), $payload)->assertSessionHasNoErrors()->assertRedirect();
    $this->get(route('sales-orders.edit', $order))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('order.items.0.exact.line_discount', '0.125')->where('order.items.0.exact.line_total', '19.88')
        ->where('order.items.1.exact.line_discount', '0.345')->where('order.items.1.exact.line_total', '19.66')
        ->where('order.exact.total', '39.54'));
})->with([false, true]);

it('preserves repeated saved rows on metadata edits with omitted inputs and no tax snapshot', function (bool $pos): void {
    if ($pos) {
        CashRegisterShift::factory()->create([
            'cash_register_id' => CashRegister::factory()->create(['store_id' => $this->store])->id,
            'user_id' => $this->actor->id,
            'status' => CashRegisterShiftStatus::OPEN,
        ]);
    }
    $routes = $pos ? 'pos.sales' : 'sales-orders';
    $prop = $pos ? 'draft' : 'order';
    $first = ($this->line)('10', 1, '0.50');
    $saleUnit = ProductVariantUnit::query()->create([
        'product_variant_id' => $first['product_variant_id'], 'type' => 'sale', 'name' => 'Pack',
        'conversion_factor' => 6, 'status' => 'active', 'price' => '30.00',
    ]);
    $first['sale_unit_id'] = $saleUnit->id;
    $second = array_replace($first, ['quantity' => 2, 'unit_price' => '20', 'line_discount' => '0']);
    $payload = [
        'intent' => 'save', 'store_id' => $this->store->id, 'is_walk_in' => true,
        'discount_type' => 'flat', 'discount_value' => '0', 'items' => [$first, $second],
    ];
    $this->post(route($routes . '.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();
    $order = SalesOrder::query()->sole();
    $ids = $order->items()->orderBy('id')->pluck('id')->all();
    $order->update(['tax_rate_snapshot' => null]);
    $saleUnit->update(['conversion_factor' => 12]);
    $edit = route($routes . '.edit', $order);
    $update = route($routes . '.update', $order);
    $payload['items'] = array_map(function (array $item) use ($pos): array {
        unset($item['line_discount']);
        if ($pos) {
            unset($item['unit_price']);
        }

        return $item;
    }, $payload['items']);

    foreach ([false, true] as $reversed) {
        if ($reversed) {
            $payload['items'] = array_reverse($payload['items']);
        }
        $payload['customer_id'] = Customer::factory()->create()->id;
        $this->put($update, $payload)->assertSessionHasNoErrors()->assertRedirect($pos ? route('pos') : $edit);
        $this->get($edit)->assertInertia(fn (AssertableInertia $page) => $page
            ->where("$prop.customer_id", $payload['customer_id'])->where("$prop.exact.tax_rate_snapshot", null)
            ->where("$prop.exact.sub_total", '49.50')->where("$prop.exact.total", '49.50')
            ->has("$prop.items", 2)
            ->where("$prop.items.0.id", $ids[0])->where("$prop.items.0.quantity", 1)
            ->where("$prop.items.0.exact.unit_price", '10.00')->where("$prop.items.0.exact.line_discount", '0.50')
            ->where("$prop.items.0.exact.line_total", '9.50')->where("$prop.items.0.conversion_factor", 6)
            ->where("$prop.items.1.id", $ids[1])->where("$prop.items.1.quantity", 2)
            ->where("$prop.items.1.exact.unit_price", '20.00')->where("$prop.items.1.exact.line_discount", '0.00')
            ->where("$prop.items.1.exact.line_total", '40.00')->where("$prop.items.1.conversion_factor", 6)->etc());
    }
})->with(['Sales' => [false], 'POS' => [true]]);

it('finds a one-to-one compatible POS match before treating a legacy draft edit as commercial', function (array $amounts, array $submitted, string $total): void {
    CashRegisterShift::factory()->create([
        'cash_register_id' => CashRegister::factory()->create(['store_id' => $this->store])->id,
        'user_id' => $this->actor->id,
        'status' => CashRegisterShiftStatus::OPEN,
    ]);
    $line = ($this->line)('10');
    unset($line['unit_price']);
    $payload = [
        'intent' => 'save', 'is_walk_in' => true,
        'discount_type' => 'flat', 'discount_value' => '0',
        'items' => array_map(fn (array $amount): array => $line + $amount, $amounts),
    ];
    $this->post(route('pos.sales.store'), $payload)->assertSessionHasNoErrors()->assertRedirect(route('pos'));
    $order = SalesOrder::query()->sole();
    $ids = $order->items()->orderBy('id')->pluck('id')->all();
    $order->update(['tax_rate_snapshot' => null]);
    $payload['customer_id'] = Customer::factory()->create()->id;
    $payload['items'] = array_map(fn (array $amount): array => $line + $amount, $submitted);

    $this->put(route('pos.sales.update', $order), $payload)->assertSessionHasNoErrors()->assertRedirect(route('pos'));
    $this->get(route('pos.sales.edit', $order))->assertInertia(function (AssertableInertia $page) use ($payload, $ids, $amounts, $total): void {
        $page->where('draft.customer_id', $payload['customer_id'])->where('draft.exact.tax_rate_snapshot', null)
            ->where('draft.exact.total', $total)->has('draft.items', count($amounts))->etc();
        foreach ($amounts as $index => $amount) {
            $page->where("draft.items.{$index}.id", $ids[$index])
                ->where("draft.items.{$index}.quantity", 1)
                ->where("draft.items.{$index}.exact.unit_price", $amount['unit_price'])
                ->where("draft.items.{$index}.exact.line_discount", $amount['line_discount']);
        }
    });
})->with([
    'ambiguous first' => [
        [['unit_price' => '10.00', 'line_discount' => '0.00'], ['unit_price' => '20.00', 'line_discount' => '0.00']],
        [['line_discount' => '0.00'], ['unit_price' => '10.00']],
        '30.00',
    ],
    'constrained first' => [
        [['unit_price' => '10.00', 'line_discount' => '0.00'], ['unit_price' => '20.00', 'line_discount' => '0.00']],
        [['unit_price' => '10.00'], ['line_discount' => '0.00']],
        '30.00',
    ],
    'overlapping pairs' => [
        [
            ['unit_price' => '10.00', 'line_discount' => '1.00'],
            ['unit_price' => '10.00', 'line_discount' => '2.00'],
            ['unit_price' => '20.00', 'line_discount' => '1.00'],
            ['unit_price' => '20.00', 'line_discount' => '2.00'],
        ],
        [['unit_price' => '10.00'], ['line_discount' => '2.00'], ['unit_price' => '20.00'], ['line_discount' => '1.00']],
        '54.00',
    ],
]);
