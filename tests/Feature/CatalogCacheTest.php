<?php

namespace Tests\Feature;

use App\Http\Middleware\CachePublicCatalog;
use App\Models\Category;
use App\Models\Tag;
use App\Models\User;
use App\Services\ResponseService;
use App\Support\CatalogCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use RuntimeException;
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
            ->assertJsonPath('data.items.0.name', 'Amber')
            ->assertJsonPath('message', null)
            ->assertJsonPath('next', null)
            ->assertJsonPath('errors', null);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->getJson('/api/categories')->assertJsonPath('data.items.0.name', 'Amber');

        $this->assertSame([], DB::getQueryLog());

        Category::withoutEvents(function () use ($category): void {
            $category->update(['name' => 'Hidden change']);
        });

        $this->getJson('/api/categories')->assertJsonPath('data.items.0.name', 'Amber');

        $category->update(['name' => 'Musk']);

        $this->getJson('/api/categories')
            ->assertJsonPath('data.items.0.name', 'Musk')
            ->assertJsonPath('data.items.0.slug', 'amber');
    }

    public function test_deactivating_a_category_drops_its_list_cache(): void
    {
        $category = Category::factory()->create([
            'name' => 'Amber',
            'slug' => 'amber',
            'is_active' => true,
        ]);

        $this->getJson('/api/categories')->assertJsonCount(1, 'data.items');

        $category->update(['is_active' => false]);

        $this->getJson('/api/categories')->assertJsonCount(0, 'data.items');
    }

    public function test_create_and_delete_clear_only_the_related_list(): void
    {
        Category::factory()->create(['name' => 'Amber', 'slug' => 'amber']);
        $blogCategory = Category::factory()->forPosts()->create(['name' => 'Notes', 'slug' => 'notes']);
        $tag = Tag::factory()->create(['name' => 'Woody', 'slug' => 'woody']);

        $this->getJson('/api/categories')->assertOk();
        $this->getJson('/api/blog-categories')->assertOk();
        $this->getJson('/api/tags')->assertOk();

        $categoryRequest = $this->catalogRequest('/api/categories');
        $blogRequest = $this->catalogRequest('/api/blog-categories');
        $tagRequest = $this->catalogRequest('/api/tags');
        $categoryKey = CatalogCache::responseKey(CatalogCache::CATEGORIES, $categoryRequest);
        $blogKey = CatalogCache::responseKey(CatalogCache::BLOG_CATEGORIES, $blogRequest);
        $tagKey = CatalogCache::responseKey(CatalogCache::TAGS, $tagRequest);

        $this->assertTrue(Cache::has($categoryKey));
        $this->assertTrue(Cache::has($blogKey));
        $this->assertTrue(Cache::has($tagKey));

        Category::factory()->create(['name' => 'Musk', 'slug' => 'musk']);

        $this->assertFalse(Cache::has(CatalogCache::responseKey(CatalogCache::CATEGORIES, $categoryRequest)));
        $this->assertSame($blogKey, CatalogCache::responseKey(CatalogCache::BLOG_CATEGORIES, $blogRequest));
        $this->assertSame($tagKey, CatalogCache::responseKey(CatalogCache::TAGS, $tagRequest));
        $this->assertTrue(Cache::has($blogKey));
        $this->assertTrue(Cache::has($tagKey));

        $this->getJson('/api/blog-categories')->assertJsonPath('data.items.0.name', 'Notes');

        Category::withoutEvents(function () use ($blogCategory): void {
            $blogCategory->update(['name' => 'Draft notes']);
        });

        $this->getJson('/api/blog-categories')->assertJsonPath('data.items.0.name', 'Notes');

        $blogCategory->delete();

        $this->assertFalse(Cache::has(CatalogCache::responseKey(CatalogCache::BLOG_CATEGORIES, $blogRequest)));
        $this->assertTrue(Cache::has($tagKey));
        $this->getJson('/api/blog-categories')->assertJsonCount(0, 'data.items');

        $tag->delete();

        $this->assertFalse(Cache::has(CatalogCache::responseKey(CatalogCache::TAGS, $tagRequest)));
        $this->getJson('/api/tags')->assertJsonCount(0, 'data.items');
        $this->getJson('/api/categories')->assertJsonFragment(['slug' => 'musk']);
    }

    public function test_a_rolled_back_change_keeps_the_cached_response(): void
    {
        $category = Category::factory()->create([
            'name' => 'Amber',
            'slug' => 'amber',
        ]);

        $this->getJson('/api/categories')->assertJsonPath('data.items.0.name', 'Amber');
        $key = CatalogCache::responseKey(CatalogCache::CATEGORIES, request());

        try {
            DB::transaction(function () use ($category): void {
                $category->update(['name' => 'Musk']);

                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('rollback', $exception->getMessage());
        }

        $this->assertSame($key, CatalogCache::responseKey(CatalogCache::CATEGORIES, request()));
        $this->assertTrue(Cache::has($key));
        $this->getJson('/api/categories')->assertJsonPath('data.items.0.name', 'Amber');
        $this->assertSame('Amber', $category->fresh()->name);
    }

    public function test_authenticated_requests_do_not_read_or_fill_the_public_cache(): void
    {
        $category = Category::factory()->create([
            'name' => 'Amber',
            'slug' => 'amber',
        ]);
        $token = User::factory()->create()->createToken('phone')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/categories')
            ->assertJsonPath('data.items.0.name', 'Amber');

        Category::withoutEvents(fn () => $category->update(['name' => 'Musk']));

        $this->withToken($token)
            ->getJson('/api/categories')
            ->assertJsonPath('data.items.0.name', 'Musk');

        $this->flushHeaders();

        $this->getJson('/api/categories')->assertJsonPath('data.items.0.name', 'Musk');

        Category::withoutEvents(fn () => $category->update(['name' => 'Amber']));

        $cached = $this->getJson('/api/categories')->assertJsonPath('data.items.0.name', 'Musk');
        $this->assertSame(200, $cached->status());
        $this->assertStringContainsString('application/json', (string) $cached->headers->get('content-type'));

        $this->withToken($token)
            ->getJson('/api/categories')
            ->assertJsonPath('data.items.0.name', 'Amber');
    }

    public function test_error_and_empty_responses_are_not_cached(): void
    {
        $calls = 0;

        Route::middleware(CachePublicCatalog::class)->get('/api/testing/cache-probe', function () use (&$calls) {
            $calls++;
            $status = (int) request()->query('status', 200);

            if ($status === 204) {
                return app(ResponseService::class)->noContent();
            }

            if ($status >= 400) {
                return app(ResponseService::class)->serverError();
            }

            return app(ResponseService::class)->success(['ok' => true]);
        })->defaults('catalogCache', CatalogCache::CATEGORIES);

        $this->getJson('/api/testing/cache-probe?status=500')->assertStatus(500);
        $this->getJson('/api/testing/cache-probe?status=500')->assertStatus(500);
        $this->get('/api/testing/cache-probe?status=204')->assertNoContent();
        $this->get('/api/testing/cache-probe?status=204')->assertNoContent();

        $this->assertSame(4, $calls);

        $this->getJson('/api/testing/cache-probe')->assertOk()->assertJsonPath('data.ok', true);
        $this->getJson('/api/testing/cache-probe')->assertOk()->assertJsonPath('data.ok', true);

        $this->assertSame(5, $calls);
    }

    private function catalogRequest(string $path): Request
    {
        $request = Request::create($path, 'GET');
        $route = Route::getRoutes()->match($request);
        $request->setRouteResolver(fn () => $route);

        return $request;
    }
}
