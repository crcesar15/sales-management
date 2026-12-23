<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PermissionsEnum;
use App\Http\Requests\Settings\UpdateFinanceSettingsRequest;
use App\Http\Requests\Settings\UpdateGeneralSettingsRequest;
use App\Http\Requests\Settings\UpdateTaxSettingsRequest;
use App\Models\User;
use App\Services\BusinessClock;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

final class SettingController extends Controller
{
    public function __construct(
        private readonly SettingsService $service,
        private readonly BusinessClock $clock,
    ) {}

    public function index(): Response
    {
        $this->authorize(PermissionsEnum::SETTINGS_MANAGE);

        return Inertia::render('Settings/Index', [
            'timezoneVersion' => $this->clock->version(),
            'settings' => $this->service->all(),
            'groups' => ['general', 'tax', 'finance'],
        ]);
    }

    public function updateGeneral(UpdateGeneralSettingsRequest $request): RedirectResponse
    {
        $this->authorize(PermissionsEnum::SETTINGS_MANAGE);

        return $this->updateGroup('general', $request->validated(), $request->user());
    }

    public function updateTax(UpdateTaxSettingsRequest $request): RedirectResponse
    {
        $this->authorize(PermissionsEnum::SETTINGS_MANAGE);

        return $this->updateGroup('tax', $request->validated());
    }

    public function updateFinance(UpdateFinanceSettingsRequest $request): RedirectResponse
    {
        $this->authorize(PermissionsEnum::SETTINGS_MANAGE);

        return $this->updateGroup('finance', $request->validated());
    }

    /** @param array<string, mixed> $data */
    private function updateGroup(string $group, array $data, ?User $actor = null): RedirectResponse
    {
        try {
            $this->service->updateGroup($group, $data, $actor);
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withErrors(['settings' => $exception->getMessage()]);
        }

        return redirect()->route('settings');
    }
}
