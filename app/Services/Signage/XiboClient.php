<?php

namespace App\Services\Signage;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class XiboClient
{
    public function getAccessToken(bool $forceRefresh = false): string
    {
        $cacheKey = (string) config('signage.xibo.token_cache_key', 'signage:xibo:access_token');

        if (! $forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        } else {
            Cache::forget($cacheKey);
        }

        $clientId = (string) config('signage.xibo.client_id', '');
        $clientSecret = (string) config('signage.xibo.client_secret', '');

        if ($clientId === '' || $clientSecret === '') {
            throw new RuntimeException('Konfigurasi XIBO_CLIENT_ID dan XIBO_CLIENT_SECRET belum diisi.');
        }

        $response = Http::baseUrl($this->baseUrl())
            ->timeout($this->timeout())
            ->asForm()
            ->post('/api/authorize/access_token', [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'grant_type' => 'client_credentials',
            ]);

        if ($response->failed()) {
            throw new RuntimeException(
                sprintf('Gagal autentikasi OAuth Xibo (HTTP %d): %s', $response->status(), $response->body())
            );
        }

        $token = (string) $response->json('access_token', '');
        if ($token === '') {
            throw new RuntimeException('Respons OAuth Xibo tidak menyertakan access_token.');
        }

        $expiresIn = (int) $response->json('expires_in', 3600);
        Cache::put($cacheKey, $token, now()->addSeconds(max(60, $expiresIn - 60)));

        return $token;
    }

    /** @param array<string, mixed> $query */
    public function get(string $uri, array $query = []): Response
    {
        return $this->sendWithRetry(fn (PendingRequest $req): Response => $req->get($uri, $query));
    }

    /** @param array<string, mixed> $data */
    public function postForm(string $uri, array $data = []): Response
    {
        return $this->sendWithRetry(fn (PendingRequest $req): Response => $req->asForm()->post($uri, $data));
    }

    /** @param array<string, mixed> $data */
    public function putForm(string $uri, array $data = []): Response
    {
        return $this->sendWithRetry(fn (PendingRequest $req): Response => $req->asForm()->put($uri, $data));
    }

    public function delete(string $uri): Response
    {
        return $this->sendWithRetry(fn (PendingRequest $req): Response => $req->delete($uri));
    }

    /**
     * @param  resource|string  $contents
     * @param  array<string, mixed>  $data
     */
    public function uploadFile(string $uri, string $fieldName, mixed $contents, string $filename, array $data = []): Response
    {
        $response = $this->request($this->getAccessToken())
            ->attach($fieldName, $contents, $filename)
            ->post($uri, $data);

        if ($response->status() === 401 && is_string($contents)) {
            $response = $this->request($this->getAccessToken(true))
                ->attach($fieldName, $contents, $filename)
                ->post($uri, $data);
        }

        return $response;
    }

    /** @param callable(PendingRequest): Response $callback */
    protected function sendWithRetry(callable $callback): Response
    {
        $response = $callback($this->request($this->getAccessToken()));

        if ($response->status() === 401) {
            $response = $callback($this->request($this->getAccessToken(true)));
        }

        return $response;
    }

    protected function request(string $token): PendingRequest
    {
        return Http::baseUrl($this->baseUrl())
            ->timeout($this->timeout())
            ->acceptJson()
            ->withToken($token);
    }

    protected function baseUrl(): string
    {
        return rtrim((string) config('signage.xibo.base_url', 'http://localhost:8081'), '/');
    }

    protected function timeout(): int
    {
        return max(5, (int) config('signage.xibo.timeout', 30));
    }
}
