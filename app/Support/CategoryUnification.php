<?php

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Moves blog categories into categories and adds the polymorphic link tables.
 * A failure leaves the source rows in place. Rollback refuses to drop relations
 * or a post category image that the old blog table cannot store.
 */
final class CategoryUnification
{
    public function up(): void
    {
        $this->addUsageColumn();
        $this->copyBlogCategories();
        $this->createRelationTables();
    }

    public function down(): void
    {
        $this->assertRollbackIsSafe();

        if (! Schema::hasColumn('categories', 'usage')) {
            $this->dropEmptyRelationTables();

            return;
        }

        $this->ensureBlogCategoriesTable();
        $this->movePostCategoriesBack();
        $this->dropUsageColumn();
        $this->dropEmptyRelationTables();
    }

    private function addUsageColumn(): void
    {
        if (! Schema::hasColumn('categories', 'usage')) {
            Schema::table('categories', function (Blueprint $table): void {
                $table->string('usage', 16)->default('product')->after('is_active');
                $table->index('usage', 'categories_usage_index');
            });
        } elseif (! $this->hasIndex('categories', 'categories_usage_index')) {
            Schema::table('categories', function (Blueprint $table): void {
                $table->index('usage', 'categories_usage_index');
            });
        }

        if (! $this->hasUsageCheck()) {
            DB::statement(
                "ALTER TABLE `categories` ADD CONSTRAINT `categories_usage_check` CHECK (`usage` IN ('product', 'post', 'both'))",
            );
        }
    }

    private function copyBlogCategories(): void
    {
        if (! Schema::hasTable('blog_categories')) {
            return;
        }

        $columns = Schema::getColumnListing('blog_categories');
        sort($columns);
        $expected = ['created_at', 'description', 'id', 'is_active', 'name', 'slug', 'updated_at'];

        if ($columns !== $expected) {
            throw new RuntimeException(
                'Refusing to migrate blog_categories because its columns are ['.implode(', ', $columns).'].',
            );
        }

        $productCount = DB::table('categories')->where('usage', 'product')->count();
        $tagCount = DB::table('tags')->count();
        $userCount = DB::table('users')->count();
        $blogs = DB::table('blog_categories')->orderBy('id')->get();

        DB::transaction(function () use ($blogs): void {
            foreach ($blogs as $blog) {
                $existing = DB::table('categories')->where('slug', $blog->slug)->first();

                if ($existing === null) {
                    DB::table('categories')->insert([
                        'name' => $blog->name,
                        'slug' => $blog->slug,
                        'description' => $blog->description,
                        'image' => null,
                        'is_active' => $blog->is_active,
                        'usage' => 'post',
                        'created_at' => $blog->created_at,
                        'updated_at' => $blog->updated_at,
                    ]);

                    continue;
                }

                if (! $this->isCopiedBlogCategory($existing, $blog)) {
                    throw new RuntimeException(
                        'Refusing to migrate blog category slug ['.$blog->slug.'] because categories already has a different row.',
                    );
                }
            }

            foreach ($blogs as $blog) {
                $copy = DB::table('categories')->where('slug', $blog->slug)->first();

                if ($copy === null || ! $this->isCopiedBlogCategory($copy, $blog)) {
                    throw new RuntimeException(
                        'Refusing to drop blog_categories because ['.$blog->slug.'] was not copied.',
                    );
                }
            }
        });

        if (DB::table('categories')->where('usage', 'product')->count() !== $productCount) {
            throw new RuntimeException('Refusing to drop blog_categories because product categories changed.');
        }

        if (DB::table('tags')->count() !== $tagCount || DB::table('users')->count() !== $userCount) {
            throw new RuntimeException('Refusing to drop blog_categories because unrelated tables changed.');
        }

        Schema::drop('blog_categories');
    }

    private function createRelationTables(): void
    {
        if (! Schema::hasTable('categorizables')) {
            Schema::create('categorizables', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
                $table->string('categorizable_type');
                $table->unsignedBigInteger('categorizable_id');
                $table->unique(
                    ['category_id', 'categorizable_type', 'categorizable_id'],
                    'categorizables_unique',
                );
                $table->index(
                    ['categorizable_type', 'categorizable_id'],
                    'categorizables_morph_index',
                );
            });
        }

