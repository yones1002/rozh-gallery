<?php

namespace App\Http\Middleware;

use App\Support\CatalogCache;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Caches successful public catalog GET responses.
 * The controller does not cache. Errors, empty responses, and authenticated requests pass through.
 */
final class CachePublicCatalog
{
    public function handle(Request $request, Closure $next): Response
    {
        $catalog = $this->catalog($request);

        if ($catalog === null || ! $request->isMethod('GET') || $this->isAuthenticated($request)) {
            return $next($request);
        }

        $key = CatalogCache::responseKey($catalog, $request);
        $cached = Cache::get($key);

        if ($this->isStoredResponse($cached)) {
            return response($cached['body'], $cached['status'])
                ->header('Content-Type', $cached['content_type']);
        }

        $response = $next($request);

        if (! $this->canStore($response)) {
            return $response;
        }

        Cache::put($key, [
            'status' => $response->getStatusCode(),
            'body' => $response->getContent(),
            'content_type' => (string) $response->headers->get('Content-Type'),
        ], CatalogCache::ttl());

        return $response;
    }

    private function catalog(Request $request): ?string
    {
        $catalog = $request->route()?->defaults['catalogCache'] ?? null;

        if (! is_string($catalog) || $catalog === '') {
            return null;
        }

        return $catalog;
    }

    private function isAuthenticated(Request $request): bool
    {
        if ($request->user() !== null) {
            return true;
        }

        if ($request->bearerToken() === null) {
            return false;
        }

        return Auth::guard('sanctum')->user() !== null;
    }

    private function canStore(Response $response): bool
    {
        if ($response->getStatusCode() !== 200) {
            return false;
        }

        $contentType = strtolower((string) $response->headers->get('Content-Type'));

        if (! str_starts_with($contentType, 'application/json')) {
            return false;
        }

        $body = $response->getContent();

        return is_string($body) && $body !== '';
    }

    /**
     * @phpstan-assert-if-true array{status: int, body: string, content_type: string} $cached
     */
    private function isStoredResponse(mixed $cached): bool
    {
        return is_array($cached)
            && ($cached['status'] ?? null) === 200
            && is_string($cached['body'] ?? null)
            && $cached['body'] !== ''
            && is_string($cached['content_type'] ?? null)
            && str_starts_with(strtolower($cached['content_type']), 'application/json');
    }
}
