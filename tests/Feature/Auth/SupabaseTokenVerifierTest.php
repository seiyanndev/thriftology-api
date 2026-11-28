<?php

namespace Tests\Feature\Auth;

use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\IssuesSupabaseTokens;
use Tests\TestCase;

/**
 * Token verification, exercised through the protected /api/v1/me endpoint.
 */
class SupabaseTokenVerifierTest extends TestCase
{
    use IssuesSupabaseTokens, LazilyRefreshDatabase;

    public function test_returns_401_when_no_token_is_provided(): void
    {
        $this->useFakeSupabaseProject();

        $this->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);

        Http::assertNothingSent();
    }

    public function test_returns_401_json_even_when_the_client_does_not_ask_for_json(): void
    {
        $this->useFakeSupabaseProject();

        $this->get('/api/v1/me')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_returns_401_for_a_malformed_token_without_fetching_keys(): void
    {
        $this->useFakeSupabaseProject();

        $this->withToken('not-a-jwt')->getJson('/api/v1/me')->assertUnauthorized();

        Http::assertNothingSent();
    }

    public function test_accepts_a_valid_token_signed_with_a_published_key(): void
    {
        $this->useFakeSupabaseProject();
        Http::fake([self::JWKS_URL => Http::response(['keys' => [$this->publicJwk('primary', 'primary-key')]])]);
        $userId = (string) Str::uuid();

        $this->withToken($this->supabaseToken($userId))
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.id', $userId);
    }

    public function test_returns_401_for_an_expired_token(): void
    {
        $this->useFakeSupabaseProject();
        $this->freezeTime();
        Http::fake([self::JWKS_URL => Http::response(['keys' => [$this->publicJwk('primary', 'primary-key')]])]);

        // Past the 30-second clock-skew allowance.
        $token = $this->supabaseToken((string) Str::uuid(), ['exp' => now()->subMinute()->getTimestamp()]);

        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidClaims')]
    public function test_returns_401_when_a_claim_is_wrong(array $overrides): void
    {
        $this->useFakeSupabaseProject();
        Http::fake([self::JWKS_URL => Http::response(['keys' => [$this->publicJwk('primary', 'primary-key')]])]);

        $this->withToken($this->supabaseToken((string) Str::uuid(), $overrides))
            ->getJson('/api/v1/me')
            ->assertUnauthorized();

        $this->assertDatabaseEmpty('profiles');
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidClaims(): array
    {
        return [
            'issued by another project' => [['iss' => 'https://other-project.supabase.co/auth/v1']],
            'meant for another audience' => [['aud' => 'service']],
            'anonymous role' => [['role' => 'anon']],
            'user id is not a uuid' => [['sub' => 'user-123']],
            'no expiry' => [['exp' => null]],
        ];
    }

    public function test_returns_401_for_a_token_signed_by_a_key_supabase_did_not_publish(): void
    {
        $this->useFakeSupabaseProject();
        Http::fake([self::JWKS_URL => Http::response(['keys' => [$this->publicJwk('primary', 'primary-key')]])]);

        // Reuses the published key id, but the signature comes from another key.
        $forged = $this->supabaseToken((string) Str::uuid(), keyName: 'attacker', keyId: 'primary-key');

        $this->withToken($forged)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_returns_401_for_a_token_signed_with_a_shared_secret(): void
    {
        $this->useFakeSupabaseProject();
        Http::fake([self::JWKS_URL => Http::response(['keys' => [$this->publicJwk('primary', 'primary-key')]])]);

        $hmacToken = JWT::encode([
            'iss' => self::SUPABASE_URL.'/auth/v1',
            'aud' => 'authenticated',
            'sub' => (string) Str::uuid(),
            'role' => 'authenticated',
            'exp' => now()->addHour()->getTimestamp(),
        ], str_repeat('shared-secret-', 4), 'HS256', 'primary-key');

        $this->withToken($hmacToken)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_refetches_keys_once_when_a_token_uses_a_newly_rotated_key(): void
    {
        $this->useFakeSupabaseProject();
        Http::fake([self::JWKS_URL => Http::sequence()
            ->push(['keys' => [$this->publicJwk('primary', 'primary-key')]])
            ->push(['keys' => [$this->publicJwk('primary', 'primary-key'), $this->publicJwk('rotated', 'rotated-key')]]),
        ]);

        $token = $this->supabaseToken((string) Str::uuid(), keyName: 'rotated', keyId: 'rotated-key');

        $this->withToken($token)->getJson('/api/v1/me')->assertOk();

        Http::assertSentCount(2);
    }

    public function test_does_not_refetch_keys_on_every_request_with_an_unknown_key_id(): void
    {
        $this->useFakeSupabaseProject();
        Http::fake([self::JWKS_URL => Http::response(['keys' => [$this->publicJwk('primary', 'primary-key')]])]);
        $token = $this->supabaseToken((string) Str::uuid(), keyName: 'attacker', keyId: 'unknown-key');

        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();

        // One initial fetch plus one refresh; the second request is throttled.
        Http::assertSentCount(2);
    }

    public function test_returns_503_when_supabase_keys_cannot_be_fetched(): void
    {
        $this->useFakeSupabaseProject();
        Sleep::fake();
        Http::fake([self::JWKS_URL => Http::response('Service unavailable', 500)]);

        $this->withToken($this->supabaseToken((string) Str::uuid()))
            ->getJson('/api/v1/me')
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'The sign-in service is unavailable. Try again shortly.');

        Http::assertSentCount(3);
    }
}
