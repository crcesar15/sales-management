<?php

declare(strict_types=1);

namespace App\Support;

/**
 * @phpstan-type QrIncident array{receipt_id: int, reason: string}
 * @phpstan-type QrAggregate array{expected_total: string, confirmed_total: string, difference: string}
 * @phpstan-type QrAttestation array{attested: true, pending: list<QrIncident>, aggregate?: QrAggregate}
 */
final readonly class QrClosureReview
{
    /** @param list<QrIncident> $pending */
    public function __construct(public bool $attested, public array $pending, public ?string $confirmedTotal = null) {}
}
