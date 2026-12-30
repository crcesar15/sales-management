<?php

declare(strict_types=1);

namespace App\Http\Requests\CashRegisterShifts;

use App\Support\QrClosureReview;
use Illuminate\Foundation\Http\FormRequest;

/** @phpstan-require-extends FormRequest */
trait ValidatesQrClosureReview
{
    public function qrClosureReview(): ?QrClosureReview
    {
        /** @var array{attested: bool, confirmed_total?: string, pending?: list<array{receipt_id: int|numeric-string, reason: string}>}|null $review */
        $review = $this->validated('qr_review');

        return $review === null ? null : new QrClosureReview(
            $review['attested'],
            array_map(static fn (array $incident): array => [
                'receipt_id' => (int) $incident['receipt_id'],
                'reason' => mb_trim($incident['reason']),
            ], $review['pending'] ?? []),
            $review['confirmed_total'] ?? null,
        );
    }

    /** @return array<string, list<string>> */
    private function qrClosureReviewRules(): array
    {
        return [
            'qr_review' => ['sometimes', 'required', 'array:attested,pending,confirmed_total'],
            'qr_review.attested' => ['required_with:qr_review', 'boolean:strict'],
            'qr_review.confirmed_total' => ['sometimes', 'bail', 'required', 'string', 'max:32', 'regex:/\A(?:[0-9]+(?:\.[0-9]{1,6})?|\.[0-9]{1,6})\z/'],
            'qr_review.pending' => ['sometimes', 'array', 'list'],
            'qr_review.pending.*' => ['array:receipt_id,reason'],
            'qr_review.pending.*.receipt_id' => ['required', 'integer', 'min:1'],
            'qr_review.pending.*.reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
