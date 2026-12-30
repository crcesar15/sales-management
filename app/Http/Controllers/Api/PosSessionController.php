<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\PermissionsEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Pos\ClosePosShiftRequest;
use App\Http\Requests\Api\Pos\DiscardAllPosDraftsRequest;
use App\Http\Requests\Api\Pos\ListPosRegistersRequest;
use App\Http\Requests\Api\Pos\OpenPosShiftRequest;
use App\Http\Requests\Api\Pos\ReviewPosShiftClosingRequest;
use App\Http\Requests\Api\Pos\StorePosMovementRequest;
use App\Http\Resources\CashRegister\CashRegisterResource;
use App\Http\Resources\CashRegisterShift\CashRegisterShiftResource;
use App\Http\Resources\Store\StoreResource;
use App\Models\CashRegisterShift;
use App\Models\User;
use App\Services\PosSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

final class PosSessionController extends Controller
{
    public function __construct(private readonly PosSessionService $posSessionService) {}

    public function session(Request $request): JsonResponse
    {
        $this->authorize(PermissionsEnum::POS_ACCESS->value, $request->user());

        /** @var User $user */
        $user = $request->user();

        return response()->json($this->sessionPayload($this->posSessionService->currentShift($user)));
    }

    public function registers(ListPosRegistersRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => CashRegisterResource::collection($this->posSessionService->availableRegisters($user))->resolve(),
        ]);
    }

    public function openShift(OpenPosShiftRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        try {
            $shift = $this->posSessionService->openShift(
                $user,
                $validated['register_id'],
                $validated['opening_balance'],
                $validated['opening_notes'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->sessionPayload($shift), 201);
    }

    public function closingSummary(ReviewPosShiftClosingRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        try {
            $summary = $this->posSessionService->closingSummary(
                $user,
                $validated['closing_balance'],
                $validated['exceptional'],
                $validated['shift_id'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $summary]);
    }

    public function closeShift(ClosePosShiftRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        try {
            $shift = $this->posSessionService->closeShift(
                $user,
                $validated['closing_balance'],
                $validated['closing_notes'] ?? null,
                $validated['discrepancy_reason'] ?? null,
                $validated['review_token'] ?? null,
                $validated['exceptional'] ?? false,
                $request->qrClosureReview(),
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $summary = $this->posSessionService->reconciliation($shift);

        return response()->json([
            'shift' => (new CashRegisterShiftResource($shift))->resolve(),
            'summary' => [
                ...$summary,
                'counted_cash' => (float) $shift->closing_balance,
                'difference' => (float) $shift->difference,
                ...$shift->committedQrReview(),
                'exact' => [
                    ...$summary['exact'],
                    'closing_balance' => $shift->closing_balance,
                    'difference' => $shift->difference,
                ],
            ],
        ]);
    }

    public function discardDrafts(DiscardAllPosDraftsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $discardedCount = $this->posSessionService->discardCurrentShiftDrafts($user, $request->saleIds());
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['discarded_count' => $discardedCount]);
    }

    public function addMovement(StorePosMovementRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        try {
            $shift = $this->posSessionService->addMovement(
                $user,
                $validated['type'],
                $validated['amount'],
                $validated['reason'],
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->sessionPayload($shift), 201);
    }

    /** @return array<string, mixed> */
    private function sessionPayload(?CashRegisterShift $shift): array
    {
        return [
            'store' => $shift?->register?->store ? (new StoreResource($shift->register->store))->resolve() : null,
            'register' => $shift?->register ? (new CashRegisterResource($shift->register))->resolve() : null,
            'shift' => $shift ? (new CashRegisterShiftResource($shift))->resolve() : null,
        ];
    }
}
