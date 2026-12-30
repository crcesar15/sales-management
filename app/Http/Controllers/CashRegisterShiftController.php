<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PermissionsEnum;
use App\Http\Requests\CashRegisterMovements\StoreMovementRequest;
use App\Http\Requests\CashRegisterShifts\CloseShiftRequest;
use App\Http\Requests\CashRegisterShifts\DiscardShiftDraftsRequest;
use App\Http\Requests\CashRegisterShifts\ForceCloseShiftRequest;
use App\Http\Requests\CashRegisterShifts\IndexShiftRequest;
use App\Http\Requests\CashRegisterShifts\OpenShiftRequest;
use App\Http\Requests\CashRegisterShifts\ReviewShiftClosingRequest;
use App\Http\Requests\CashRegisterShifts\StoreShiftCorrectionRequest;
use App\Http\Resources\CashRegisterShift\CashRegisterCorrectionResource;
use App\Http\Resources\CashRegisterShift\CashRegisterShiftCollection;
use App\Http\Resources\CashRegisterShift\CashRegisterShiftResource;
use App\Http\Resources\CashRegisterShift\ShiftClosureResultResource;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Store;
use App\Models\User;
use App\Services\CashRegisterCorrectionService;
use App\Services\CashRegisterShiftService;
use App\Services\ReceiptReassignmentService;
use App\Services\ReportingScopeService;
use App\Services\SalesOrderService;
use App\Services\SalesPaymentAnnulmentService;
use App\Services\SalesPaymentReplacementService;
use App\Services\ShiftAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Inertia\Support\Header;
use InvalidArgumentException;

final class CashRegisterShiftController extends Controller
{
    public function __construct(
        private readonly CashRegisterShiftService $shiftService,
        private readonly ShiftAccessService $shiftAccess,
    ) {}

    public function index(IndexShiftRequest $request): InertiaResponse
    {
        $this->authorize(PermissionsEnum::SHIFTS_VIEW);

        $actor = $request->user() ?? abort(401);
        $selection = $request->reportSelection($actor);
        $filters = [
            'store_id' => $request->integer('store_id') ?: null,
            'date_basis' => $request->string('date_basis', 'opened')->toString(),
            'report_to' => $request->string('report_to')->toString() ?: null,
            'cash_register_id' => request()->integer('cash_register_id') ?: null,
            'user_id' => request()->integer('user_id') ?: null,
            'status' => request()->string('status')->value() ?: null,
            'date_from' => request()->string('date_from')->value() ?: null,
            'date_to' => request()->string('date_to')->value() ?: null,
        ];

        if ($selection !== null) {
            $period = $selection->filters();
            $filters = [...$filters, 'store_id' => $period['store_id'], 'date_basis' => $period['date_basis'], 'report_to' => $period['report_to'],
                'date_from' => $period['from'], 'date_to' => $period['to'], 'report_period' => $request->string('report_period')->toString()];
        }
        $shifts = $this->shiftService->list(
            filters: $filters,
            perPage: request()->integer('per_page', 20),
            actor: $actor,
            selection: $selection,
        );

        $visibleShifts = $this->shiftAccess->visibleShifts($actor, $filters['store_id']);
        $selection?->restrictShifts($visibleShifts, $actor);
        $registers = CashRegister::query()
            ->whereIn('id', (clone $visibleShifts)->select('cash_register_id'))
            ->with(['store' => fn ($store) => $store->withTrashed()->select('id', 'name')])
            ->orderBy('name')->get()->map(self::registerOption(...));
        $openingRegisters = $this->shiftAccess->availableRegisters($actor)
            ->with('store:id,name')
            ->orderBy('name')->get()->map(self::registerOption(...));
        $cashiers = User::withTrashed()->whereIn('id', $visibleShifts->select('user_id'))
            ->orderBy('first_name')->get(['id', 'first_name', 'last_name'])
            ->map(fn (User $cashier) => ['id' => $cashier->id, 'full_name' => $cashier->full_name]);

        return Inertia::render('CashRegisterShifts/Index', [
            'shifts' => new CashRegisterShiftCollection($shifts),
            'registers' => $registers,
            'openingRegisters' => $openingRegisters,
            'stores' => app(ReportingScopeService::class)->stores($actor)->map->only(['id', 'name']),
            'cashiers' => $cashiers,
            'filters' => array_merge($filters, ['per_page' => request()->integer('per_page', 20)]),
        ]);
    }

