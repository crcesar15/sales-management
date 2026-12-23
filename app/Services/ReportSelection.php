<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CashRegisterShift;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use JsonException;

/**
 * @phpstan-import-type SegmentBounds from ReportSegments
 *
 * @phpstan-type SelectionPayload array{
 *     actor: int, basis: 'fulfilled'|'closed', all: bool, store: int|null, stores: list<int>,
 *     from: string, to: string, cutoff: string, end: string, segments: list<SegmentBounds>, comparison: list<SegmentBounds>
 * }
 */
final readonly class ReportSelection
{
    private const PURPOSE = 'dashboard-period:';

    /** @param SelectionPayload $payload */
    private function __construct(private array $payload) {}

    /** @param SelectionPayload $payload */
    public static function seal(array $payload): string
    {
        return Crypt::encryptString(self::PURPOSE . json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /** @param 'fulfilled'|'closed' $basis */
    public static function open(string $token, User $actor, string $basis): self
    {
        try {
            $plain = Crypt::decryptString($token);
            if (str_starts_with($plain, self::PURPOSE) === false) {
                throw new DecryptException;
            }
            /** @var SelectionPayload $payload Only Dashboard selections are issued with this purpose. */
            $payload = json_decode(mb_substr($plain, mb_strlen(self::PURPOSE)), true, flags: JSON_THROW_ON_ERROR);
            if ($payload['basis'] !== $basis) {
                throw new DecryptException;
            }
        } catch (DecryptException|JsonException) {
            throw ValidationException::withMessages(['report_period' => __('Invalid reporting period selection.')]);
        }
        abort_unless($payload['actor'] === $actor->id, 403);

        return new self($payload);
    }

    public function storeId(): ?int
    {
        return $this->payload['store'];
    }

    /** @return list<int> */
    public function storeIds(): array
    {
        return $this->payload['stores'];
    }

    public function includesPeers(): bool
    {
        return $this->payload['all'];
    }

    /** @param Builder<CashRegisterShift> $query */
    public function restrictShifts(Builder $query, User $actor): void
    {
        $query->whereHas('register', fn ($register) => $register->whereIn('store_id', $this->storeIds()));
        if ($this->includesPeers() === false) {
            $query->where('cash_register_shifts.user_id', $actor->id);
        }
    }

    /** @return list<SegmentBounds> */
    public function segments(): array
    {
        return $this->payload['segments'];
    }

    /** @return array{store_id: int|null, date_basis: 'fulfilled'|'closed', report_to: string, from: string, to: string} */
    public function filters(): array
    {
        return [
            'store_id' => $this->storeId(), 'date_basis' => $this->payload['basis'], 'report_to' => $this->payload['end'],
            'from' => $this->payload['from'], 'to' => $this->payload['to'],
        ];
    }
}
