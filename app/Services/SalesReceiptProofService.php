<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SalesReceipt;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class SalesReceiptProofService
{
    public function download(SalesReceipt $receipt): StreamedResponse
    {
        $proof = $receipt->proof() ?? abort(404);
        $disk = Storage::disk(SalesReceipt::PROOF_DISK);
        $path = $proof->getPathRelativeToRoot();
        abort_unless($disk->fileExists($path), 404);

        return $disk->download($path, $proof->name, [
            'Content-Type' => $proof->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function fingerprint(UploadedFile $proof, string $field): string
    {
        $fingerprint = @hash_file('sha256', $proof->getPathname());
        if ($fingerprint === false) {
            throw ValidationException::withMessages([$field => __('The proof could not be read.')]);
        }

        return $fingerprint;
    }

    /** Returns the exact path written for this new receipt, for cleanup even after database rollback. */
    public function retain(SalesReceipt $receipt, UploadedFile $proof, string $fingerprint, string $field): string
    {
        $fileName = null;
        $failure = null;
        try {
            $fileName = Str::uuid() . '.' . $proof->extension();
            $originalName = preg_replace('/[\x00-\x1F\x7F\/\\\\]/', '_', $proof->getClientOriginalName());
            $downloadName = Str::limit($originalName ?: $fileName, 255, end: '');
            $disk = Storage::disk(SalesReceipt::PROOF_DISK);
            $media = $receipt->addMedia($proof)->preservingOriginal()
                ->usingName($downloadName)->usingFileName($fileName)
                ->toMediaCollection(SalesReceipt::PROOF_COLLECTION, SalesReceipt::PROOF_DISK);
            $path = $media->getPathRelativeToRoot();
            if ($disk->checksum($path, ['checksum_algo' => 'sha256']) === $fingerprint) {
                return $path;
            }
        } catch (Throwable $exception) {
            // Attachment can throw after writing the bytes, including from synchronous media listeners.
            $failure = $exception;
        }

        // The new media row is still visible before rollback, even if the adder did not return it.
        try {
            $attempt = $fileName === null ? null : $receipt->media()->where('collection_name', SalesReceipt::PROOF_COLLECTION)
                ->where('disk', SalesReceipt::PROOF_DISK)->where('file_name', $fileName)->first();
            if ($attempt !== null) {
                $this->discardRetainedPath($attempt->getPathRelativeToRoot());
            }
        } catch (Throwable $exception) {
            report($exception);
        }
        if ($failure !== null) {
            report($failure);
        }

        throw ValidationException::withMessages([$field => __('The proof could not be retained.')]);
    }

    public function discardRetainedPath(string $path): void
    {
        try {
            if (! Storage::disk(SalesReceipt::PROOF_DISK)->delete($path)) {
                throw new RuntimeException('Unable to remove failed sales receipt proof.');
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
