<?php

namespace Tests\Feature;

use App\Models\Profile;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Concerns\IssuesSupabaseTokens;
use Tests\TestCase;

class MeControllerTest extends TestCase
{
    use IssuesSupabaseTokens, LazilyRefreshDatabase;

    public function test_creates_the_profile_on_first_request_and_returns_it(): void
    {
        $this->freezeTime();
        $this->fakeSupabaseKeys();
        $userId = (string) Str::uuid();
        $token = $this->supabaseToken($userId, ['user_metadata' => ['full_name' => 'Alex Morgan']]);

        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $userId,
                'display_name' => 'Alex Morgan',
                'currency' => 'PHP',
                'created_at' => now()->toIso8601String(),
            ]]);

        $this->assertDatabaseHas('profiles', ['id' => $userId, 'display_name' => 'Alex Morgan', 'currency' => 'PHP']);
    }

    public function test_returns_the_existing_profile_without_overwriting_it(): void
    {
        $this->fakeSupabaseKeys();
        $profile = Profile::factory()->create(['display_name' => 'Second Story']);
        $token = $this->supabaseToken($profile->id, ['user_metadata' => ['full_name' => 'Name From Google']]);

        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.display_name', 'Second Story');

        $this->assertDatabaseCount('profiles', 1);
    }

    public function test_updates_the_display_name_and_currency(): void
    {
        $this->fakeSupabaseKeys();
        $profile = Profile::factory()->create();

        $this->withToken($this->supabaseToken($profile->id))
            ->patchJson('/api/v1/me', ['display_name' => 'Second Story', 'currency' => 'USD'])
            ->assertOk()
            ->assertJsonPath('data.display_name', 'Second Story')
            ->assertJsonPath('data.currency', 'USD');

        $this->assertDatabaseHas('profiles', ['id' => $profile->id, 'display_name' => 'Second Story', 'currency' => 'USD']);
    }

    public function test_rejects_a_currency_that_is_not_a_three_letter_code_with_422(): void
    {
        $this->fakeSupabaseKeys();
        $profile = Profile::factory()->create();

        $this->withToken($this->supabaseToken($profile->id))
            ->patchJson('/api/v1/me', ['currency' => 'peso'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['currency' => 'The currency field format is invalid.']);

        $this->assertDatabaseHas('profiles', ['id' => $profile->id, 'currency' => 'PHP']);
    }

    public function test_rejects_a_display_name_longer_than_80_characters_with_422(): void
    {
        $this->fakeSupabaseKeys();
        $profile = Profile::factory()->create();

        $this->withToken($this->supabaseToken($profile->id))
            ->patchJson('/api/v1/me', ['display_name' => str_repeat('a', 81)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['display_name' => 'The display name field must not be greater than 80 characters.']);
    }

    public function test_update_returns_401_without_a_token(): void
    {
        $this->useFakeSupabaseProject();

        $this->patchJson('/api/v1/me', ['display_name' => 'Anyone'])->assertUnauthorized();
    }

    private function fakeSupabaseKeys(): void
    {
        $this->useFakeSupabaseProject();
        Http::fake([self::JWKS_URL => Http::response(['keys' => [$this->publicJwk('primary', 'primary-key')]])]);
    }
}