        if (! Schema::hasTable('taggables')) {
            Schema::create('taggables', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();
                $table->string('taggable_type');
                $table->unsignedBigInteger('taggable_id');
                $table->unique(
                    ['tag_id', 'taggable_type', 'taggable_id'],
                    'taggables_unique',
                );
                $table->index(
                    ['taggable_type', 'taggable_id'],
                    'taggables_morph_index',
                );
            });
        }
    }

    private function assertRollbackIsSafe(): void
    {
        foreach (['categorizables', 'taggables'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException(
                    'Refusing to roll back category unification while '.$table.' has rows.',
                );
            }
        }

        if (! Schema::hasColumn('categories', 'usage')) {
            return;
        }

        $unexpected = DB::table('categories')
            ->whereNotIn('usage', ['product', 'post', 'both'])
            ->exists();

        if ($unexpected) {
            throw new RuntimeException(
                'Refusing to roll back category unification while usage has an unexpected value.',
            );
        }

        if (DB::table('categories')->where('usage', 'both')->exists()) {
            throw new RuntimeException(
                'Refusing to roll back category unification while a category is used by both catalogs.',
            );
        }

        if (DB::table('categories')->where('usage', 'post')->whereNotNull('image')->exists()) {
            throw new RuntimeException(
                'Refusing to roll back category unification while a post category has an image.',
            );
        }
    }

    private function ensureBlogCategoriesTable(): void
    {
        if (Schema::hasTable('blog_categories')) {
            return;
        }

        Schema::create('blog_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    private function movePostCategoriesBack(): void
    {
        $posts = DB::table('categories')->where('usage', 'post')->orderBy('id')->get();
        $productCount = DB::table('categories')->where('usage', 'product')->count();

        DB::transaction(function () use ($posts, $productCount): void {
            foreach ($posts as $post) {
                $existing = DB::table('blog_categories')->where('slug', $post->slug)->first();

                if ($existing === null) {
                    DB::table('blog_categories')->insert([
                        'name' => $post->name,
                        'slug' => $post->slug,
                        'description' => $post->description,
                        'is_active' => $post->is_active,
                        'created_at' => $post->created_at,
                        'updated_at' => $post->updated_at,
                    ]);

                    continue;
                }

                if (! $this->blogRowMatchesCategory($existing, $post)) {
                    throw new RuntimeException(
                        'Refusing to roll back category slug ['.$post->slug.'] because blog_categories already has a different row.',
                    );
                }
            }

            foreach ($posts as $post) {
                $copy = DB::table('blog_categories')->where('slug', $post->slug)->first();

                if ($copy === null || ! $this->blogRowMatchesCategory($copy, $post)) {
                    throw new RuntimeException(
                        'Refusing to remove post categories before blog_categories has a verified copy of ['.$post->slug.'].',
                    );
                }
            }

            if ($posts->isNotEmpty()) {
                DB::table('categories')
                    ->where('usage', 'post')
                    ->whereIn('slug', $posts->pluck('slug')->all())
                    ->delete();
            }

            if (DB::table('categories')->where('usage', 'product')->count() !== $productCount) {
                throw new RuntimeException(
                    'Refusing to roll back because product categories would change.',
                );
            }
        });
    }

    private function dropUsageColumn(): void
    {
        if ($this->hasUsageCheck()) {
            DB::statement('ALTER TABLE `categories` DROP CHECK `categories_usage_check`');
        }

        if (! Schema::hasColumn('categories', 'usage')) {
            return;
        }

        $dropIndex = $this->hasIndex('categories', 'categories_usage_index');

        Schema::table('categories', function (Blueprint $table) use ($dropIndex): void {
            if ($dropIndex) {
                $table->dropIndex('categories_usage_index');
            }

            $table->dropColumn('usage');
        });
    }

    private function dropEmptyRelationTables(): void
    {
        foreach (['categorizables', 'taggables'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            if (DB::table($table)->exists()) {
                throw new RuntimeException(
                    'Refusing to drop '.$table.' because it has rows.',
                );
            }

            Schema::drop($table);
        }
    }

    private function isCopiedBlogCategory(object $category, object $blog): bool
    {
        return $category->name === $blog->name
            && $category->slug === $blog->slug
            && $category->description === $blog->description
            && (int) $category->is_active === (int) $blog->is_active
            && ($category->image === null || $category->image === '')
            && $category->usage === 'post'
            && (string) $category->created_at === (string) $blog->created_at
            && (string) $category->updated_at === (string) $blog->updated_at;
    }

    private function blogRowMatchesCategory(object $blog, object $category): bool
    {
        return $blog->name === $category->name
            && $blog->slug === $category->slug
            && $blog->description === $category->description
            && (int) $blog->is_active === (int) $category->is_active
            && (string) $blog->created_at === (string) $category->created_at
            && (string) $blog->updated_at === (string) $category->updated_at;
    }

    private function hasUsageCheck(): bool
    {
        $row = DB::selectOne(
            'select CONSTRAINT_NAME from information_schema.TABLE_CONSTRAINTS where CONSTRAINT_SCHEMA = database() and TABLE_NAME = ? and CONSTRAINT_NAME = ?',
            ['categories', 'categories_usage_check'],
        );

        return $row !== null;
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
}
