<?php

declare(strict_types=1);

use App\Support\SortDirectionNormalizer;

it('normalizes valid query sort directions without changing their meaning', function (string $input, string $expected): void {
    expect(SortDirectionNormalizer::normalize($input))->toBe($expected);
})->with([
    ['asc', 'asc'],
    ['ASC', 'asc'],
    ['Asc', 'asc'],
    ['desc', 'desc'],
    ['DESC', 'desc'],
    ['DeSc', 'desc'],
]);

it('rejects invalid query sort directions like Laravel', function (string $input): void {
    expect(fn () => SortDirectionNormalizer::normalize($input))
        ->toThrow(InvalidArgumentException::class, 'Order direction must be a SortDirection, "asc" or "desc".');
})->with(['', 'ascending', ' desc', 'desc ', 'invalid', 'déSC']);
