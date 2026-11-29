<?php

namespace App\Http\Resources;

use App\Models\ItemPhoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ItemPhoto
 */
class ItemPhotoResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{id: string, position: int, url: ?string, width: ?int, height: ?int}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'position' => $this->position,
            // Expires after an hour; null if storage couldn't be reached.
            'url' => $this->signedUrl,
            'width' => $this->width,
            'height' => $this->height,
        ];
    }
}
