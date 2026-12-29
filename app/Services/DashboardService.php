<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PermissionsEnum;
use App\Models\Batch;
use App\Models\CashRegisterShift;
use App\Models\SalesPaymentReplacement;
use App\Models\Setting;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\RoundingNecessaryException;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * @phpstan-import-type ReportPeriod from ReportingPeriodService
 * @phpstan-import-type Segment from ReportSegments
 * @phpstan-import-type SegmentBounds from ReportSegments
 *
 * @phpstan-type LineTotals array{revenue: BigDecimal, known_cost: BigDecimal, known_revenue: BigDecimal, missing: int, count: int, orders: int, last_order: int|null}
 */
final class DashboardService
{
    public function __construct(
        private readonly ReportingScopeService $scope,
        private readonly ReportingPeriodService $periods,
        private readonly StockAlertService $alerts,
        private readonly CashRegisterShiftService $cashShifts,
        private readonly ShiftAccessService $shiftAccess,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @param  ReportPeriod|null  $period
     * @return array<string, mixed>
     */
    public function snapshot(User $user, array $filters, ?array $period = null): array
    {
        $storeId = isset($filters['store_id']) ? (int) $filters['store_id'] : null;
        $storeIds = $this->scope->storeIds($user, $storeId);
        $period ??= $this->periods->resolve($filters);
        $sales = $user->can(PermissionsEnum::SALES_VIEW->value);
        $profit = $sales && $user->can(PermissionsEnum::DASHBOARD_PROFIT_VIEW->value);
        $inventory = $user->can(PermissionsEnum::STOCK_ALERTS_VIEW->value);
        $shifts = $this->shiftAccess->canViewHistory($user);

        // A short read transaction keeps the widgets on one database snapshot.
        return DB::transaction(function () use ($user, $filters, $storeId, $storeIds, $period, $sales, $profit, $inventory, $shifts): array {
            $segments = ReportSegments::bounds($period['segments']);
            $comparisonSegments = ReportSegments::bounds($period['comparison_segments']);
            $orders = $this->orders($user, $storeIds, $segments);
            $current = $sales ? $this->summary($orders, $profit) : null;
            $previousOrders = $comparisonSegments === [] ? null : $this->orders($user, $storeIds, $comparisonSegments);
            $allSales = $user->can(PermissionsEnum::SALES_VIEW_ALL->value);
            $selection = [
                'actor' => $user->id, 'store' => $storeId, 'stores' => $storeIds, 'from' => $period['from'], 'to' => $period['to'],
                'cutoff' => ReportSegments::utcString($period['now']), 'end' => ReportSegments::utcString($period['end']),
                'segments' => $segments, 'comparison' => $comparisonSegments,
            ];

            return [
                'generated_at' => $selection['cutoff'],
                'filters' => ['store_id' => $storeId, 'preset' => $period['preset'], 'comparison' => $period['comparison'],
                    'from' => $period['from'], 'to' => $period['to']],
                'period' => ['start' => $period['start']->toISOString(), 'end' => $selection['end'],
                    'comparison_start' => $period['comparison_start']?->toISOString(), 'comparison_end' => $period['comparison_end']?->toISOString(),
                    'timezone' => $period['timezone'], 'segments' => $segments, 'comparison_segments' => $comparisonSegments,
                    'timezone_changed' => $period['timezone_changed'], 'elapsed_only' => $period['elapsed_only'],
                    'reference_before' => $period['reference_before']->toISOString()],
                'links' => [
                    'sales' => $sales ? route('sales-orders', ['report_period' => ReportSelection::seal([
                        ...$selection, 'basis' => 'fulfilled', 'all' => $allSales,
                    ])]) : null,
                    'shifts' => $shifts ? route('shifts', ['report_period' => ReportSelection::seal([
                        ...$selection, 'basis' => 'closed', 'all' => $user->can(PermissionsEnum::SHIFTS_VIEW_ALL->value),
                    ])]) : null,
                ],
                'capabilities' => ['sales' => $sales, 'profit' => $profit, 'inventory' => $inventory, 'shifts' => $shifts,
                    'inventory_details' => $user->can(PermissionsEnum::INVENTORY_VIEW->value),
                    'all_sales' => $allSales],
                'store_count' => count($storeIds),
                'sales' => $current,
                'comparison' => $sales && $previousOrders !== null ? $this->summary($previousOrders, $profit) : null,
                'trend' => $sales ? $this->trend($orders, $previousOrders, $period) : null,
                'products' => $sales ? $this->products($orders, $profit) : null,
                'inventory' => $inventory ? $this->inventory($storeIds) : null,
                'collections' => $sales ? $this->collections($user, $storeIds, $segments, $period['from'], $period['to']) : null,
                'shifts' => $shifts ? $this->shifts($user, $storeId, $segments) : null,
                'stores' => $sales && $storeId === null ? $this->storePerformance($user, $storeIds, $orders, $profit, (int) ($filters['store_page'] ?? 1)) : null,
            ];
        });
    }

    /**
     * @param  list<int>  $storeIds
     * @param  list<SegmentBounds>  $segments
     */
    private function orders(User $user, array $storeIds, array $segments): Builder
    {
        $orders = DB::table('sales_orders')->whereIn('store_id', $storeIds)
            ->when(! $user->can(PermissionsEnum::SALES_VIEW_ALL->value), fn ($q) => $q->where('user_id', $user->id))
            ->whereIn('status', ['fulfilled', 'completed']);
        ReportSegments::constrain($orders, 'fulfilled_at', $segments);

        return $orders;
    }

    /**
     * Walk historical allocations in line order. SQLite otherwise promotes SQL decimal
     * products and sums to binary floats; aggregate only after reading each stored value.
     *
     * @return Generator<int, array{row: stdClass, revenue: BigDecimal, cost: BigDecimal|null}>
     */
    private function lines(Builder $orders, bool $profit): Generator
    {
        $query = DB::table('sales_order_items as i')
            ->joinSub((clone $orders)->select('id', 'store_id'), 'o', 'o.id', '=', 'i.sales_order_id')
            ->select('i.id', 'i.sales_order_id', 'i.product_variant_id', 'o.store_id', 'i.net_sales_amount', 'i.quantity', 'i.conversion_factor')
            ->orderBy('i.sales_order_id')->orderBy('i.id');
        if ($profit) {
            $query->leftJoin('sales_order_stock_allocations as a', 'a.sales_order_item_id', '=', 'i.id')
                ->addSelect('a.quantity as allocated', 'a.unit_cost');
        }

        $line = null;
        $allocated = BigDecimal::zero();
        $cost = BigDecimal::zero();
        $missing = false;
        foreach ($query->cursor() as $row) {
            if ($line !== null && $line->id !== $row->id) {
                yield $this->line($line, $allocated, $cost, $missing);
                $allocated = BigDecimal::zero();
                $cost = BigDecimal::zero();
                $missing = false;
            }
            $line = $row;
            if ($profit) {
                if ($row->unit_cost === null) {
                    $missing = true;
                } else {
                    $quantity = (int) $row->allocated;
                    $allocated = $allocated->plus($quantity);
                    $cost = $cost->plus($this->decimal($row->unit_cost)->multipliedBy($quantity));
                }
            }
        }
        if ($line !== null) {
            yield $this->line($line, $allocated, $cost, $missing);
        }
    }

    /** @return array{row: stdClass, revenue: BigDecimal, cost: BigDecimal|null} */
    private function line(stdClass $row, BigDecimal $allocated, BigDecimal $cost, bool $missing): array
    {
        $expected = BigDecimal::of((int) $row->quantity)->multipliedBy((int) $row->conversion_factor);
        $complete = ! $missing && $allocated->isEqualTo($expected) && $row->net_sales_amount !== null;

        return ['row' => $row, 'revenue' => $this->decimal($row->net_sales_amount ?? 0), 'cost' => $complete ? $cost : null];
    }

    /** @return LineTotals */
    private function emptyLineTotals(): array
    {
        return ['revenue' => BigDecimal::zero(), 'known_cost' => BigDecimal::zero(), 'known_revenue' => BigDecimal::zero(),
            'missing' => 0, 'count' => 0, 'orders' => 0, 'last_order' => null];
    }

    /** @return array<int, LineTotals> */
    private function lineTotals(Builder $orders, bool $profit, ?string $group = null): array
    {
        $totals = [];
        foreach ($this->lines($orders, $profit) as ['row' => $row, 'revenue' => $revenue, 'cost' => $cost]) {
            $key = $group === null ? 0 : (int) $row->{$group};
            $orderId = (int) $row->sales_order_id;
            $total = $totals[$key] ?? $this->emptyLineTotals();
            $total['revenue'] = $total['revenue']->plus($revenue);
            $total['count']++;
            if ($total['last_order'] !== $orderId) {
                $total['orders']++;
                $total['last_order'] = $orderId;
            }
            if ($cost === null) {
                $total['missing']++;
            } else {
                $total['known_cost'] = $total['known_cost']->plus($cost);
                $total['known_revenue'] = $total['known_revenue']->plus($revenue);
            }
            $totals[$key] = $total;
        }

        return $totals;
    }

    /** @return array<int, array{sales: BigDecimal, count: int}> */
    private function orderTotals(Builder $orders, ?string $group = null): array
    {
        $totals = [];
        foreach ($orders->addSelect('total', 'tax_amount')->cursor() as $row) {
            if ($group !== null && $row->{$group} === null) {
                continue;
            }
            $key = $group === null ? 0 : (int) $row->{$group};
            $total = $totals[$key] ?? ['sales' => BigDecimal::zero(), 'count' => 0];
            $totals[$key] = ['sales' => $total['sales']->plus($this->decimal($row->total)->minus($this->decimal($row->tax_amount))),
                'count' => $total['count'] + 1];
        }

        return $totals;
    }

    /** @return array<string, mixed> */
    private function summary(Builder $orders, bool $profit): array
    {
        $total = $this->orderTotals(clone $orders)[0] ?? null;
        $count = $total['count'] ?? 0;
        $net = $total['sales'] ?? BigDecimal::zero();
        $exactAverage = null;
        if ($count > 0) {
            try {
                $exactAverage = $this->exact($net->dividedByExact($count));
            } catch (RoundingNecessaryException) {
                // A repeating average has no exact decimal representation.
            }
        }

        return ['net_sales' => $this->money($net), 'order_count' => $count,
            'average_sale' => $count > 0 ? $net->dividedBy($count, 2, RoundingMode::HalfUp)->toFloat() : null,
            'exact' => ['net_sales' => $this->exact($net), 'average_sale' => $exactAverage],
            'profitability' => $profit ? $this->profitability($this->lineTotals($orders, true)[0] ?? null, $count, $net) : null];
    }

    /** @param LineTotals|null $row
     * @return array<string, mixed>
     */
    private function profitability(?array $row, int $orders, BigDecimal $net): array
    {
        $row ??= $this->emptyLineTotals();
        $missing = $row['missing'] + max(0, $orders - $row['orders']);
        $complete = $missing === 0;
        $hasKnownCost = $complete || $row['missing'] < $row['count'];
        $knownCost = $row['known_cost'];
        $knownProfit = $row['known_revenue']->minus($knownCost);
        $profit = $net->minus($knownCost);
        $lines = $row['count'];

        return ['complete' => $complete, 'gross_profit' => $complete ? $this->money($profit) : null,
            'margin' => $complete && $net->isPositive() ? $profit->multipliedBy(100)->dividedBy($net, 2, RoundingMode::HalfUp)->toFloat() : null,
            'cost_of_goods' => $complete ? $this->money($knownCost) : null, 'known_cost' => $this->money($knownCost),
            'known_profit' => $this->money($knownProfit),
            'missing_lines' => $missing, 'cost_coverage' => $complete ? 100 : ($lines > 0 ? round(max(0, $lines - $missing) / $lines * 100, 1) : 0),
            'exact' => ['gross_profit' => $complete ? $this->exact($profit) : null,
                'cost_of_goods' => $complete ? $this->exact($knownCost) : null, 'known_cost' => $hasKnownCost ? $this->exact($knownCost) : null,
                'known_profit' => $hasKnownCost ? $this->exact($knownProfit) : null]];
    }

    /** @return list<array<string, mixed>> */
    private function products(Builder $orders, bool $profit): array
    {
        $totals = $this->lineTotals($orders, $profit, 'product_variant_id');
        $ids = array_keys($totals);
        usort($ids, fn (int $a, int $b): int => $totals[$b]['revenue']->compareTo($totals[$a]['revenue']) ?: $a <=> $b);
        $ids = array_slice($ids, 0, 8);
        $variants = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->whereIn('v.id', $ids)->get(['v.id', 'v.identifier', 'p.name'])->keyBy('id');

        $products = [];
        foreach ($ids as $id) {
            $variant = $variants->get($id);
            if ($variant === null) {
                continue;
            }
            $row = $totals[$id];
            $net = $row['revenue'];
            $products[] = ['variant_id' => $id, 'name' => $variant->name, 'identifier' => $variant->identifier,
                'net_sales' => $this->money($net), 'exact' => ['net_sales' => $this->exact($net)],
                'profitability' => $profit ? $this->profitability($row, $row['orders'], $net) : null];
        }

        return $products;
    }

    /** @param ReportPeriod $period
     * @return array<string, mixed>
     */
    private function trend(Builder $orders, ?Builder $previous, array $period): array
    {
        $from = CarbonImmutable::parse($period['from'], 'UTC');
        $days = $from->diffInDays(CarbonImmutable::parse($period['to'], 'UTC')) + 1;
        $step = $days === 1.0 ? 'hour' : ($days > 90 ? 'week' : 'day');
        $current = $this->buckets($orders, $period['segments'], $from, $step);
        $comparison = $previous !== null && $period['comparison_from'] !== null
            ? $this->buckets($previous, $period['comparison_segments'], CarbonImmutable::parse($period['comparison_from'], 'UTC'), $step) : [];

        return ['granularity' => $step, 'points' => array_map(fn (array $point, int $i): array => [
            'at' => $point['at'], 'sales' => $point['sales'], 'comparison' => $comparison[$i]['sales'] ?? null,
            'comparison_at' => $comparison[$i]['at'] ?? null,
            'exact' => ['sales' => $point['exact'], 'comparison' => $comparison[$i]['exact'] ?? null],
        ], $current, array_keys($current)), 'comparison_points' => $comparison];
    }

    /**
     * @param  list<Segment>  $segments
     * @return list<array{at: string, sales: float, exact: string}>
     */
    private function buckets(Builder $orders, array $segments, CarbonImmutable $from, string $step): array
    {
        $cases = [];
        $bindings = [];
        $points = [];
        $indices = [];
        foreach ($segments as $segment) {
            $cursor = $segment['start']->setTimezone($segment['timezone']);
            $end = $segment['end'];
            while ($cursor->lt($end)) {
                $day = CarbonImmutable::parse($cursor->toDateString(), 'UTC');
                $midnight = $day->shiftTimezone($segment['timezone']);
                $nextMidnight = $day->addDay()->shiftTimezone($segment['timezone']);
                if ($step === 'hour') {
                    $bucket = $midnight->addHours(intdiv($cursor->getTimestamp() - $midnight->getTimestamp(), 3600));
                    $next = $bucket->addHour()->min($nextMidnight);
                } elseif ($step === 'week') {
                    $offsetDays = (int) $from->diffInDays($day);
                    $week = $day->subDays($offsetDays % 7);
                    $bucket = $week->shiftTimezone($segment['timezone']);
                    $next = $week->addWeek()->shiftTimezone($segment['timezone']);
                } else {
                    $bucket = $midnight;
                    $next = $nextMidnight;
                }
                // Offset is part of an hourly key so the two fall-back hours stay distinct.
                $key = $step === 'hour' ? $bucket->toIso8601String() : $bucket->toDateString();
                if (! isset($indices[$key])) {
                    $indices[$key] = count($points);
                    $points[] = ['at' => $bucket->toIso8601String(), 'sales' => 0.0, 'exact' => '0'];
                }
                $cases[] = 'WHEN fulfilled_at >= ? AND fulfilled_at < ? THEN ?';
                $bindings[] = ReportSegments::storageDate($cursor);
                $bindings[] = ReportSegments::storageDate($next->min($end));
                $bindings[] = $indices[$key];
                $cursor = $next;
            }
        }
        if ($points === []) {
            return [];
        }
        $rows = $this->orderTotals((clone $orders)->selectRaw('CASE ' . implode(' ', $cases) . ' END as bucket', $bindings), 'bucket');
        foreach ($points as $index => $point) {
            if (isset($rows[$index])) {
                $sales = $rows[$index]['sales'];
                $points[$index] = ['at' => $point['at'], 'sales' => $this->money($sales), 'exact' => $this->exact($sales)];
            }
        }

        return $points;
    }

    /** @param list<int> $storeIds
     * @return array<string, mixed>
     */
    private function inventory(array $storeIds): array
    {
        $now = app(BusinessClock::class)->localNow();
        $today = $now->toDateString();
        $positions = $this->alerts->storePositions($storeIds, $today);
        // Aggregate the derived positions, not quantities pooled across stores.
        $summary = DB::query()->fromSub($positions, 'positions')
            ->selectRaw('SUM(CASE WHEN stock <= 0 THEN 1 ELSE 0 END) as stockouts, SUM(CASE WHEN stock > 0 AND stock < minimum_stock_level THEN 1 ELSE 0 END) as low_stock')->first();
        $low = (clone $positions)->where(fn ($q) => $q->where('position.stock', '<=', 0)->orWhereColumn('position.stock', '<', 'variant.minimum_stock_level'))
            ->orderBy('position.stock')->orderBy('variant.id')->orderBy('position.store_id')->limit(5)->get();
        $days = max(0, (int) Setting::get('expiry_alert_days', 30));
        $batches = Batch::query()->from('batches as b')->join('product_variants as v', 'v.id', '=', 'b.product_variant_id')
            ->join('products as p', 'p.id', '=', 'v.product_id')->join('stores as s', 's.id', '=', 'b.store_id')
            ->whereIn('b.store_id', $storeIds)->where('b.status', 'active')->where('b.remaining_quantity', '>', 0)
            ->whereNotNull('b.expiry_date')->whereNull('s.deleted_at')->where('s.status', 'active');
        $endExclusive = $now->addDays($days + 1)->toDateString();
        $expired = (clone $batches)->expiredOn($today)->count();
        $expiring = $days > 0 ? (clone $batches)->withinExpiry($today)->where('b.expiry_date', '<', $endExclusive)->count() : 0;
        $expiry = $batches->where(fn ($query) => $query->expiredOn($today)
            ->when($days > 0, fn ($query) => $query->orWhere('b.expiry_date', '<', $endExclusive)))
            ->orderBy('b.expiry_date')->orderBy('b.id')->limit(4)->toBase()
            ->get(['b.id as batch_id', 'b.product_variant_id as variant_id', 'p.name as product_name', 'b.store_id', 's.name as store_name', 'b.remaining_quantity as quantity', 'b.expiry_date']);

        return ['stockouts' => (int) ($summary->stockouts ?? 0), 'low_stock' => (int) ($summary->low_stock ?? 0),
            'expired' => $expired, 'expiring' => $expiring, 'expiry_days' => $days,
            'stock_items' => $low->map(fn (stdClass $r): array => ['variant_id' => (int) $r->id, 'name' => $r->product_name,
                'identifier' => $r->identifier, 'store_id' => (int) $r->store_id, 'store_name' => $r->store_name,
                'quantity' => (int) $r->stock, 'minimum' => $r->minimum_stock_level === null ? null : (int) $r->minimum_stock_level])->all(),
            'expiry_items' => $expiry->map(fn (stdClass $r): array => (array) $r)->all()];
    }

    /**
     * @param  list<int>  $storeIds
     * @param  list<SegmentBounds>  $segments
     * @return array<string, mixed>
     */
    private function collections(User $user, array $storeIds, array $segments, string $from, string $to): array
    {
        // The physical receipt stays unique and its original collector and receiving store retain attribution.
        $own = ! $user->can(PermissionsEnum::SALES_VIEW_ALL->value);
        $replacements = (new SalesPaymentReplacement)->getTable();
        $payments = DB::table('sales_order_payments as p')->join('sales_orders as o', 'o.id', '=', 'p.sales_order_id')
            ->leftJoin($replacements . ' as superseded', 'superseded.predecessor_payment_id', '=', 'p.id')
            ->leftJoin($replacements . ' as introduced', 'introduced.replacement_payment_id', '=', 'p.id')
            ->leftJoin('sales_order_payments as root', 'root.id', '=', 'introduced.root_payment_id')
            ->whereNull('superseded.id')
            ->where(function (Builder $rows) use ($user, $storeIds, $segments, $from, $to, $own): void {
                $rows->where(function (Builder $proven) use ($user, $storeIds, $segments, $from, $to, $own): void {
                    $proven->whereBetween('p.effective_business_date', [$from, $to])->whereIn('p.receiving_store_id', $storeIds)
                        ->when($own, fn (Builder $query) => $query->where('p.user_id', $user->id));
                    ReportSegments::constrain($proven, 'p.effective_at', $segments, withMicroseconds: true);
                })->orWhere(function (Builder $reference) use ($user, $storeIds, $segments, $own): void {
                    // With no receipt evidence, preserve the pre-change registration-based classification and scope.
                    $reference->whereNull('p.effective_at')->whereIn('o.store_id', $storeIds)
                        ->when($own, fn (Builder $query) => $query->where('o.user_id', $user->id));
                    $reference->where(function (Builder $timing) use ($segments): void {
                        $timing->where(function (Builder $original) use ($segments): void {
                            $original->whereNull('root.id');
                            ReportSegments::constrain($original, 'p.created_at', $segments);
                        })->orWhere(function (Builder $replacement) use ($segments): void {
                            $replacement->whereNotNull('root.id');
                            ReportSegments::constrain($replacement, 'root.created_at', $segments);
                        });
                    });
                });
            });
        $rows = $payments->select('p.payment_method', 'p.amount')->cursor();

        $methods = [];
        $total = BigDecimal::zero();
        foreach ($rows as $row) {
            $amount = $this->decimal($row->amount);
            $methods[$row->payment_method] = ($methods[$row->payment_method] ?? BigDecimal::zero())->plus($amount);
            $total = $total->plus($amount);
        }
        ksort($methods);

        return ['total' => $this->money($total), 'exact' => ['total' => $this->exact($total)], 'methods' => array_map(
            fn (string $method, BigDecimal $amount): array => ['method' => $method, 'amount' => $this->money($amount),
                'exact' => ['amount' => $this->exact($amount)]],
            array_keys($methods), array_values($methods),
        )];
    }

    /**
     * @param  list<SegmentBounds>  $segments
     * @return array<string, mixed>
     */
    private function shifts(User $user, ?int $storeId, array $segments): array
    {
        $base = $this->shiftAccess->visibleShifts($user, $storeId);
        $closing = (clone $base)->whereIn('status', ['closed', 'forced_close']);
        ReportSegments::constrain($closing, 'closed_at', $segments);
        $closed = $closing->select('difference')->toBase()->cursor();
        $closedCount = 0;
        $shortages = BigDecimal::zero();
        $overages = BigDecimal::zero();
        foreach ($closed as $row) {
            $closedCount++;
            $difference = $this->decimal($row->difference ?? 0);
            if ($difference->isNegative()) {
                $shortages = $shortages->minus($difference);
            } else {
                $overages = $overages->plus($difference);
            }
        }

        $open = (clone $base)->where('cash_register_shifts.status', 'open');
        $openCount = (clone $open)->count();
        $rows = $open
            ->join('cash_registers as r', 'r.id', '=', 'cash_register_shifts.cash_register_id')
            ->join('stores as s', 's.id', '=', 'r.store_id')->leftJoin('users as u', 'u.id', '=', 'cash_register_shifts.user_id')
            ->select('cash_register_shifts.*', 'r.name as register_name', 's.name as store_name', 'u.first_name', 'u.last_name')
            ->orderBy('cash_register_shifts.opened_at')->limit(5)->get();

        return ['open_count' => $openCount, 'closed_count' => $closedCount,
            'shortages' => $this->money($shortages), 'overages' => $this->money($overages),
            'exact' => ['shortages' => $this->exact($shortages), 'overages' => $this->exact($overages)],
            'open' => $rows->map(function (CashRegisterShift $shift): array {
                $cash = $this->cashShifts->reconciliation($shift);
                $expected = $this->decimal($cash['exact']['expected_closing']);
                $openedAt = CarbonImmutable::parse($shift->getRawOriginal('opened_at'), config('app.timezone'));

                return ['id' => $shift->id, 'register_name' => $shift->getAttribute('register_name'), 'store_name' => $shift->getAttribute('store_name'),
                    'cashier' => mb_trim(($shift->getAttribute('first_name') ?? '') . ' ' . ($shift->getAttribute('last_name') ?? '')),
                    'expected_cash' => $this->money($expected), 'exact' => ['expected_cash' => $this->exact($expected)],
                    'has_missing_receipt_evidence' => $cash['has_missing_receipt_evidence'], 'opened_at' => $openedAt->toISOString()];
            })->all()];
    }

    /** @param list<int> $storeIds
     * @return array<string, mixed>
     */
    private function storePerformance(User $user, array $storeIds, Builder $orders, bool $profit, int $page): array
    {
        $stores = $this->scope->stores($user)->whereIn('id', $storeIds)->values();
        $totals = $this->orderTotals((clone $orders)->select('store_id'), 'store_id');
        $costs = $profit ? $this->lineTotals($orders, true, 'store_id') : [];
        $lastPage = max(1, (int) ceil($stores->count() / 10));
        $page = min($page, $lastPage);

        return ['data' => $stores->slice(($page - 1) * 10, 10)->map(function ($store) use ($totals, $costs, $profit): array {
            $row = $totals[$store->id] ?? null;
            $net = $row['sales'] ?? BigDecimal::zero();
            $count = $row['count'] ?? 0;

            return ['id' => $store->id, 'name' => $store->name, 'code' => $store->code,
                'net_sales' => $this->money($net), 'exact' => ['net_sales' => $this->exact($net)],
                'order_count' => $count, 'profitability' => $profit ? $this->profitability($costs[$store->id] ?? null, $count, $net) : null];
        })->values()->all(), 'meta' => ['current_page' => $page, 'last_page' => $lastPage, 'per_page' => 10, 'total' => $stores->count()]];
    }

    private function decimal(mixed $value): BigDecimal
    {
        return is_float($value) ? BigDecimal::fromFloatShortest($value) : BigDecimal::of((string) $value);
    }

    private function exact(BigDecimal $value): string
    {
        return $value->strippedOfTrailingZeros()->toString();
    }

    private function money(BigDecimal $value): float
    {
        return $value->toScale(2, RoundingMode::HalfUp)->toFloat();
    }
}
