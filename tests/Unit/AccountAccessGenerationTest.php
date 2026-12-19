<?php

declare(strict_types=1);

use App\Services\AccountAccessService;

it('decides browser generation continuity using the server-provided values', function (?string $current, ?string $bound, bool $accepted): void {
    expect(class_exists(AccountAccessService::class))->toBeTrue('Missing account access service prerequisite.');
    expect(is_callable([AccountAccessService::class, 'acceptsBrowserGeneration']))
        ->toBeTrue('Missing public generation decision prerequisite.');

    expect(AccountAccessService::acceptsBrowserGeneration($current, $bound))->toBe($accepted);
})->with([
    'legacy without recorded replacement' => [null, null, true],
    'matching current generation' => ['synthetic-generation-current', 'synthetic-generation-current', true],
    'replacement with no bound generation' => ['synthetic-generation-current', null, false],
    'replacement with older bound generation' => ['synthetic-generation-current', 'synthetic-generation-previous', false],
]);
