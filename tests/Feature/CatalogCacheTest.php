<?php

namespace Tests\Feature;

use App\Models\BlogCategory;
use App\Models\Category;
use App\Models\Tag;
use App\Support\CatalogCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CatalogCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_category_list_is_cached_until_the_record_changes(): void
    {
        $category = Category::factory()->create([
            'name' => 'Amber',
            'slug' => 'amber',
            'is_active' => true,
        ]);

        $this->getJson('/api/categories')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Amber')
            ->assertJsonPath('message', null)
            ->assertJsonPath('next', null)
            ->assertJsonPath('errors', null);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->getJson('/api/categories')->assertJsonPath('data.0.name', 'Amber');

        $this->assertSame([], DB::getQueryLog());

        Category::withoutEvents(function () use ($category): void {
            $category->update(['name' => 'Hidden change']);
        });

        $this->getJson('/api/categories')->assertJsonPath('data.0.name', 'Amber');

        $category->update(['name' => 'Musk']);

        $this->getJson('/api/categories')
            ->assertJsonPath('data.0.name', 'Musk')
            ->assertJsonPath('data.0.slug', 'amber');
    }

    public function test_deactivating_a_category_drops_its_list_cache(): void
    {
        $category = Category::factory()->create([
            'name' => 'Amber',
            'slug' => 'amber',
            'is_active' => true,
        ]);

        $this->getJson('/api/categories')->assertJsonCount(1, 'data');

        $category->update(['is_active' => false]);

        $this->getJson('/api/categories')->assertJsonCount(0, 'data');
    }

    public function test_create_and_delete_clear_only_the_related_list(): void
    {
        Category::factory()->create(['name' => 'Amber', 'slug' => 'amber']);
        $blogCategory = BlogCategory::factory()->create(['name' => 'Notes', 'slug' => 'notes']);
        $tag = Tag::factory()->create(['name' => 'Woody', 'slug' => 'woody']);

        $this->getJson('/api/categories')->assertOk();
        $this->getJson('/api/blog-categories')->assertOk();
        $this->getJson('/api/tags')->assertOk();

        $blogKey = CatalogCache::key(CatalogCache::BLOG_CATEGORIES);
        $tagKey = CatalogCache::key(CatalogCache::TAGS);

        $this->assertTrue(Cache::has(CatalogCache::key(CatalogCache::CATEGORIES)));
        $this->assertTrue(Cache::has($blogKey));
        $this->assertTrue(Cache::has($tagKey));

        Category::factory()->create(['name' => 'Musk', 'slug' => 'musk']);

        $this->assertFalse(Cache::has(CatalogCache::key(CatalogCache::CATEGORIES)));
        $this->assertSame($blogKey, CatalogCache::key(CatalogCache::BLOG_CATEGORIES));
        $this->assertSame($tagKey, CatalogCache::key(CatalogCache::TAGS));
        $this->assertTrue(Cache::has($blogKey));
        $this->assertTrue(Cache::has($tagKey));

        $this->getJson('/api/blog-categories')->assertJsonPath('data.0.name', 'Notes');

        BlogCategory::withoutEvents(function () use ($blogCategory): void {
            $blogCategory->update(['name' => 'Draft notes']);
        });

        $this->getJson('/api/blog-categories')->assertJsonPath('data.0.name', 'Notes');

        $blogCategory->delete();

        $this->assertFalse(Cache::has(CatalogCache::key(CatalogCache::BLOG_CATEGORIES)));
        $this->assertTrue(Cache::has($tagKey));
        $this->getJson('/api/blog-categories')->assertJsonCount(0, 'data');

        $tag->delete();

        $this->assertFalse(Cache::has(CatalogCache::key(CatalogCache::TAGS)));
        $this->getJson('/api/tags')->assertJsonCount(0, 'data');
        $this->getJson('/api/categories')->assertJsonFragment(['slug' => 'musk']);
    }
}
