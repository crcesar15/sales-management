<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\TrimStrings as Middleware;
use Illuminate\Support\Str;

final class TrimStrings extends Middleware
{
    /**
     * The names of the attributes that should not be trimmed.
     *
     * @var array<int, string>
     */
    protected $except = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    private bool $preserveVariantCodes = false;

    private bool $preserveIndexedVariantCodes = false;

    protected function clean($request)
    {
        // Global middleware runs before route resolution; match the existing write paths.
        $productCreate = $request->isMethod('POST') && $request->is('products');
        $variantCreate = $request->isMethod('POST')
            && preg_match('#^products/[^/]+/variants$#D', $request->decodedPath()) === 1;
        $variantUpdate = $request->isMethod('PUT')
            && preg_match('#^inventory/variants/[^/]+$#D', $request->decodedPath()) === 1;

        $this->cleanParameterBag($request->query);

        $this->preserveVariantCodes = $productCreate || $variantCreate || $variantUpdate;
        $this->preserveIndexedVariantCodes = $productCreate;

        try {
            if ($request->isJson()) {
                $this->cleanParameterBag($request->json());
            } elseif ($request->request !== $request->query) {
                $this->cleanParameterBag($request->request);
            }
        } finally {
            $this->preserveVariantCodes = false;
            $this->preserveIndexedVariantCodes = false;
        }
    }

    protected function transform($key, $value)
    {
        $trimmed = parent::transform($key, $value);

        if (is_string($value) && $trimmed !== '' && (
            ($this->preserveVariantCodes && in_array($key, ['identifier', 'barcode'], true))
            || ($this->preserveIndexedVariantCodes && preg_match('/^variants\.[^.]+\.(identifier|barcode)$/D', $key) === 1)
        )) {
            $edge = '[\s' . Str::INVISIBLE_CHARACTERS . '\x{0000}]';
            $failed = false;
            // Match the same edge runs and linear trailing guard as Str::trim.
            $cleaned = preg_replace_callback(
                '~^' . $edge . '+|' . $edge . '(?<!' . $edge . $edge . ')' . $edge . '*+$~u',
                static function (array $matches) use (&$failed): string {
                    $whitespace = preg_replace('/[^\p{White_Space}]+/u', '', $matches[0]);
                    if ($whitespace === null) {
                        $failed = true;
                    }

                    return $whitespace ?? '';
                },
                $value,
            );

            return $failed ? $trimmed : ($cleaned ?? $trimmed);
        }

        return $trimmed;
    }
}
