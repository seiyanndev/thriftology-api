<?php

namespace Database\Factories;

use App\Models\Item;
use App\Models\ItemPhoto;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ItemPhoto>
 */
class ItemPhotoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'item_id' => Item::factory(),
            'storage_path' => 'users/'.Str::uuid().'/items/'.Str::uuid().'/'.Str::uuid().'.jpg',
            'position' => 0,
            'content_type' => 'image/jpeg',
            'size_bytes' => 150_000,
            'width' => 900,
            'height' => 1200,
        ];
    }
}