    public function openShift(OpenShiftRequest $request): RedirectResponse
    {
        $actor = $request->user() ?? abort(401);
        $validated = $request->validated();

        /** @var CashRegister $register */
        $register = CashRegister::query()->findOrFail($validated['cash_register_id']);

        try {
            $this->shiftAccess->assertCanOpen($actor, $register);
            $this->shiftService->openShift(
                register: $register,
                cashier: $actor,
                openingBalance: $validated['opening_balance'],
                openingNotes: $validated['opening_notes'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['shift' => $e->getMessage()]);
        }

        return redirect()->route('shifts');
    }

    public function currentClose(): InertiaResponse
    {
        $actor = auth()->user() ?? abort(401);
        $shift = $this->shiftAccess->findOwnOpenShift($actor) ?? abort(404);
        abort_unless($this->shiftAccess->canClose($actor, $shift) || $this->shiftAccess->canClose($actor, $shift, exceptional: true), 403);

        return Inertia::render('CashRegisterShifts/CurrentClose', [
            'shift' => ['id' => $shift->id],
        ]);
    }

    public function closingSummary(ReviewShiftClosingRequest $request, CashRegisterShift $shift): JsonResponse
    {
        $validated = $request->validated();

        try {
            $summary = $this->shiftService->reviewClosing(
                $shift,
                $request->user() ?? abort(401),
                $validated['closing_balance'],
                $validated['exceptional'],
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $summary]);
    }

    /** Return the discarded count or reject a stale selection as a whole; never close the shift here. */
    public function discardDrafts(DiscardShiftDraftsRequest $request, CashRegisterShift $shift, SalesOrderService $salesOrders): JsonResponse
    {
        try {
            $discardedCount = $salesOrders->discardClosingDrafts(
                $shift,
                $request->user() ?? abort(401),
                $request->saleIds(),
                $request->validated('reason'),
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['discarded_count' => $discardedCount]);
    }

    public function closeShift(CloseShiftRequest $request, CashRegisterShift $shift): RedirectResponse|JsonResponse
    {
        $actor = $request->user() ?? abort(401);
        $validated = $request->validated();
        $returnRepresentation = $this->wantsClosureResult($request);

        try {
            $closedShift = $this->shiftService->closeShift(
                shift: $shift,
                closingBalance: $validated['closing_balance'],
                closingNotes: $validated['closing_notes'] ?? null,
                discrepancyReason: $validated['discrepancy_reason'] ?? null,
                actor: $actor,
                reviewToken: $validated['review_token'] ?? null,
                qrReview: $request->qrClosureReview(),
            );
        } catch (InvalidArgumentException $e) {
            return $returnRepresentation
                ? response()->json(['message' => $e->getMessage()], 422)
                : redirect()->back()->withErrors(['shift' => $e->getMessage()]);
        }

        return $this->closureResponse($closedShift, $actor, $returnRepresentation);
    }

    public function forceCloseShift(ForceCloseShiftRequest $request, CashRegisterShift $shift): RedirectResponse|JsonResponse
    {
        $actor = $request->user() ?? abort(401);
        $validated = $request->validated();
        $returnRepresentation = $this->wantsClosureResult($request);

        try {
            $closedShift = $this->shiftService->forceCloseShift(
                shift: $shift,
                manager: $actor,
                closingBalance: $validated['closing_balance'],
                closingNotes: $validated['closing_notes'] ?? null,
                discrepancyReason: $validated['discrepancy_reason'] ?? null,
                reviewToken: $validated['review_token'] ?? null,
                qrReview: $request->qrClosureReview(),
            );
        } catch (InvalidArgumentException $e) {
            return $returnRepresentation
                ? response()->json(['message' => $e->getMessage()], 422)
                : redirect()->back()->withErrors(['shift' => $e->getMessage()]);
        }

        return $this->closureResponse($closedShift, $actor, $returnRepresentation);
    }

    public function show(CashRegisterShift $shift, ReceiptReassignmentService $receiptReassignments, SalesPaymentAnnulmentService $annulments, SalesPaymentReplacementService $replacements): InertiaResponse
    {
        $this->authorize(PermissionsEnum::SHIFTS_VIEW);

        $actor = auth()->user() ?? abort(401);
        abort_unless($this->shiftAccess->canViewShift($actor, $shift), 403);
        $shift->load([
            'register.store' => fn ($store) => $store->withTrashed(),
            'cashier' => fn ($cashier) => $cashier->withTrashed()->select('id', 'first_name', 'last_name'),
            'closer:id,first_name,last_name',
            'movements.user' => fn ($user) => $user->withTrashed()->select('id', 'first_name', 'last_name'),
            'corrections' => fn ($corrections) => $corrections->orderBy('id')->with('actor:id,first_name,last_name'),
        ]);
        $rights = $this->shiftAccess->correctionRights($actor, $shift);
        $reconciliation = $this->shiftService->reconciliation($shift);
        if ($shift->status === CashRegisterShiftStatus::OPEN) {
            unset($reconciliation['expected_closing'], $reconciliation['exact']['expected_closing']);
        }

        return Inertia::render('CashRegisterShifts/Show/Index', [
            'shift' => (new CashRegisterShiftResource($shift))->resolve(),
            'cancellationCashOutflows' => $this->shiftService->cancellationCashOutflows($shift),
            'reconciliation' => [
                ...$reconciliation,
                'has_frozen_breakdown' => $shift->closing_snapshot !== null,
                ...$shift->committedQrReview(),
            ],
            'corrections' => CashRegisterCorrectionResource::collection($shift->corrections)->resolve(),
            'receipt_corrections' => [...$receiptReassignments->shiftHistory($actor, $shift), ...$annulments->forShift($actor, $shift), ...$replacements->forShift($actor, $shift)],
            'comparison' => $this->shiftService->historicalComparison($shift),
            'canCorrectOpening' => $rights['opening'],
            'canCorrectMovements' => $rights['movements'],
        ]);
    }

    public function storeCorrection(StoreShiftCorrectionRequest $request, CashRegisterShift $shift, CashRegisterCorrectionService $corrections): RedirectResponse
    {
        $this->authorize(PermissionsEnum::SHIFTS_MANAGE);
        $validated = $request->validated();

        try {
            $corrections->record($shift, $request->user() ?? abort(401), [
                'request_id' => $validated['request_id'],
                'mode' => $validated['mode'],
                'movement_id' => isset($validated['movement_id']) ? (int) $validated['movement_id'] : null,
                'previous_id' => isset($validated['previous_id']) ? (int) $validated['previous_id'] : null,
                'action' => $validated['action'],
                'amount' => $validated['amount'] ?? null,
                'type' => $validated['type'] ?? null,
                'reason' => $validated['reason'],
                'original_precision' => isset($validated['original_precision']) ? (int) $validated['original_precision'] : null,
                'precision_evidence' => $validated['precision_evidence'] ?? null,
            ]);
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->withErrors(['correction' => $exception->getMessage()]);
        }

        return redirect()->route('shifts.show', $shift);
    }

    public function addMovement(StoreMovementRequest $request, CashRegisterShift $shift): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $this->shiftService->addMovement(
                shift: $shift,
                type: $validated['type'],
                amount: $validated['amount'],
                reason: $validated['reason'],
                user: $request->user() ?? abort(401),
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['movement' => $e->getMessage()]);
        }

        return redirect()->route('shifts.show', $shift->id)->with('success', 'Movement added successfully.');
    }

    /** @return array{id: int, name: string, code: string, store: array{id: int, name: string}} */
    private static function registerOption(CashRegister $register): array
    {
        /** @var Store $store */
        $store = $register->store;

        return [
            'id' => $register->id,
            'name' => $register->name,
            'code' => $register->code,
            'store' => ['id' => $store->id, 'name' => $store->name],
        ];
    }

    private function wantsClosureResult(Request $request): bool
    {
        return ! $request->hasHeader(Header::INERTIA)
            && $request->header('Prefer') === 'return=representation'
            && ($request->getAcceptableContentTypes()[0] ?? null) === 'application/json';
    }

    private function closureResponse(CashRegisterShift $shift, User $actor, bool $returnRepresentation): RedirectResponse|JsonResponse
    {
        $canViewHistory = $this->shiftAccess->canViewHistory($actor);

        return $returnRepresentation
            ? (new ShiftClosureResultResource($shift, $canViewHistory))->response()
            : redirect()->route($canViewHistory ? 'shifts' : 'home');
    }
}
