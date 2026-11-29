<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\ItemPhoto;
use App\Models\Profile;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Concerns\FakesSupabaseStorage;
use Tests\TestCase;

class ItemPhotoUploadControllerTest extends TestCase
{
    use FakesSupabaseStorage, LazilyRefreshDatabase;

    public function test_returns_a_one_time_upload_link_for_a_path_under_the_users_item(): void
    {
        $this->useFakeStorage();
        Http::fake([self::STORAGE_URL.'/object/upload/sign/item-photos/*' => fn (Request $request) => Http::response([
            'url' => '/'.Str::after($request->url(), '/storage/v1/').'?token=upload-token',
        ])]);
        $item = Item::factory()->create();

        $response = $this->actingAs($item->owner, 'supabase')
            ->postJson("/api/v1/items/{$item->id}/photos/upload-url", ['content_type' => 'image/webp'])
            ->assertOk()
            ->assertJsonPath('data.method', 'PUT')
            ->assertJsonPath('data.expires_in', 7200);

        $path = $response->json('data.path');
        $this->assertMatchesRegularExpression(
            "#^users/{$item->user_id}/items/{$item->id}/[0-9a-f-]{36}\.webp$#",
            $path,
        );
        $response->assertJsonPath('data.upload_url', self::STORAGE_URL."/object/upload/sign/item-photos/{$path}?token=upload-token");

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === self::STORAGE_URL."/object/upload/sign/item-photos/{$path}"
            && $this->sentWithSecretKey($request));
    }

    public function test_returns_422_when_the_item_already_has_four_photos(): void
    {
        $this->useFakeStorage();
        $item = Item::factory()->create();
        ItemPhoto::factory()->for($item)->count(4)->create();

        $this->actingAs($item->owner, 'supabase')
            ->postJson("/api/v1/items/{$item->id}/photos/upload-url", ['content_type' => 'image/jpeg'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photos' => 'This item already has 4 photos. Delete one first.']);

        Http::assertNothingSent();
    }

    public function test_rejects_an_unsupported_image_type_with_422(): void
    {
        $this->useFakeStorage();
        $item = Item::factory()->create();

        $this->actingAs($item->owner, 'supabase')
            ->postJson("/api/v1/items/{$item->id}/photos/upload-url", ['content_type' => 'image/gif'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content_type' => 'The selected content type is invalid.']);
    }

    public function test_returns_404_for_another_users_item_without_contacting_storage(): void
    {
        $this->useFakeStorage();
        $item = Item::factory()->create();

        $this->actingAs(Profile::factory()->create(), 'supabase')
            ->postJson("/api/v1/items/{$item->id}/photos/upload-url", ['content_type' => 'image/jpeg'])
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_returns_503_when_storage_is_unavailable(): void
    {
        $this->useFakeStorage();
        Http::fake([self::STORAGE_URL.'/object/upload/sign/item-photos/*' => Http::response('Bad gateway', 502)]);
        $item = Item::factory()->create();

        $this->actingAs($item->owner, 'supabase')
            ->postJson("/api/v1/items/{$item->id}/photos/upload-url", ['content_type' => 'image/jpeg'])
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'Photo storage is unavailable. Try again shortly.');
    }
}
