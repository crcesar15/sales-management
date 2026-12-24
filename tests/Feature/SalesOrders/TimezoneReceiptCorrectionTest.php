<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\Store;
use App\Models\User;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

const TIMEZONE_RECEIPT_REASON = 'Cash was applied to the wrong sale.';
const TIMEZONE_RECEIPT_GRANT = 'sales.correct_receipt';

function timezoneReceiptCorrectionUrl(SalesOrder $source, int $receiptId): string
{
    // The proposed Sales Order web action does not yet have a named route at RED.
    return route('sales-orders.show', $source) . "/payments/{$receiptId}/reassignment";
}

/** @return array<string, mixed> */
function timezoneReceiptPublicState(SalesOrder $source, SalesOrder $target, CashRegisterShift $shift): array
{
    $close = get(route('shifts.show', $shift))->assertOk()->assertInertia();

    return [
        'source' => get(route('sales-orders.show', $source))->assertOk()->assertInertia()->inertiaProps('order'),
        'target' => get(route('sales-orders.show', $target))->assertOk()->assertInertia()->inertiaProps('order'),
        'shift' => $close->inertiaProps('shift'),
        'reconciliation' => $close->inertiaProps('reconciliation'),
        'shift_corrections' => $close->inertiaProps('receipt_corrections'),
        'shifts' => get(route('shifts'))->assertOk()->assertInertia()->inertiaProps('shifts.meta.total'),
        'collections' => get(route('home', ['preset' => 'custom', 'from' => '2026-06-15', 'to' => '2026-06-16']))
            ->assertOk()->assertInertia()->inertiaProps('dashboard.collections'),
        'audit' => get(route('activity-logs', ['filter' => 'sales_receipt_correction']))
            ->assertOk()->assertInertia()->inertiaProps('activityLogs.meta.total'),
    ];
}

/** @pest-property User $cashier
 * @pest-property User $corrector
 * @pest-property CashRegisterShift $shift
 * @pest-property SalesOrder $source
 * @pest-property SalesOrder $target
 * @pest-property int $receiptId
 */
beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:10:00Z'));
    $this->seed(SettingsSeeder::class);
    $store = Store::factory()->create(['status' => 'active']);
    $register = CashRegister::factory()->for($store)->create();
    $this->cashier = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_MANAGE, Grant::SHIFTS_VIEW, Grant::SHIFTS_OPEN, Grant::SHIFTS_CLOSE);
    $this->cashier->stores()->attach($store);
    $this->corrector = User::factory()->create()->givePermissionTo(
        Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::SALES_MANAGE, Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL, Grant::ACTIVITY_LOGS_VIEW,
        Permission::findOrCreate(TIMEZONE_RECEIPT_GRANT, 'web'),
    );
    $this->corrector->stores()->attach($store);

    actingAs($this->cashier)->post(route('shifts.open'), ['cash_register_id' => $register->id, 'opening_balance' => '100.00'])
        ->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $this->shift = $register->currentShift()->firstOrFail();
    $sale = SalesOrder::factory()->for($store)->for(Customer::factory()->create())->state([
        'status' => SalesOrderStatus::FULFILLED,
        'fulfilled_at' => '2026-06-16 03:15:00',
        'sub_total' => '10.125',
        'total' => '10.125',
    ]);
    $this->source = $sale->create(['user_id' => $this->cashier->id]);
    $this->target = $sale->create(['user_id' => $this->corrector->id]);

    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:30:00Z'));
    post(route('sales-orders.pay', $this->source), ['payments' => [['payment_method' => 'cash', 'amount' => '10.13']]])
        ->assertRedirect(route('sales-orders.show', $this->source))->assertSessionHasNoErrors();
    $this->receiptId = $this->source->payments()->sole()->id;

    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:40:00Z'));
    $review = reviewShiftCount($this->shift, '110.13')
        ->assertJsonPath('data.cash_sales_count', 1)
        ->assertJsonPath('data.exact.cash_sales', '10.13')
        ->assertJsonPath('data.exact.expected_closing', '110.13');
    patch(route('shifts.close', $this->shift), ['closing_balance' => '110.13', 'review_token' => $review->json('data.review_token')])
        ->assertRedirect(route('shifts'))->assertSessionHasNoErrors();

    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:45:00Z'));
    app(SettingsService::class)->updateGroup('general', [
        'timezone' => 'America/Halifax',
        'timezone_confirmation' => ['from' => 'America/La_Paz', 'to' => 'America/Halifax', 'version' => 0],
    ], $this->corrector);
    app(SettingsService::class)->updateGroup('finance', ['decimal_precision' => '0'], $this->corrector);
    $this->travelTo(CarbonImmutable::parse('2026-06-16T04:10:00Z'));
    actingAs($this->corrector);
});

