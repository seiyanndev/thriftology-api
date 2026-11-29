<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\ItemPhoto;
use App\Models\Profile;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesSupabaseStorage;
use Tests\TestCase;

class ItemPhotoControllerTest extends TestCase
{
    use FakesSupabaseStorage, LazilyRefreshDatabase;

    // --- store ---

    public function test_records_an_uploaded_photo_and_returns_it_with_a_viewing_link(): void
    {
        $this->useFakeStorage();
        $item = Item::factory()->create();
        $path = $this->uploadPathFor($item->user_id, $item->id);
        Http::fake([
            self::STORAGE_URL."/object/authenticated/item-photos/{$path}" => Http::response('', 200, [
                'Content-Type' => 'image/jpeg',
                'Content-Length' => '123456',
            ]),
            ...$this->signingEndpoint(),
        ]);

        $response = $this->actingAs($item->owner, 'supabase')
            ->postJson("/api/v1/items/{$item->id}/photos", ['path' => $path, 'width' => 900, 'height' => 1200])
            ->assertCreated()
            ->assertJsonPath('data.position', 0)
            ->assertJsonPath('data.url', $this->viewUrl($path))
            ->assertJsonPath('data.width', 900);

        $this->assertDatabaseHas('item_photos', [
            'id' => $response->json('data.id'),
            'item_id' => $item->id,
            'storage_path' => $path,
            'content_type' => 'image/jpeg',
            'size_bytes' => 123456,
        ]);
        Http::assertSent(fn (Request $request) => $request->method() === 'HEAD' && $this->sentWithSecretKey($request));
    }

    public function test_places_a_new_photo_after_the_existing_ones(): void
    {
        $this->useFakeStorage();
        $item = Item::factory()->create();
        ItemPhoto::factory()->for($item)->create(['position' => 0]);
        ItemPhoto::factory()->for($item)->create(['position' => 1]);
        $path = $this->uploadPathFor($item->user_id, $item->id, 'png');
        Http::fake([
            self::STORAGE_URL."/object/authenticated/item-photos/{$path}" => Http::response('', 200, [
                'Content-Type' => 'image/png',
                'Content-Length' => '2048',
            ]),
            ...$this->signingEndpoint(),
        ]);

        $this->actingAs($item->owner, 'supabase')
            ->postJson("/api/v1/items/{$item->id}/photos", ['path' => $path])
            ->assertCreated()
            ->assertJsonPath('data.position', 2);
    }

    public function test_returns_422_when_nothing_was_uploaded_at_the_path(): void
    {
        $this->useFakeStorage();
        $item = Item::factory()->create();
        $path = $this->uploadPathFor($item->user_id, $item->id);
        Http::fake([self::STORAGE_URL."/object/authenticated/item-photos/{$path}" => Http::response('', 400)]);

        $this->actingAs($item->owner, 'supabase')
            ->postJson("/api/v1/items/{$item->id}/photos", ['path' => $path])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['path' => 'No uploaded photo was found at this path. Upload the file first.']);

        $this->assertDatabaseEmpty('item_photos');
    }

    public function test_deletes_an_upload_that_is_not_an_image_and_returns_422(): void
    {
        $this->useFakeStorage();
        $item = Item::factory()->create();
        $path = $this->uploadPathFor($item->user_id, $item->id);
        Http::fake([
            self::STORAGE_URL."/object/authenticated/item-photos/{$path}" => Http::response('', 200, [
                'Content-Type' => 'text/html; charset=utf-8',
                'Content-Length' => '512',
            ]),
            self::STORAGE_URL.'/object/item-photos' => Http::response([]),
        ]);

        $this->actingAs($item->owner, 'supabase')
            ->postJson("/api/v1/items/{$item->id}/photos", ['path' => $path])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['path' => 'The uploaded file must be a JPEG, PNG or WebP image.']);

        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
            && $request['prefixes'] === [$path]);
        $this->assertDatabaseEmpty('item_photos');
    }

    public function test_rejects_a_path_for_a_different_item_with_422(): void
    {
        $this->useFakeStorage();
        $item = Item::factory()->create();
        $otherItem = Item::factory()->for($item->owner, 'owner')->create();

        $this->actingAs($item->owner, 'supabase')
            ->postJson("/api/v1/items/{$item->id}/photos", ['path' => $this->uploadPathFor($item->user_id, $otherItem->id)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['path' => 'The path must be an upload path issued for this item.']);

        Http::assertNothingSent();
    }

    public function test_rejects_recording_the_same_path_twice_with_422(): void
    {
        $this->useFakeStorage();
        $item = Item::factory()->create();
        $existing = ItemPhoto::factory()->for($item)->create([
            'storage_path' => $this->uploadPathFor($item->user_id, $item->id),
        ]);

        $this->actingAs($item->owner, 'supabase')
            ->postJson("/api/v1/items/{$item->id}/photos", ['path' => $existing->storage_path])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['path' => 'The path has already been taken.']);
    }

    public function test_store_returns_422_when_the_item_already_has_four_photos(): void
    {
        $this->useFakeStorage();
        $item = Item::factory()->create();
        ItemPhoto::factory()->for($item)->count(4)->create();

        $this->actingAs($item->owner, 'supabase')
            ->postJson("/api/v1/items/{$item->id}/photos", ['path' => $this->uploadPathFor($item->user_id, $item->id)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photos' => 'This item already has 4 photos. Delete one first.']);

        Http::assertNothingSent();
    }

    public function test_store_returns_404_for_another_users_item(): void
    {
        $this->useFakeStorage();
        $item = Item::factory()->create();

        $this->actingAs(Profile::factory()->create(), 'supabase')
            ->postJson("/api/v1/items/{$item->id}/photos", ['path' => $this->uploadPathFor($item->user_id, $item->id)])
            ->assertNotFound();

        Http::assertNothingSent();
    }

    // --- destroy ---

    public function test_deletes_the_photo_and_its_file_and_returns_204(): void
    {
        $this->useFakeStorage();
        Http::fake([self::STORAGE_URL.'/object/item-photos' => Http::response([])]);
        $photo = ItemPhoto::factory()->create();

        $this->actingAs($photo->item->owner, 'supabase')
            ->deleteJson("/api/v1/items/{$photo->item_id}/photos/{$photo->id}")
            ->assertNoContent();

        $this->assertModelMissing($photo);
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
            && $request['prefixes'] === [$photo->storage_path]
            && $this->sentWithSecretKey($request));
    }

    public function test_returns_404_for_a_photo_of_a_different_item(): void
    {
        $this->useFakeStorage();
        $photo = ItemPhoto::factory()->create();
        $otherItem = Item::factory()->for($photo->item->owner, 'owner')->create();

        $this->actingAs($photo->item->owner, 'supabase')
            ->deleteJson("/api/v1/items/{$otherItem->id}/photos/{$photo->id}")
            ->assertNotFound();

        $this->assertModelExists($photo);
        Http::assertNothingSent();
    }

    public function test_returns_404_for_another_users_photo(): void
    {
        $this->useFakeStorage();
        $photo = ItemPhoto::factory()->create();

        $this->actingAs(Profile::factory()->create(), 'supabase')
            ->deleteJson("/api/v1/items/{$photo->item_id}/photos/{$photo->id}")
            ->assertNotFound();

        $this->assertModelExists($photo);
        Http::assertNothingSent();
    }
}
