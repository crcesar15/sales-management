<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Catalog;
use App\Services\BusinessClock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Catalog>
 */
final class CatalogFactory extends Factory
{
    public function configure(): static
    {
        return $this->afterMaking(function (Catalog $offer): void {
            $attributes = $offer->getAttributes();
            // An explicit legacy freshness flag is not confirmation evidence.
            if (! array_key_exists('is_outdated', $attributes) && ! array_key_exists('price_confirmed_at', $attributes) && ! array_key_exists('price_expires_at', $attributes)) {
                $offer->renewPrice(app(BusinessClock::class)->localNow());
            }
        });
    }

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'price' => fake()->randomFloat(2, 1, 1000),
            'payment_terms' => fake()->randomElement(['immediate', 'credit', 'both']),
            'details' => fake()->text(100),
            'unit_id' => null,
            'minimum_order_quantity' => null,
            'lead_time_days' => null,
        ];
    }
}
