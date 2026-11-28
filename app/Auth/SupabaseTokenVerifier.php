<?php

namespace App\Auth;

use App\Exceptions\InvalidSupabaseToken;
use DomainException;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use UnexpectedValueException;

/**
 * Verifies Supabase Auth access tokens against the project's published signing keys (JWKS).
 *
 * Only asymmetric keys are accepted, so a token can't be forged with a shared secret.
 */
class SupabaseTokenVerifier
{
    private const KEYS_CACHE_KEY = 'supabase:jwks';

    private const REFRESH_THROTTLE_KEY = 'supabase:jwks:refreshed';

    private const REFRESH_THROTTLE_SECONDS = 60;

    private const CLOCK_SKEW_SECONDS = 30;

    public function __construct(private readonly Cache $cache) {}

    /**
     * Returns the token's claims if it is a valid, unexpired access token for a signed-in user.
     *
     * @return array{sub: string, email?: string, user_metadata?: array<string, mixed>}
     *
     * @throws InvalidSupabaseToken
     */
    public function verify(string $token): array
    {
        $keyId = $this->keyIdFrom($token);
        $keys = $this->keys();

        // Supabase may have rotated its keys since we cached them.
        if (! array_key_exists($keyId, $keys) && $this->cache->add(self::REFRESH_THROTTLE_KEY, true, self::REFRESH_THROTTLE_SECONDS)) {
            $keys = $this->keys(refresh: true);
        }

        JWT::$leeway = self::CLOCK_SKEW_SECONDS;
        JWT::$timestamp = now()->getTimestamp();

        try {
            $decoded = JWT::decode($token, $keys);
        } catch (UnexpectedValueException|DomainException|InvalidArgumentException $exception) {
            throw new InvalidSupabaseToken($exception->getMessage(), previous: $exception);
        }

        /** @var array<string, mixed> $claims */
        $claims = json_decode(json_encode($decoded), true);

        $this->assertClaims($claims);

        /** @var array{sub: string, email?: string, user_metadata?: array<string, mixed>} $claims */
        return $claims;
    }

    /**
     * @param  array<string, mixed>  $claims
     *
     * @throws InvalidSupabaseToken
     */
    private function assertClaims(array $claims): void
    {
        $audiences = (array) ($claims['aud'] ?? []);

        $failure = match (true) {
            ! isset($claims['exp']) => 'Token has no expiry.',
            ($claims['iss'] ?? null) !== $this->issuer() => 'Token was issued by another project.',
            ! in_array(config('services.supabase.audience'), $audiences, true) => 'Token is for another audience.',
            ($claims['role'] ?? null) !== 'authenticated' => 'Token does not belong to a signed-in user.',
            ! is_string($claims['sub'] ?? null) || ! Str::isUuid($claims['sub']) => 'Token has no valid user id.',
            default => null,
        };

        if ($failure !== null) {
            throw new InvalidSupabaseToken($failure);
        }
    }

    /**
     * @throws InvalidSupabaseToken
     */
    private function keyIdFrom(string $token): string
    {
        $segments = explode('.', $token);
        $header = count($segments) === 3 ? json_decode(JWT::urlsafeB64Decode($segments[0]), true) : null;

        if (! is_array($header) || ! is_string($header['kid'] ?? null)) {
            throw new InvalidSupabaseToken('Token has no key id.');
        }

        return $header['kid'];
    }

    /**
     * @return array<string, Key>
     */
    private function keys(bool $refresh = false): array
    {
        if ($refresh) {
            $this->cache->forget(self::KEYS_CACHE_KEY);
        }

        $jwks = $this->cache->remember(
            self::KEYS_CACHE_KEY,
            (int) config('services.supabase.jwks_cache_seconds'),
            fn (): array => $this->fetchKeySet(),
        );

        return JWK::parseKeySet($jwks);
    }

    /**
     * @return array{keys: list<array<string, mixed>>}
     */
    private function fetchKeySet(): array
    {
        try {
            $jwks = Http::connectTimeout(3)
                ->timeout(5)
                ->retry([100, 500], throw: false)
                ->get($this->issuer().'/.well-known/jwks.json')
                ->throw()
                ->json();
        } catch (ConnectionException|RequestException $exception) {
            report($exception);

            // Not the caller's fault: answer 503 so the app doesn't sign the user out.
            throw new HttpException(503, 'The sign-in service is unavailable. Try again shortly.', $exception);
        }

        if (! is_array($jwks) || empty($jwks['keys']) || ! is_array($jwks['keys'])) {
            throw new RuntimeException('Supabase returned an empty or malformed key set.');
        }

        return $jwks;
    }

    private function issuer(): string
    {
        $url = config('services.supabase.url');

        if (! is_string($url) || $url === '') {
            throw new RuntimeException('SUPABASE_URL is not configured.');
        }

        return rtrim($url, '/').'/auth/v1';
    }
}