it('reassigns a closed-shift receipt without collecting it again or changing its temporal and monetary evidence', function (): void {
    $sourceUrl = route('sales-orders.show', $this->source);
    $targetUrl = route('sales-orders.show', $this->target);
    $shiftUrl = route('shifts.show', $this->shift);
    $originalDayUrl = route('home', ['preset' => 'custom', 'from' => '2026-06-15', 'to' => '2026-06-15']);
    get($originalDayUrl)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('auth.settings.general.timezone', 'America/Halifax')
        ->where('auth.settings.finance.decimal_precision', '0')
        ->where('dashboard.collections.exact.total', '10.125')
        ->where('dashboard.shifts.closed_count', 1));
    $before = timezoneReceiptPublicState($this->source, $this->target, $this->shift);
    expect(data_get($before, 'source.exact.outstanding_balance'))->toBe('0.00')
        ->and(data_get($before, 'target.exact.outstanding_balance'))->toBe('10.125');

    $url = timezoneReceiptCorrectionUrl($this->source, $this->receiptId);
    $payload = ['target_sales_order_id' => $this->target->id, 'reason' => TIMEZONE_RECEIPT_REASON];
    $this->from($sourceUrl)->post($url, $payload)->assertRedirect($sourceUrl)->assertSessionHasNoErrors();

    $link = fn (Assert $entry) => $entry
        ->where('receipt_id', $this->receiptId)
        ->where('original.sales_order_id', $this->source->id)->where('original.status', 'annulled')
        ->where('replacement.sales_order_id', $this->target->id)->where('replacement.status', 'active')
        ->where('replacement.applied_amount', '10.125')
        ->where('actor_id', $this->corrector->id)->where('reason', TIMEZONE_RECEIPT_REASON)
        ->where('registered_at', '2026-06-16T04:10:00.000000Z')->etc();

    get($sourceUrl)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.exact.outstanding_balance', '10.125')
        ->where('order.fulfilled_at', data_get($before, 'source.fulfilled_at'))
        ->has('order.payments', 1)
        ->where('order.payments.0.id', $this->receiptId)
        ->where('order.payments.0.user_id', $this->cashier->id)
        ->where('order.payments.0.cash_register_shift_id', $this->shift->id)
        ->where('order.payments.0.created_at', '2026-06-16T03:30:00.000000Z')
        ->where('order.payments.0.effective_business_date', '2026-06-15')
        ->where('order.payments.0.exact.amount', '10.125')
        ->where('order.payments.0.exact.received_amount', '10.13')
        ->where('order.payments.0.exact.settlement_rounding', '0.005')
        ->where('order.payments.0.exact.excess_amount', '0.00')
        ->where('order.payments.0.exact.monetary_precision', 2)
        ->has('order.receipt_corrections', 1, $link));
    get($targetUrl)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.payment_status', 'paid')->where('order.exact.outstanding_balance', '0.00')
        ->has('order.payments', 0)->has('order.receipt_corrections', 1, $link));
    get($shiftUrl)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('shift.status', 'closed')->where('shift.closed_at', '2026-06-16T03:40:00.000000Z')
        ->where('shift.closed_by.id', $this->cashier->id)
        ->where('shift.exact.expected_closing', '110.13')->where('shift.exact.closing_balance', '110.13')
        ->where('shift.exact.difference', '0.00')->where('reconciliation.has_frozen_breakdown', true)
        ->where('reconciliation.cash_sales_count', 1)->where('reconciliation.exact.cash_sales', '10.13')
        ->has('receipt_corrections', 1, $link));
    get($originalDayUrl)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.collections.exact.total', '10.125')->where('dashboard.shifts.closed_count', 1));
    get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.filters.from', '2026-06-16')->where('dashboard.collections.exact.total', '0')
        ->where('dashboard.shifts.open_count', 0)->where('dashboard.shifts.closed_count', 0));
    get(route('shifts'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('shifts.meta.total', 1));
    get(route('activity-logs', ['filter' => 'sales_receipt_correction']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('activityLogs.meta.total', 1)->where('activityLogs.data.0.causer.id', $this->corrector->id)
        ->where('activityLogs.data.0.created_at', '2026-06-16T04:10:00.000000Z')
        ->where('activityLogs.data.0.properties.receipt_id', $this->receiptId)
        ->where('activityLogs.data.0.properties.source_sales_order_id', $this->source->id)
        ->where('activityLogs.data.0.properties.target_sales_order_id', $this->target->id));

    $corrected = timezoneReceiptPublicState($this->source, $this->target, $this->shift);
    $this->from($sourceUrl)->post($url, $payload)->assertRedirect($sourceUrl)
        ->assertSessionHasErrors(['receipt' => 'This receipt has already been reassigned.']);
    $this->from($sourceUrl)->patch(route('sales-orders.cancel', $this->source), ['reason' => 'Attempt to undo delivery.'])
        ->assertRedirect($sourceUrl)->assertSessionHasErrors(['cancellation' => 'Only unpaid draft or validated orders can be cancelled.']);
    expect(timezoneReceiptPublicState($this->source, $this->target, $this->shift))->toBe($corrected);
});

