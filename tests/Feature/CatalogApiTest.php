<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CatalogApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_api_returns_only_active_categories(): void
    {
        $active = Category::factory()->create([
            'name' => 'Floral',
            'slug' => 'floral',
            'description' => 'Light florals',
            'image' => 'categories/floral.jpg',
            'is_active' => true,
        ]);
        Category::factory()->inactive()->create([
            'name' => 'Archived',
            'slug' => 'archived',
        ]);

        $response = $this->getJson('/api/categories');

        $response->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $active->id)
            ->assertJsonPath('data.items.0.name', 'Floral')
            ->assertJsonPath('data.items.0.slug', 'floral')
            ->assertJsonPath('data.items.0.description', 'Light florals')
            ->assertJsonPath('data.items.0.image', $active->imageUrl())
            ->assertJsonPath('data.page.current_page', 1)
            ->assertJsonPath('data.page.total', 1)
            ->assertJsonMissingPath('data.items.0.is_active')
            ->assertJsonMissingPath('data.items.0.created_at')
            ->assertJsonMissingPath('data.categories');

        $response->assertJsonMissing(['slug' => 'archived']);
    }

    public function test_blog_category_api_returns_only_active_post_categories(): void
    {
        $active = Category::factory()->forPosts()->create([
            'name' => 'Notes',
            'slug' => 'notes',
            'description' => 'Stories about scent',
            'is_active' => true,
        ]);
        Category::factory()->forPosts()->inactive()->create([
            'name' => 'Drafts',
            'slug' => 'drafts',
        ]);
        Category::factory()->create([
            'name' => 'Floral',
            'slug' => 'floral',
        ]);

        $this->getJson('/api/blog-categories')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $active->id)
            ->assertJsonPath('data.items.0.name', 'Notes')
            ->assertJsonPath('data.items.0.slug', 'notes')
            ->assertJsonPath('data.items.0.description', 'Stories about scent')
            ->assertJsonPath('data.page.total', 1)
            ->assertJsonMissingPath('data.items.0.image')
            ->assertJsonMissingPath('data.items.0.is_active')
            ->assertJsonMissing(['slug' => 'drafts'])
            ->assertJsonMissing(['slug' => 'floral']);
    }

    public function test_product_and_blog_lists_follow_category_usage(): void
    {
        $product = Category::factory()->create([
            'name' => 'Floral',
            'slug' => 'floral',
        ]);
        $post = Category::factory()->forPosts()->create([
            'name' => 'Notes',
            'slug' => 'notes',
        ]);
        $shared = Category::factory()->forBoth()->create([
            'name' => 'Amber',
            'slug' => 'amber',
        ]);

        $products = $this->getJson('/api/categories')->assertOk();
        $products->assertJsonPath('data.items.0.slug', 'amber');
        $products->assertJsonPath('data.items.1.slug', 'floral');
        $this->assertArrayHasKey('image', $products->json('data.items.0'));
        $products->assertJsonMissing(['slug' => 'notes']);

        $posts = $this->getJson('/api/blog-categories')->assertOk();
        $posts->assertJsonPath('data.items.0.slug', 'amber');
        $posts->assertJsonPath('data.items.1.slug', 'notes');
        $posts->assertJsonMissingPath('data.items.0.image');
        $posts->assertJsonMissing(['slug' => 'floral']);

        $this->assertNotSame($product->id, $post->id);
        $this->assertSame($shared->id, $products->json('data.items.0.id'));
        $this->assertSame($shared->id, $posts->json('data.items.0.id'));
    }

    public function test_category_lists_do_not_query_once_per_row(): void
    {
        Category::factory()->count(3)->create();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->getJson('/api/categories')->assertJsonCount(3, 'data.items');

        $categoryQueries = array_values(array_filter(
            DB::getQueryLog(),
            fn (array $query): bool => str_contains($query['query'], 'categories'),
        ));

        $this->assertCount(2, $categoryQueries);
    }

    public function test_tag_api_returns_tags_ordered_by_name(): void
    {
        Tag::factory()->create([
            'name' => 'Woody',
            'slug' => 'woody',
        ]);
        Tag::factory()->create([
            'name' => 'Citrus',
            'slug' => 'citrus',
        ]);

        $this->getJson('/api/tags')
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.name', 'Citrus')
            ->assertJsonPath('data.items.0.slug', 'citrus')
            ->assertJsonPath('data.items.1.name', 'Woody')
            ->assertJsonPath('data.items.1.slug', 'woody')
            ->assertJsonPath('data.page.total', 2)
            ->assertJsonMissingPath('data.items.0.created_at');
    }

    public function test_category_pages_stay_separate(): void
    {
        config(['catalog.list_per_page' => 1]);

        Category::factory()->create(['name' => 'Amber', 'slug' => 'amber']);
        Category::factory()->create(['name' => 'Musk', 'slug' => 'musk']);

        $first = $this->getJson('/api/categories?page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.slug', 'amber')
            ->assertJsonPath('data.page.current_page', 1)
            ->assertJsonPath('data.page.last_page', 2)
            ->assertJsonPath('data.page.per_page', 1)
            ->assertJsonPath('data.page.total', 2)
            ->assertJsonPath('links.prev', null);

        $this->assertNotNull($first->json('links.next'));
        $this->assertSame($first->json('links.next'), $first->json('next'));

        $this->getJson('/api/categories?page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.slug', 'musk')
            ->assertJsonPath('data.page.current_page', 2)
            ->assertJsonPath('next', null);
    }
}
