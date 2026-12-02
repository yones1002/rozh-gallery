<?php

namespace Tests\Unit;

use App\Support\CatalogCache;
use Illuminate\Http\Request;
use Tests\TestCase;

class CatalogCacheTest extends TestCase
{
    public function test_list_keys_are_separate_and_include_parameters_and_user(): void
    {
        $this->assertSame(300, CatalogCache::ttl());
        $this->assertSame(
            'catalog.categories.v1.public.all',
            CatalogCache::key(CatalogCache::CATEGORIES),
        );
        $this->assertSame(
            'catalog.blog-categories.v1.public.all',
            CatalogCache::key(CatalogCache::BLOG_CATEGORIES),
        );
        $this->assertSame(
            'catalog.tags.v1.public.all',
            CatalogCache::key(CatalogCache::TAGS),
        );
        $this->assertNotSame(
            CatalogCache::key(CatalogCache::CATEGORIES),
            CatalogCache::key(CatalogCache::BLOG_CATEGORIES),
        );
        $this->assertNotSame(
            CatalogCache::key(CatalogCache::CATEGORIES),
            CatalogCache::key(CatalogCache::TAGS),
        );

        $this->assertNotSame(
            CatalogCache::key(CatalogCache::CATEGORIES, ['page' => 1]),
            CatalogCache::key(CatalogCache::CATEGORIES, ['page' => 2]),
        );
        $this->assertSame(
            CatalogCache::key(CatalogCache::CATEGORIES, ['b' => 1, 'a' => 2]),
            CatalogCache::key(CatalogCache::CATEGORIES, ['a' => 2, 'b' => 1]),
        );

        $this->assertNotSame(
            CatalogCache::key(CatalogCache::CATEGORIES, userId: 1),
            CatalogCache::key(CatalogCache::CATEGORIES, userId: 2),
        );
        $this->assertStringContainsString(
            '.public.',
            CatalogCache::key(CatalogCache::CATEGORIES),
        );
        $this->assertStringContainsString(
            '.user.4.',
            CatalogCache::key(CatalogCache::CATEGORIES, userId: 4),
        );
    }

    public function test_forget_changes_only_the_named_list(): void
    {
        $categories = CatalogCache::key(CatalogCache::CATEGORIES);
        $tags = CatalogCache::key(CatalogCache::TAGS);

        CatalogCache::forget(CatalogCache::CATEGORIES);

        $this->assertNotSame($categories, CatalogCache::key(CatalogCache::CATEGORIES));
        $this->assertSame($tags, CatalogCache::key(CatalogCache::TAGS));
    }

    public function test_page_parameters_are_normalized_and_change_the_list_key(): void
    {
        $first = Request::create('/api/categories', 'GET', ['page' => '1', 'ignored' => 'x']);
        $second = Request::create('/api/categories', 'GET', ['page' => '2']);
        $blank = Request::create('/api/categories');

        $this->assertSame(15, CatalogCache::perPage());
        $this->assertSame(['page' => 1, 'per_page' => 15], CatalogCache::pageParameters($first));
        $this->assertSame(['page' => 1, 'per_page' => 15], CatalogCache::pageParameters($blank));
        $this->assertSame(
            ['page' => 1, 'per_page' => 15],
            CatalogCache::pageParameters(Request::create('/api/categories', 'GET', ['page' => 'nope'])),
        );
        $this->assertNotSame(
            CatalogCache::listKey(CatalogCache::CATEGORIES, $first),
            CatalogCache::listKey(CatalogCache::CATEGORIES, $second),
        );
        $this->assertSame(
            CatalogCache::listKey(CatalogCache::CATEGORIES, $first),
            CatalogCache::listKey(CatalogCache::CATEGORIES, $blank),
        );
        $this->assertNotSame(
            CatalogCache::listKey(CatalogCache::CATEGORIES, $first),
            CatalogCache::listKey(CatalogCache::TAGS, $first),
        );
    }
}