it('requires both permissions and access to the source, target, and receiving shift', function (string $guard): void {
    $actor = match ($guard) {
        'source' => $this->corrector,
        'target' => $this->cashier->givePermissionTo(Grant::SALES_VIEW, Grant::SHIFTS_VIEW, TIMEZONE_RECEIPT_GRANT),
        default => $this->corrector,
    };
    $permission = match ($guard) {
        'ordinary permission' => Grant::SALES_MANAGE->value,
        'additional permission' => TIMEZONE_RECEIPT_GRANT,
        'source' => Grant::SALES_VIEW_ALL->value,
        'receipt' => Grant::SHIFTS_VIEW_ALL->value,
        default => null,
    };
    $before = timezoneReceiptPublicState($this->source, $this->target, $this->shift);
    if ($permission !== null) {
        $actor->revokePermissionTo($permission);
    }
    actingAs($actor)->postJson(timezoneReceiptCorrectionUrl($this->source, $this->receiptId), [
        'target_sales_order_id' => $this->target->id, 'reason' => TIMEZONE_RECEIPT_REASON,
    ])->assertForbidden();
    if ($permission !== null) {
        $actor->givePermissionTo($permission);
    }
    actingAs($this->corrector);
    expect(timezoneReceiptPublicState($this->source, $this->target, $this->shift))->toBe($before);
})->with(['ordinary permission', 'additional permission', 'source', 'target', 'receipt']);

it('does not accept a receipt ID belonging to a different sale', function (): void {
    $before = timezoneReceiptPublicState($this->source, $this->target, $this->shift);
    postJson(timezoneReceiptCorrectionUrl($this->target, $this->receiptId), [
        'target_sales_order_id' => $this->source->id, 'reason' => TIMEZONE_RECEIPT_REASON,
    ])->assertNotFound();
    expect(timezoneReceiptPublicState($this->source, $this->target, $this->shift))->toBe($before);
});

it('rejects an invalid documentary reassignment without changing the sales, cash, or audit', function (string $guard, string $field, ?string $message): void {
    $targetId = $this->target->id;
    $receiptId = $this->receiptId;
    $reason = TIMEZONE_RECEIPT_REASON;
    match ($guard) {
        'different customer' => $this->target->update(['customer_id' => Customer::factory()->create()->id]),
        'unidentified customer' => SalesOrder::query()->whereKey([$this->source->id, $this->target->id])->update(['customer_id' => null]),
        'cancelled target' => $this->target->update(['status' => SalesOrderStatus::CANCELLED]),
        'insufficient target balance' => $this->target->update(['sub_total' => '10.124', 'total' => '10.124']),
        'same sale' => $targetId = $this->source->id,
        'reason' => $reason = ' ',
        'missing original precision' => SalesOrderPayment::query()->findOrFail($receiptId)->update(['monetary_precision' => null]),
        'unproven effective date' => $receiptId = SalesOrderPayment::factory()->for($this->source)->create([
            'user_id' => $this->cashier->id,
            'cash_register_shift_id' => $this->shift->id,
            'payment_method' => 'cash',
            'amount' => '10.125',
            'received_amount' => '10.13',
            'settlement_rounding' => '0.005',
            'excess_amount' => '0.00',
            'monetary_precision' => 2,
            'created_at' => '2026-06-16 03:30:00',
        ])->id,
        default => throw new LogicException("Unknown receipt correction fixture: {$guard}"),
    };
    $before = timezoneReceiptPublicState($this->source, $this->target, $this->shift);
    $sourceUrl = route('sales-orders.show', $this->source);
    $response = $this->from($sourceUrl)->post(timezoneReceiptCorrectionUrl($this->source, $receiptId), [
        'target_sales_order_id' => $targetId, 'reason' => $reason,
    ])->assertRedirect($sourceUrl);
    $response->assertSessionHasErrors($message === null ? [$field] : [$field => $message]);
    expect(timezoneReceiptPublicState($this->source, $this->target, $this->shift))->toBe($before);
})->with([
    ['different customer', 'target_sales_order_id', 'Both sales must belong to the same identified customer.'],
    ['unidentified customer', 'target_sales_order_id', 'Both sales must belong to the same identified customer.'],
    ['cancelled target', 'target_sales_order_id', 'The target sale cannot receive this application.'],
    ['insufficient target balance', 'target_sales_order_id', 'The target sale cannot receive this application.'],
    ['same sale', 'target_sales_order_id', 'Select a different sale.'],
    ['reason', 'reason', null],
    ['missing original precision', 'receipt', 'The receipt does not have the original evidence required for reassignment.'],
    ['unproven effective date', 'receipt', 'The receipt does not have the original evidence required for reassignment.'],
]);
