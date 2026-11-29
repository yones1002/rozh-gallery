<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

final class CatalogCache
{
    public const CATEGORIES = 'catalog.categories';

    public const BLOG_CATEGORIES = 'catalog.blog-categories';

    public const TAGS = 'catalog.tags';

    /**
     * Query parameters that change the product category list.
     * The current endpoint ignores the query string, so this list is empty.
     *
     * @var list<string>
     */
    public const CATEGORY_QUERY = [];

    /**
     * @var list<string>
     */
    public const BLOG_CATEGORY_QUERY = [];

    /**
     * @var list<string>
     */
    public const TAG_QUERY = [];

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function remember(string $key, Closure $callback): mixed
    {
        return Cache::remember($key, self::ttl(), $callback);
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
