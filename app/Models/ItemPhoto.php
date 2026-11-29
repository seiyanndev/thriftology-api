<?php

namespace App\Models;

use App\Storage\SupabaseStorage;
use Database\Factories\ItemPhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A photo of an item. The file lives in the private Supabase Storage bucket at storage_path.
 */
#[Fillable(['storage_path', 'position', 'content_type', 'size_bytes', 'width', 'height'])]
class ItemPhoto extends Model
{
    /** @use HasFactory<ItemPhotoFactory> */
    use HasFactory, HasUuids;

    /** Matches the scan dialog's limit. */
    public const MAX_PER_ITEM = 4;

    /** Accepted image types and the file extension each is stored with. */
    public const CONTENT_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /** How long a viewing link works. */
    public const VIEW_LINK_SECONDS = 3600;

    /** Set by withSignedUrls(); null when storage couldn't be reached. */
    public ?string $signedUrl = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * Where a new photo of the item is stored. The prefix ties the file to its owner and item.
     */
    public static function pathFor(Item $item, string $photoId, string $extension): string
    {
        return "users/{$item->user_id}/items/{$item->id}/{$photoId}.{$extension}";
    }

    /**
     * Fill in viewing links for many photos with one storage request.
     * If storage is down the photos keep a null link, so item lists still load.
     *
     * @param  Collection<int, ItemPhoto>  $photos
     */
    public static function withSignedUrls(Collection $photos): void
    {
        try {
            $urls = app(SupabaseStorage::class)->signedUrls(
                $photos->pluck('storage_path')->unique()->values()->all(),
                self::VIEW_LINK_SECONDS,
            );
        } catch (HttpException) {
            $urls = [];
        }

        $photos->each(fn (ItemPhoto $photo) => $photo->signedUrl = $urls[$photo->storage_path] ?? null);
    }
}
