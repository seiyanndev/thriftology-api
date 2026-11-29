<?php

namespace Tests\Concerns;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Points the app at a fake Supabase project's Storage API and blocks any request that isn't faked.
 */
trait FakesSupabaseStorage
{
    protected const STORAGE_URL = 'https://test-project.supabase.co/storage/v1';

    protected const STORAGE_SECRET = 'test-secret-key';

    protected function useFakeStorage(): void
    {
        config([
            'services.supabase.url' => 'https://test-project.supabase.co',
            'services.supabase.secret_key' => self::STORAGE_SECRET,
            'services.supabase.storage_bucket' => 'item-photos',
        ]);

        Http::preventStrayRequests();
    }

    /**
     * Fake the batch signing endpoint so it signs every path it's asked for.
     *
     * @return array<string, mixed>
     */
    protected function signingEndpoint(): array
    {
        return [self::STORAGE_URL.'/object/sign/item-photos' => fn (Request $request) => Http::response(
            collect($request['paths'])->map(fn (string $path) => [
                'path' => $path,
                'signedURL' => "/object/sign/item-photos/{$path}?token=view-token",
                'error' => null,
            ])->all(),
        )];
    }

    protected function viewUrl(string $path): string
    {
        return self::STORAGE_URL."/object/sign/item-photos/{$path}?token=view-token";
    }

    protected function sentWithSecretKey(Request $request): bool
    {
        return $request->header('apikey') === [self::STORAGE_SECRET]
            && $request->header('Authorization') === ['Bearer '.self::STORAGE_SECRET];
    }

    protected function uploadPathFor(string $userId, string $itemId, string $extension = 'jpg'): string
    {
        return "users/{$userId}/items/{$itemId}/".Str::uuid().".{$extension}";
    }
}
