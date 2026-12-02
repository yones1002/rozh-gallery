<?php

namespace Tests\Feature;

use App\Enums\CategoryUsage;
use App\Models\Category;
use App\Models\Tag;
use App\Models\User;
use App\Support\CategoryUnification;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class CatalogSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_tables_have_the_unified_shape(): void
    {
        $this->assertFalse(Schema::hasTable('blog_categories'));
        $this->assertTrue(Schema::hasColumns('categories', [
            'name',
            'slug',
            'description',
            'image',
            'is_active',
            'usage',
        ]));
        $this->assertTrue($this->hasIndex('categories', 'categories_usage_index'));
        $this->assertTrue($this->hasUnique('categorizables', 'categorizables_unique', [
            'category_id',
            'categorizable_type',
            'categorizable_id',
        ]));
        $this->assertTrue($this->hasIndex('categorizables', 'categorizables_morph_index'));
        $this->assertTrue($this->hasUnique('taggables', 'taggables_unique', [
            'tag_id',
            'taggable_type',
            'taggable_id',
        ]));
        $this->assertTrue($this->hasIndex('taggables', 'taggables_morph_index'));
    }

    public function test_relation_rows_are_unique_and_removed_with_the_parent_record(): void
    {
        $category = Category::factory()->create();
        $tag = Tag::factory()->create();

        DB::table('categorizables')->insert([
            'category_id' => $category->id,
            'categorizable_type' => 'product',
            'categorizable_id' => 15,
        ]);
        DB::table('taggables')->insert([
            'tag_id' => $tag->id,
            'taggable_type' => 'post',
            'taggable_id' => 8,
        ]);

        try {
            DB::table('categorizables')->insert([
                'category_id' => $category->id,
                'categorizable_type' => 'product',
                'categorizable_id' => 15,
            ]);
            $this->fail('A duplicate category relation was stored.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(1, DB::table('categorizables')->count());
        }

        $category->delete();
        $tag->delete();

        $this->assertSame(0, DB::table('categorizables')->count());
        $this->assertSame(0, DB::table('taggables')->count());
    }

    public function test_a_missing_category_cannot_own_a_relation(): void
    {
        $this->expectException(QueryException::class);

        DB::table('categorizables')->insert([
            'category_id' => 999999,
            'categorizable_type' => 'product',
            'categorizable_id' => 1,
        ]);
    }

    public function test_an_unknown_usage_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        DB::table('categories')->insert([
            'name' => 'Bad',
            'slug' => 'bad-usage',
            'is_active' => true,
            'usage' => 'article',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_rollback_stops_before_any_change_when_relations_exist(): void
    {
        $category = Category::factory()->create();

        DB::table('categorizables')->insert([
            'category_id' => $category->id,
            'categorizable_type' => 'product',
            'categorizable_id' => 15,
        ]);

        try {
            (new CategoryUnification)->down();
            $this->fail('Rollback changed the schema while relations existed.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('categorizables', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasTable('categorizables'));
        $this->assertFalse(Schema::hasTable('blog_categories'));
        $this->assertTrue(Schema::hasColumn('categories', 'usage'));
        $this->assertDatabaseHas('categorizables', [
            'category_id' => $category->id,
            'categorizable_id' => 15,
        ]);
        $this->assertModelExists($category);
    }

    public function test_rollback_stops_when_a_category_is_used_by_both_catalogs(): void
    {
        $category = Category::factory()->forBoth()->create(['slug' => 'shared']);

        try {
            (new CategoryUnification)->down();
            $this->fail('Rollback changed a category used by both catalogs.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('both', $exception->getMessage());
        }

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'slug' => 'shared',
            'usage' => CategoryUsage::Both->value,
        ]);
        $this->assertFalse(Schema::hasTable('blog_categories'));
    }

    public function test_rollback_stops_when_a_post_category_has_an_image(): void
    {
        $category = Category::factory()->forPosts()->create([
            'slug' => 'notes',
            'image' => 'categories/notes.png',
        ]);

        try {
            (new CategoryUnification)->down();
            $this->fail('Rollback removed a post category image.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('image', $exception->getMessage());
        }

        $this->assertSame('categories/notes.png', $category->fresh()->image);
        $this->assertFalse(Schema::hasTable('blog_categories'));
    }

    public function test_morph_map_does_not_change_sanctum_user_types(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('phone');

        $this->assertSame(User::class, $user->getMorphClass());
        $this->assertNotContains(User::class, Relation::morphMap());
        $this->assertSame(User::class, $token->accessToken->tokenable_type);
    }

    private function hasIndex(string $table, string $name): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if ($index['name'] === $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $columns
     */
    private function hasUnique(string $table, string $name, array $columns): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if ($index['name'] === $name && $index['unique'] === true && $index['columns'] === $columns) {
                return true;
            }
        }

        return false;
    }
}
