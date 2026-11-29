<?php

namespace App\Http\Resources;

use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Item
 */
class ItemResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'brand' => $this->brand,
            'name' => $this->name,
            'category' => $this->category,
            'color' => $this->color,
            'size' => $this->size,
            'status' => $this->status->value,
            'bought_price_cents' => $this->bought_price_cents,
            'asking_price_cents' => $this->asking_price_cents,
            'sold_price_cents' => $this->sold_price_cents,
            'profit_cents' => $this->profitCents(),
            'sold_at' => $this->sold_at?->toIso8601String(),
            'notes' => $this->notes,
            'photos' => ItemPhotoResource::collection($this->whenLoaded('photos')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
