<?php

namespace Tests\Feature;

use App\ItemStatus;
use App\Models\Item;
use App\Models\ItemPhoto;
use App\Models\Profile;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesSupabaseStorage;
use Tests\TestCase;

class ItemControllerTest extends TestCase
{
    use FakesSupabaseStorage, LazilyRefreshDatabase;

    private const VALID_ITEM = [
        'brand' => 'Patagonia',
        'name' => 'Synchilla Snap-T Fleece',
        'category' => 'Fleece',
        'color' => 'Blue / red',
        'size' => 'M',
        'bought_price_cents' => 72000,
        'asking_price_cents' => 320000,
    ];

    // --- index ---

    public function test_lists_only_the_signed_in_users_items_newest_first(): void
    {
        $profile = Profile::factory()->create();
        $older = Item::factory()->for($profile, 'owner')->create();
        $this->travel(1)->minutes();
        $newer = Item::factory()->for($profile, 'owner')->create();
        Item::factory()->create();

        $this->actingAs($profile, 'supabase')
            ->getJson('/api/v1/items')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.1.id', $older->id)
            ->assertJsonPath('meta.total', 2);
    }

    public function test_filters_by_status_and_category(): void
    {
        $profile = Profile::factory()->create();
        $match = Item::factory()->for($profile, 'owner')->create(['category' => 'Fleece']);
        Item::factory()->for($profile, 'owner')->draft()->create(['category' => 'Fleece']);
        Item::factory()->for($profile, 'owner')->create(['category' => 'Outerwear']);

        $this->actingAs($profile, 'supabase')
            ->getJson('/api/v1/items?status=listed&category=Fleece')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $match->id);
    }

    public function test_searches_brand_name_and_color_ignoring_case(): void
    {
        $profile = Profile::factory()->create();
        $byBrand = Item::factory()->for($profile, 'owner')->create(['brand' => 'Patagonia', 'name' => 'Fleece', 'color' => 'Red']);
        $byColor = Item::factory()->for($profile, 'owner')->create(['brand' => 'Nike', 'name' => 'Track Jacket', 'color' => 'Pata blue']);
        Item::factory()->for($profile, 'owner')->create(['brand' => 'Adidas', 'name' => 'Crewneck', 'color' => 'Grey']);

        $ids = $this->actingAs($profile, 'supabase')
            ->getJson('/api/v1/items?q=PATA')
            ->assertOk()
            ->json('data.*.id');

        $this->assertEqualsCanonicalizing([$byBrand->id, $byColor->id], $ids);
    }

    public function test_treats_wildcards_in_the_search_as_literal_text(): void
    {
        $profile = Profile::factory()->create();
        $literal = Item::factory()->for($profile, 'owner')->create(['name' => '100% Wool Coat']);
        Item::factory()->for($profile, 'owner')->create(['name' => '100 Wool Coat']);

        $this->actingAs($profile, 'supabase')
            ->getJson('/api/v1/items?q='.urlencode('100%'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $literal->id);
    }

    public function test_sorts_by_highest_profit_using_the_sold_price_for_sold_items(): void
    {
        $profile = Profile::factory()->create();
        $soldHigh = Item::factory()->for($profile, 'owner')
            ->sold(soldPriceCents: 500000, soldAt: now())
            ->create(['bought_price_cents' => 100000, 'asking_price_cents' => 200000]);
        $listedMiddle = Item::factory()->for($profile, 'owner')
            ->create(['bought_price_cents' => 100000, 'asking_price_cents' => 300000]);
        $listedLow = Item::factory()->for($profile, 'owner')
            ->create(['bought_price_cents' => 100000, 'asking_price_cents' => 150000]);

        $this->actingAs($profile, 'supabase')
            ->getJson('/api/v1/items?sort=profit')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$soldHigh->id, $listedMiddle->id, $listedLow->id])
            ->assertJsonPath('data.0.profit_cents', 400000);
    }

    public function test_paginates_with_the_requested_page_size(): void
    {
        $profile = Profile::factory()->create();
        Item::factory()->for($profile, 'owner')->count(3)->create();

        $this->actingAs($profile, 'supabase')
            ->getJson('/api/v1/items?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.current_page', 2);
    }

    public function test_rejects_an_unknown_sort_with_422(): void
    {
        $this->actingAs(Profile::factory()->create(), 'supabase')
            ->getJson('/api/v1/items?sort=cheapest')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort' => 'The selected sort is invalid.']);
    }

    public function test_index_returns_401_without_a_token(): void
    {
        $this->getJson('/api/v1/items')->assertUnauthorized();
    }

    // --- store ---

    public function test_creates_a_draft_item_for_the_user_and_returns_201(): void
    {
        $profile = Profile::factory()->create();

        $response = $this->actingAs($profile, 'supabase')
            ->postJson('/api/v1/items', self::VALID_ITEM)
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.brand', 'Patagonia')
            ->assertJsonPath('data.profit_cents', 248000)
            ->assertJsonPath('data.sold_at', null);

        $this->assertDatabaseHas('items', [
            'id' => $response->json('data.id'),
            'user_id' => $profile->id,
            'status' => 'draft',
            'asking_price_cents' => 320000,
        ]);
    }

    public function test_creating_a_sold_item_records_the_sale_at_the_asking_price(): void
    {
        $this->freezeTime();

        $this->actingAs(Profile::factory()->create(), 'supabase')
            ->postJson('/api/v1/items', [...self::VALID_ITEM, 'status' => 'sold'])
            ->assertCreated()
            ->assertJsonPath('data.sold_price_cents', 320000)
            ->assertJsonPath('data.sold_at', now()->toIso8601String());
    }

    public function test_rejects_missing_required_fields_with_422(): void
    {
        $this->actingAs(Profile::factory()->create(), 'supabase')
            ->postJson('/api/v1/items', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'brand' => 'The brand field is required.',
                'name' => 'The name field is required.',
                'category' => 'The category field is required.',
                'bought_price_cents' => 'The bought price cents field is required.',
                'asking_price_cents' => 'The asking price cents field is required.',
            ]);

        $this->assertDatabaseEmpty('items');
    }

    public function test_rejects_a_negative_price_with_422(): void
    {
        $this->actingAs(Profile::factory()->create(), 'supabase')
            ->postJson('/api/v1/items', [...self::VALID_ITEM, 'asking_price_cents' => -1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['asking_price_cents' => 'The asking price cents field must be at least 0.']);
    }

    // --- show ---

    public function test_shows_an_item_the_user_owns(): void
    {
        $item = Item::factory()->create();

        $this->actingAs($item->owner, 'supabase')
            ->getJson("/api/v1/items/{$item->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $item->id)
            ->assertJsonPath('data.name', $item->name);
    }

    public function test_shows_an_items_photos_in_order_with_viewing_links(): void
    {
        $this->useFakeStorage();
        Http::fake($this->signingEndpoint());
        $item = Item::factory()->create();
        $second = ItemPhoto::factory()->for($item)->create(['position' => 1]);
        $first = ItemPhoto::factory()->for($item)->create(['position' => 0]);

        $this->actingAs($item->owner, 'supabase')
            ->getJson("/api/v1/items/{$item->id}")
            ->assertOk()
            ->assertJsonPath('data.photos.*.id', [$first->id, $second->id])
            ->assertJsonPath('data.photos.0.url', $this->viewUrl($first->storage_path));

        // Both links come from one storage request.
        Http::assertSentCount(1);
    }

    public function test_still_lists_items_when_storage_is_down_with_no_photo_links(): void
    {
        $this->useFakeStorage();
        Http::fake([self::STORAGE_URL.'/object/sign/item-photos' => Http::response('Bad gateway', 502)]);
        $photo = ItemPhoto::factory()->create();

        $this->actingAs($photo->item->owner, 'supabase')
            ->getJson('/api/v1/items')
            ->assertOk()
            ->assertJsonPath('data.0.photos.0.id', $photo->id)
            ->assertJsonPath('data.0.photos.0.url', null);
    }

    public function test_returns_404_for_an_id_that_is_not_a_uuid(): void
    {
        $this->actingAs(Profile::factory()->create(), 'supabase')
            ->getJson('/api/v1/items/123')
            ->assertNotFound();
    }

    public function test_returns_404_for_a_deleted_item(): void
    {
        $item = Item::factory()->create();
        $item->delete();

        $this->actingAs($item->owner, 'supabase')
            ->getJson("/api/v1/items/{$item->id}")
            ->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('itemActions')]
    public function test_returns_404_for_another_users_item_without_changing_it(string $method, array $payload): void
    {
        $item = Item::factory()->create(['name' => 'Original name']);

        $this->actingAs(Profile::factory()->create(), 'supabase')
            ->json($method, "/api/v1/items/{$item->id}", $payload)
            ->assertNotFound();

        $this->assertDatabaseHas('items', ['id' => $item->id, 'name' => 'Original name', 'deleted_at' => null]);
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function itemActions(): array
    {
        return [
            'view' => ['GET', []],
            'update' => ['PATCH', ['name' => 'Changed by someone else']],
            'delete' => ['DELETE', []],
        ];
    }

    // --- update ---

    public function test_updates_only_the_fields_sent(): void
    {
        $item = Item::factory()->create(['brand' => 'Nike', 'asking_price_cents' => 245000]);

        $this->actingAs($item->owner, 'supabase')
            ->patchJson("/api/v1/items/{$item->id}", ['asking_price_cents' => 199000])
            ->assertOk()
            ->assertJsonPath('data.asking_price_cents', 199000)
            ->assertJsonPath('data.brand', 'Nike');

        $this->assertDatabaseHas('items', ['id' => $item->id, 'brand' => 'Nike', 'asking_price_cents' => 199000]);
    }

    public function test_marking_an_item_sold_records_the_sale_date_and_price(): void
    {
        $this->freezeTime();
        $item = Item::factory()->create(['asking_price_cents' => 245000]);

        $this->actingAs($item->owner, 'supabase')
            ->patchJson("/api/v1/items/{$item->id}", ['status' => 'sold', 'sold_price_cents' => 230000])
            ->assertOk()
            ->assertJsonPath('data.status', 'sold')
            ->assertJsonPath('data.sold_price_cents', 230000)
            ->assertJsonPath('data.sold_at', now()->toIso8601String());
    }

    public function test_moving_a_sold_item_back_to_listed_clears_the_sale(): void
    {
        $item = Item::factory()->sold(soldPriceCents: 230000, soldAt: now()->subDay())->create();

        $this->actingAs($item->owner, 'supabase')
            ->patchJson("/api/v1/items/{$item->id}", ['status' => 'listed'])
            ->assertOk()
            ->assertJsonPath('data.sold_price_cents', null)
            ->assertJsonPath('data.sold_at', null);

        $this->assertSame(ItemStatus::Listed, $item->fresh()->status);
    }

    public function test_rejects_an_unknown_status_with_422(): void
    {
        $item = Item::factory()->create();

        $this->actingAs($item->owner, 'supabase')
            ->patchJson("/api/v1/items/{$item->id}", ['status' => 'archived'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => 'The selected status is invalid.']);
    }

    public function test_rejects_clearing_a_required_field_with_422(): void
    {
        $item = Item::factory()->create(['brand' => 'Nike']);

        $this->actingAs($item->owner, 'supabase')
            ->patchJson("/api/v1/items/{$item->id}", ['brand' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['brand' => 'The brand field is required.']);

        $this->assertDatabaseHas('items', ['id' => $item->id, 'brand' => 'Nike']);
    }

    // --- destroy ---

    public function test_deletes_an_item_softly_and_returns_204(): void
    {
        $item = Item::factory()->create();

        $this->actingAs($item->owner, 'supabase')
            ->deleteJson("/api/v1/items/{$item->id}")
            ->assertNoContent();

        $this->assertSoftDeleted($item);
    }
}
