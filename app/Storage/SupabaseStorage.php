<?php

namespace App\Storage;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Supabase Storage, called with the project's secret key. The bucket is private:
 * browsers upload with one-time links and view photos through expiring links.
 */
class SupabaseStorage
{
    /** Supabase signed upload links are valid for two hours. */
    public const UPLOAD_LINK_SECONDS = 7200;

    private const UNAVAILABLE = 'Photo storage is unavailable. Try again shortly.';

    /**
     * A one-time link the browser can PUT the file to.
     */
    public function createUploadUrl(string $path): string
    {
        $response = $this->send(fn (PendingRequest $http) => $http->post("object/upload/sign/{$this->bucket()}/{$path}"));
        $relativeUrl = $response->json('url');

        if (! is_string($relativeUrl)) {
            throw new RuntimeException('Supabase Storage returned no upload URL.');
        }

        return $this->storageUrl().$relativeUrl;
    }

    /**
     * The stored file's type and size, or null if nothing was uploaded at the path.
     *
     * @return array{content_type: string, size_bytes: int}|null
     */
    public function objectInfo(string $path): ?array
    {
        $response = $this->send(
            fn (PendingRequest $http) => $http->head("object/authenticated/{$this->bucket()}/{$path}"),
            missingIsExpected: true,
        );

        if (! $response->successful()) {
            return null;
        }

        return [
            'content_type' => (string) $response->header('Content-Type'),
            'size_bytes' => (int) $response->header('Content-Length'),
        ];
    }

    /**
     * Expiring viewing links for many files in one request.
     *
     * @param  list<string>  $paths
     * @return array<string, string> Keyed by path; paths Supabase couldn't sign are left out.
     */
    public function signedUrls(array $paths, int $seconds): array
    {
        if ($paths === []) {
            return [];
        }

        $response = $this->send(fn (PendingRequest $http) => $http->post("object/sign/{$this->bucket()}", [
            'expiresIn' => $seconds,
            'paths' => $paths,
        ]));

        $urls = [];

        foreach ((array) $response->json() as $entry) {
            if (is_string($entry['path'] ?? null) && is_string($entry['signedURL'] ?? null)) {
                $urls[$entry['path']] = $this->storageUrl().$entry['signedURL'];
            }
        }

        return $urls;
    }

    /**
     * @param  list<string>  $paths
     */
    public function delete(array $paths): void
    {
        if ($paths === []) {
            return;
        }

        $this->send(fn (PendingRequest $http) => $http->delete("object/{$this->bucket()}", ['prefixes' => $paths]));
    }

    /**
     * @param  Closure(PendingRequest): Response  $request
     */
    private function send(Closure $request, bool $missingIsExpected = false): Response
    {
        try {
            $response = $request($this->http());
        } catch (ConnectionException $exception) {
            report($exception);

            throw new HttpException(503, self::UNAVAILABLE, $exception);
        }

        // Supabase answers a missing object with 400 or 404 depending on the route.
        if ($response->successful() || ($missingIsExpected && in_array($response->status(), [400, 404], true))) {
            return $response;
        }

        report(new RuntimeException("Supabase Storage answered {$response->status()}: {$response->body()}"));

        throw new HttpException(503, self::UNAVAILABLE);
    }

    private function http(): PendingRequest
    {
        $secretKey = config('services.supabase.secret_key');

        if (! is_string($secretKey) || $secretKey === '') {
            throw new RuntimeException('SUPABASE_SECRET_KEY is not configured.');
        }

        return Http::baseUrl($this->storageUrl())
            ->withHeaders(['apikey' => $secretKey])
            ->withToken($secretKey)
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(10);
    }

    private function bucket(): string
    {
        return (string) config('services.supabase.storage_bucket');
    }

    private function storageUrl(): string
    {
        $url = config('services.supabase.url');

        if (! is_string($url) || $url === '') {
            throw new RuntimeException('SUPABASE_URL is not configured.');
        }

        return rtrim($url, '/').'/storage/v1';
    }
}
