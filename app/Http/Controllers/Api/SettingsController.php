<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\PermissionsEnum;
use App\Http\Controllers\Controller;
use App\Http\Resources\ApiCollection;
use App\Models\Setting;
use App\Support\SortDirectionNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class SettingsController extends Controller
{
    public function index(Request $request): ApiCollection
    {
        $this->authorize(PermissionsEnum::SETTINGS_MANAGE->value, auth()->user());

        $query = Setting::query();

        $response = $query->orderBy(
            $request->string('order_by', 'name')->value(),
            SortDirectionNormalizer::normalize($request->string('order_direction', 'desc')->value())
        )->paginate($request->integer('per_page', 10));

        return new ApiCollection($response);
    }

    public function update(Request $request): JsonResponse
    {
        $this->authorize(PermissionsEnum::SETTINGS_MANAGE->value, auth()->user());

        /** @var array<array<string>> $settings */
        $settings = $request->array('settings');

        foreach ($settings as $setting) {
            $model = Setting::query()->updateOrCreate(['key' => $setting['key']], ['value' => $setting['value']]);

            Cache::forget("settings.{$setting['key']}");
            Cache::forget("settings.group.{$model->group}");
        }

        return response()->json(['message' => 'Settings updated successfully'], 200);
    }
}
