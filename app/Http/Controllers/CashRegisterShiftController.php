<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PermissionsEnum;
use App\Http\Requests\CashRegisterMovements\StoreMovementRequest;
use App\Http\Requests\CashRegisterShifts\CloseShiftRequest;
use App\Http\Requests\CashRegisterShifts\ForceCloseShiftRequest;
use App\Http\Requests\CashRegisterShifts\IndexShiftRequest;
use App\Http\Requests\CashRegisterShifts\OpenShiftRequest;
use App\Http\Resources\CashRegisterShift\CashRegisterShiftCollection;
use App\Http\Resources\CashRegisterShift\CashRegisterShiftResource;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Store;
use App\Models\User;
use App\Services\CashRegisterShiftService;
use App\Services\ReportingScopeService;
use App\Services\ShiftAccessService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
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

        $shifts = $this->shiftService->list(
            filters: $filters,
            perPage: request()->integer('per_page', 20),
            actor: $actor,
        );

        $visibleShifts = $this->shiftAccess->visibleShifts($actor, $filters['store_id']);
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
        $validated = $request->validated();

        /** @var CashRegister $register */
        $register = CashRegister::query()->findOrFail($validated['cash_register_id']);

        try {
            $this->shiftService->openShift(
                register: $register,
                cashier: $request->user() ?? abort(401),
                openingBalance: $validated['opening_balance'],
                openingNotes: $validated['opening_notes'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['shift' => $e->getMessage()]);
        }

        return redirect()->route('shifts');
    }

    public function closeShift(CloseShiftRequest $request, CashRegisterShift $shift): RedirectResponse
    {
        // If not the shift opener, require shift.manage permission
        if ($shift->user_id !== $request->user()?->id) {
            $this->authorize(PermissionsEnum::SHIFTS_MANAGE);
        } else {
            $this->authorize(PermissionsEnum::SHIFTS_CLOSE);
        }

        $validated = $request->validated();

        try {
            $this->shiftService->closeShift(
                shift: $shift,
                closingBalance: $validated['closing_balance'],
                closingNotes: $validated['closing_notes'] ?? null,
                discrepancyReason: $validated['discrepancy_reason'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['shift' => $e->getMessage()]);
        }

        return redirect()->route('shifts');
    }

    public function forceCloseShift(ForceCloseShiftRequest $request, CashRegisterShift $shift): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $this->shiftService->forceCloseShift(
                shift: $shift,
                manager: $request->user() ?? abort(401),
                closingBalance: $validated['closing_balance'],
                closingNotes: $validated['closing_notes'] ?? null,
                discrepancyReason: $validated['discrepancy_reason'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['shift' => $e->getMessage()]);
        }

        return redirect()->route('shifts');
    }

    public function show(CashRegisterShift $shift): InertiaResponse
    {
        $this->authorize(PermissionsEnum::SHIFTS_VIEW);

        abort_unless($this->shiftAccess->canViewShift(auth()->user() ?? abort(401), $shift), 403);
        $shift->load([
            'register.store' => fn ($store) => $store->withTrashed(),
            'cashier' => fn ($cashier) => $cashier->withTrashed()->select('id', 'first_name', 'last_name'),
            'movements.user' => fn ($user) => $user->withTrashed()->select('id', 'first_name', 'last_name'),
        ]);

        return Inertia::render('CashRegisterShifts/Show/Index', [
            'shift' => (new CashRegisterShiftResource($shift))->resolve(),
            'reconciliation' => $this->shiftService->reconciliation($shift),
        ]);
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
}
