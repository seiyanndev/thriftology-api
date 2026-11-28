<?php

namespace Tests\Concerns;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;

/**
 * Signs test access tokens the way Supabase Auth does (ES256) and fakes the project's JWKS endpoint.
 *
 * The keys in tests/Fixtures/keys are test-only and sign nothing outside this suite.
 */
trait IssuesSupabaseTokens
{
    protected const SUPABASE_URL = 'https://test-project.supabase.co';

    protected const JWKS_URL = self::SUPABASE_URL.'/auth/v1/.well-known/jwks.json';

    /**
     * Point the app at the fake project and block every outbound request that isn't faked.
     */
    protected function useFakeSupabaseProject(): void
    {
        config(['services.supabase.url' => self::SUPABASE_URL]);
        Http::preventStrayRequests();
    }

    /**
     * The public half of a fixture key, as Supabase publishes it.
     *
     * @return array<string, string>
     */
    protected function publicJwk(string $keyName, string $keyId): array
    {
        $details = openssl_pkey_get_details(openssl_pkey_get_private($this->privateKeyPem($keyName)));

        return [
            'kty' => 'EC',
            'crv' => 'P-256',
            'x' => JWT::urlsafeB64Encode($details['ec']['x']),
            'y' => JWT::urlsafeB64Encode($details['ec']['y']),
            'kid' => $keyId,
            'alg' => 'ES256',
            'use' => 'sig',
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides  Claim values to change; null removes the claim.
     */
    protected function supabaseToken(
        string $userId,
        array $overrides = [],
        string $keyName = 'primary',
        string $keyId = 'primary-key',
    ): string {
        $claims = array_merge([
            'iss' => self::SUPABASE_URL.'/auth/v1',
            'aud' => 'authenticated',
            'sub' => $userId,
            'role' => 'authenticated',
            'iat' => now()->getTimestamp(),
            'exp' => now()->addHour()->getTimestamp(),
            'email' => 'seller@example.com',
            'user_metadata' => [],
        ], $overrides);

        return JWT::encode(
            array_filter($claims, fn (mixed $value): bool => $value !== null),
            $this->privateKeyPem($keyName),
            'ES256',
            $keyId,
        );
    }

    private function privateKeyPem(string $keyName): string
    {
        return file_get_contents(base_path("tests/Fixtures/keys/{$keyName}.pem"));
    }
}
