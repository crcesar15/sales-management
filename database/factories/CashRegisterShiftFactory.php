<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CashRegisterShiftStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashRegisterShift>
 */
final class CashRegisterShiftFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cash_register_id' => CashRegister::factory(),
            'user_id' => User::factory(),
            'status' => CashRegisterShiftStatus::OPEN->value,
            'opening_balance' => fake()->randomFloat(2, 0, 500),
            'closing_balance' => null,
            'expected_closing' => null,
            'difference' => null,
            'opened_at' => now(),
            'business_timezone' => fn (array $attributes): ?string => isset($attributes['opened_at'])
                ? (string) Setting::get('timezone', config('app.timezone'))
                : null,
            'business_date' => fn (array $attributes): ?string => isset($attributes['opened_at'], $attributes['business_timezone'])
                ? CarbonImmutable::parse($attributes['opened_at'], config('app.timezone'))
                    ->setTimezone($attributes['business_timezone'])->toDateString()
                : null,
            'closed_at' => null,
            'opening_notes' => null,
            'closing_notes' => null,
            'discrepancy_reason' => null,
        ];
    }
}
