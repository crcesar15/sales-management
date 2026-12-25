<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

final class ValidSalesReceiptProof implements ValidationRule
{
    public const int MAX_KIB = 5120;

    private const int MAX_DECODE_BYTES = 256 * 1024 * 1024;

    private const string PDF_WHITESPACE = "\0\t\n\f\r ";

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            $fail('The proof could not be read.')->translate();

            return;
        }

        $bytes = @file_get_contents($value->getPathname(), length: self::MAX_KIB * 1024 + 1);
        $valid = $bytes !== false && mb_strlen($bytes, '8bit') <= self::MAX_KIB * 1024 && match ($value->getMimeType()) {
            'image/jpeg' => $this->validImage($bytes, IMAGETYPE_JPEG),
            'image/png' => $this->validImage($bytes, IMAGETYPE_PNG),
            'application/pdf' => $this->validPdf($bytes),
            default => false,
        };
        if (! $valid) {
            $fail('The proof could not be read.')->translate();
        }
    }

    private function validImage(string $bytes, int $type): bool
    {
        if (! function_exists('imagecreatefromstring')) {
            return false;
        }

        $warning = false;
        set_error_handler(static function () use (&$warning): bool {
            $warning = true;

            return true;
        }, E_WARNING | E_NOTICE);
        try {
            $size = getimagesizefromstring($bytes);
            if ($size === false || $size[2] !== $type || $size[0] < 1 || $size[1] < 1) {
                return false;
            }

            // A small compressed file can expand far beyond the upload limit. Budget for
            // decoded pixels plus working/row buffers before calling the native decoder.
            $limit = ini_parse_quantity((string) ini_get('memory_limit'));
            $budget = $limit > 0 ? min(self::MAX_DECODE_BYTES, $limit - memory_get_usage(true)) : self::MAX_DECODE_BYTES;
            $estimate = $size[0] * $size[1] * 12 + max($size[0], $size[1]) * 64;
            if ($estimate > $budget) {
                return false;
            }
            $hasEnd = $type === IMAGETYPE_JPEG ? $this->hasJpegEnd($bytes)
                : str_ends_with($bytes, "\x00\x00\x00\x00IEND\xae\x42\x60\x82");
            if (! $hasEnd) {
                return false;
            }

            return imagecreatefromstring($bytes) !== false && ! $warning;
        } finally {
            restore_error_handler();
        }
    }

    private function hasJpegEnd(string $bytes): bool
    {
        // Skip marker payloads (including embedded thumbnails) and byte-stuffed scan data.
        $offset = 2;
        $length = mb_strlen($bytes, '8bit');
        $inScan = false;
        $sawScan = false;
        while ($offset < $length) {
            if ($inScan) {
                $offset = mb_strpos($bytes, "\xff", $offset, '8bit');
                if ($offset === false) {
                    return false;
                }
            } elseif ($bytes[$offset] !== "\xff") {
                return false;
            }
            $offset += strspn($bytes, "\xff", $offset);
            if ($offset >= $length) {
                return false;
            }
            $marker = ord($bytes[$offset++]);
            if ($inScan && ($marker === 0 || ($marker >= 0xD0 && $marker <= 0xD7))) {
                continue;
            }
            if ($marker === 0xD9) {
                return $sawScan;
            }
            if ($marker === 0x01) {
                continue;
            }
            if ($offset + 2 > $length) {
                return false;
            }
            $segmentLength = ord($bytes[$offset]) * 256 + ord($bytes[$offset + 1]);
            if ($segmentLength < 2 || $segmentLength > $length - $offset) {
                return false;
            }
            $offset += $segmentLength;
            $inScan = $marker === 0xDA;
            $sawScan = $sawScan || $inScan;
        }

        return false;
    }

    private function validPdf(string $bytes): bool
    {
        // This checks the PDF envelope and cross-reference target, not document semantics.
        if (preg_match('/\A%PDF-[0-9]\.[0-9](?=\r|\n)/', $bytes) !== 1) {
            return false;
        }
        $document = mb_rtrim($bytes, self::PDF_WHITESPACE, '8bit');
        $start = mb_strrpos($document, 'startxref', 0, '8bit');
        if ($start === false || preg_match('/\Astartxref[\x00\t\n\f\r ]+([0-9]+)[\x00\t\n\f\r ]+%%EOF\z/', mb_substr($document, $start, encoding: '8bit'), $end) !== 1) {
            return false;
        }
        $xref = (int) $end[1];
        if ($xref <= 8 || $xref >= $start) {
            return false;
        }

        $section = mb_rtrim(mb_substr($document, $xref, $start - $xref, '8bit'), self::PDF_WHITESPACE, '8bit');
        if (str_starts_with($section, 'xref')) {
            $body = mb_substr($document, 0, $xref, '8bit');

            return preg_match('/[0-9]+\s+[0-9]+\s+obj\b/', $body) === 1 && str_contains($body, 'endobj')
                && preg_match('/\Axref\s+[0-9]+[\t ]+[1-9][0-9]*\s+[0-9]{10}[\t ]+[0-9]{5}[\t ]+[nf](?=\s)/', $section) === 1
                && preg_match('/\btrailer\s*<</', $section) === 1 && str_ends_with($section, '>>');
        }

        if (preg_match('/\A[0-9]+\s+[0-9]+\s+obj\s*<</', $section) !== 1
            || preg_match('/>>[\x00\t\n\f\r ]*stream\r?\n/', $section, $stream, PREG_OFFSET_CAPTURE) !== 1) {
            return false;
        }

        $dictionary = mb_substr($section, 0, $stream[0][1] + 2, '8bit');

        return preg_match('~/Type\s*/XRef(?=[\x00\t\n\f\r /<>\[\]()])~', $dictionary) === 1
            && preg_match('/\bendstream\s+endobj\z/', $section) === 1;
    }
}
