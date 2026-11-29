<?php

namespace App\Models;

use App\ItemStatus;
use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A thrifted find in a user's inventory. Prices are whole centavos.
 */
#[Fillable([
    'brand',
    'name',
    'category',
    'color',
    'size',
    'bought_price_cents',
    'asking_price_cents',
    'sold_price_cents',
    'status',
    'notes',
])]
class Item extends Model
{
    /** @use HasFactory<ItemFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /** ₱1,000,000, far above any thrift resale, to catch typos. */
    public const MAX_PRICE_CENTS = 100_000_000;

    /** Sort orders the list endpoint accepts. */
    public const SORTS = ['newest', 'profit', 'price-high', 'price-low'];

    /** Text columns the search matches against. */
    private const SEARCHABLE_COLUMNS = ['brand', 'name', 'category', 'color', 'size'];

    /** The price an item made, or is expected to make. */
    private const EFFECTIVE_PRICE_SQL = 'coalesce(sold_price_cents, asking_price_cents)';

    protected $attributes = [
        'status' => 'draft',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ItemStatus::class,
            'bought_price_cents' => 'integer',
            'asking_price_cents' => 'integer',
            'sold_price_cents' => 'integer',
            'sold_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(fn (Item $item) => $item->syncSaleFields());
    }

    /**
     * @return BelongsTo<Profile, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'user_id');
    }

    /**
     * @return HasMany<ItemPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(ItemPhoto::class)->orderBy('position');
    }

    /**
     * Profit from the sale, or expected profit at the asking price if unsold.
     */
    public function profitCents(): int
    {
        return ($this->sold_price_cents ?? $this->asking_price_cents) - $this->bought_price_cents;
    }

    /**
     * Case-insensitive match on brand, name, category, color or size. Wildcards in the term are literal.
     *
     * @param  Builder<Item>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($term)).'%';

        $query->where(function (Builder $query) use ($pattern): void {
            foreach (self::SEARCHABLE_COLUMNS as $column) {
                $query->orWhereRaw("lower({$column}) like ? escape '\\'", [$pattern]);
            }
        });
    }

    /**
     * @param  Builder<Item>  $query
     * @param  value-of<self::SORTS>  $sort
     */
    #[Scope]
    protected function sortedBy(Builder $query, string $sort): void
    {
        match ($sort) {
            'profit' => $query->orderByRaw(self::EFFECTIVE_PRICE_SQL.' - bought_price_cents desc'),
            'price-high' => $query->orderByDesc('asking_price_cents'),
            'price-low' => $query->orderBy('asking_price_cents'),
            default => null,
        };

        // Newest first, also as the tie-breaker so pages stay stable.
        $query->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * Keep the sale date and price consistent with the status.
     */
    private function syncSaleFields(): void
    {
        if ($this->status === ItemStatus::Sold) {
            $this->sold_at ??= now();
            $this->sold_price_cents ??= $this->asking_price_cents;

            return;
        }

        $this->sold_at = null;
        $this->sold_price_cents = null;
    }
}
