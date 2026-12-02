<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class CatalogCache
{
    public const CATEGORIES = 'catalog.categories';

    public const BLOG_CATEGORIES = 'catalog.blog-categories';

    public const TAGS = 'catalog.tags';

    /**
     * Page and page size are the only parameters that change a public list.
     *
     * @return array{page: int, per_page: int}
     */
    public static function pageParameters(Request $request): array
    {
        $page = $request->query('page', 1);
        $page = is_numeric($page) ? (int) $page : 1;

        return [
            'page' => max(1, $page),
            'per_page' => self::perPage(),
        ];
    }

    public static function perPage(): int
    {
        return max(1, (int) config('catalog.list_per_page', 15));
    }

    public static function listKey(string $name, Request $request, ?int $userId = null): string
    {
        return self::key($name, self::pageParameters($request), $userId);
    }

    /**
     * Public response key. The route keeps two lists from sharing a page entry.
     * Only page and per_page change the payload. Other query keys stay out.
     */
    public static function responseKey(string $name, Request $request): string
    {
        $parameters = self::pageParameters($request);
        $route = $request->route();
        $parameters['route'] = $route?->getName() ?? $request->path();

        return self::key($name, $parameters);
    }

    /**
     * Drop every cached variant of one list.
     *
     * A version counter keeps parameter and user variants from being listed
     * one by one. The counter itself does not expire, so an old payload cannot
     * become current again while it is still inside the list lifetime.
     */
    public static function forget(string $name): void
    {
        $versionKey = self::versionKey($name);
        $next = ((int) Cache::get($versionKey, 1)) + 1;

        Cache::forever($versionKey, $next);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    public static function key(string $name, array $parameters = [], ?int $userId = null): string
    {
        $version = (int) Cache::get(self::versionKey($name), 1);
        $scope = $userId === null ? 'public' : 'user.'.$userId;

        if ($parameters === []) {
            return $name.'.v'.$version.'.'.$scope.'.all';
        }

        ksort($parameters);

        $encoded = json_encode($parameters, JSON_THROW_ON_ERROR);

        return $name.'.v'.$version.'.'.$scope.'.'.hash('sha256', $encoded);
    }

    public static function ttl(): int
    {
        return (int) config('catalog.list_cache_ttl', 300);
    }

    private static function versionKey(string $name): string
    {
        return $name.'.version';
    }
}
