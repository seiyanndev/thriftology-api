<?php

namespace Database\Factories;

use App\ItemStatus;
use App\Models\Item;
use App\Models\Profile;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Item>
 */
class ItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $bought = fake()->numberBetween(100, 2000) * 100;

        return [
            'user_id' => Profile::factory(),
            'brand' => fake()->randomElement(['Patagonia', 'The North Face', 'Adidas', 'Nike', 'Levi\'s']),
            'name' => ucwords(fake()->words(3, true)),
            'category' => fake()->randomElement(['Outerwear', 'Sweatshirts', 'Fleece', 'Shirts']),
            'color' => fake()->safeColorName(),
            'size' => fake()->randomElement(['S', 'M', 'L', 'XL']),
            'bought_price_cents' => $bought,
            'asking_price_cents' => $bought * 3,
            'status' => ItemStatus::Listed,
        ];
    }

    public function draft(): static
    {
        return $this->state(['status' => ItemStatus::Draft]);
    }

    public function sold(int $soldPriceCents, DateTimeInterface $soldAt): static
    {
        return $this->state([
            'status' => ItemStatus::Sold,
            'sold_price_cents' => $soldPriceCents,
            'sold_at' => $soldAt,
        ]);
    }
}
