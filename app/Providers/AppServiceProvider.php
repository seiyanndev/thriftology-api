<?php

namespace App\Providers;

use App\Auth\SupabaseTokenVerifier;
use App\Exceptions\InvalidSupabaseToken;
use App\Models\Profile;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The "supabase" guard: a valid Supabase access token in the Authorization header signs the request in.
        Auth::viaRequest('supabase', function (Request $request): ?Profile {
            $token = $request->bearerToken();

            if ($token === null) {
                return null;
            }

            try {
                $claims = $this->app->make(SupabaseTokenVerifier::class)->verify($token);
            } catch (InvalidSupabaseToken) {
                return null;
            }

            $metadata = $claims['user_metadata'] ?? [];

            return Profile::findOrCreateForSupabaseUser(
                $claims['sub'],
                $metadata['full_name'] ?? $metadata['name'] ?? null,
            );
        });

        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(60)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
    }
}
