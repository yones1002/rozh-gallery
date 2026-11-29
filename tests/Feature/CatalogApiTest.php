<?php

namespace Tests\Feature;

use App\Models\BlogCategory;
use App\Models\Category;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id)
            ->assertJsonPath('data.0.name', 'Floral')
            ->assertJsonPath('data.0.slug', 'floral')
            ->assertJsonPath('data.0.description', 'Light florals')
            ->assertJsonPath('data.0.image', $active->imageUrl())
            ->assertJsonMissingPath('data.0.is_active')
            ->assertJsonMissingPath('data.0.created_at');

        $response->assertJsonMissing(['slug' => 'archived']);
    }

    public function test_blog_category_api_returns_only_active_categories(): void
    {
        $active = BlogCategory::factory()->create([
            'name' => 'Notes',
            'slug' => 'notes',
            'description' => 'Stories about scent',
            'is_active' => true,
        ]);
        BlogCategory::factory()->inactive()->create([
            'name' => 'Drafts',
            'slug' => 'drafts',
        ]);

        $this->getJson('/api/blog-categories')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id)
            ->assertJsonPath('data.0.name', 'Notes')
            ->assertJsonPath('data.0.slug', 'notes')
            ->assertJsonPath('data.0.description', 'Stories about scent')
            ->assertJsonMissingPath('data.0.is_active')
            ->assertJsonMissing(['slug' => 'drafts']);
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
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Citrus')
            ->assertJsonPath('data.0.slug', 'citrus')
            ->assertJsonPath('data.1.name', 'Woody')
            ->assertJsonPath('data.1.slug', 'woody')
            ->assertJsonMissingPath('data.0.created_at');
    }
}
