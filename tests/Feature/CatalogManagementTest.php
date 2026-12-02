<?php

namespace Tests\Feature;

use App\Enums\CategoryUsage;
use App\Filament\Resources\CategoryResource\Pages\CreateCategory;
use App\Filament\Resources\CategoryResource\Pages\EditCategory;
use App\Filament\Resources\CategoryResource\Pages\ListCategories;
use App\Filament\Resources\TagResource\Pages\CreateTag;
use App\Filament\Resources\TagResource\Pages\EditTag;
use App\Models\Category;
use App\Models\Tag;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile as SymfonyUploadedFile;
use Tests\TestCase;

class CatalogManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_admin_can_create_a_product_category(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(CreateCategory::class)
            ->assertFormFieldExists('image')
            ->fillForm([
                'name' => 'Floral',
                'slug' => 'floral',
                'description' => 'Light florals',
                'usage' => CategoryUsage::Product->value,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('categories', [
            'name' => 'Floral',
            'slug' => 'floral',
            'description' => 'Light florals',
            'is_active' => true,
            'usage' => CategoryUsage::Product->value,
        ]);
    }

    public function test_admin_can_upload_a_product_category_image(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin());

        $image = UploadedFile::fake()->createWithContent(
            'amber.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='),
        );

        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'Amber',
                'slug' => 'amber',
                'is_active' => true,
                'image' => $image,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $category = Category::query()->where('slug', 'amber')->firstOrFail();

        $this->assertNotNull($category->image);
        Storage::disk('public')->assertExists($category->image);
        $this->assertStringStartsWith('categories/', $category->image);
    }

    public function test_product_category_slug_must_be_unique(): void
    {
        Category::factory()->create(['slug' => 'floral']);

        $this->actingAs($this->admin());

        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'Another floral',
                'slug' => 'floral',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['slug' => 'unique']);

        $this->assertSame(1, Category::query()->where('slug', 'floral')->count());
    }

    public function test_editing_a_product_category_keeps_its_own_slug(): void
    {
        $category = Category::factory()->create([
            'name' => 'Floral',
            'slug' => 'floral',
        ]);

        $this->actingAs($this->admin());

        Livewire::test(EditCategory::class, ['record' => $category->getKey()])
            ->fillForm([
                'name' => 'Floral updated',
                'slug' => 'floral',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Floral updated',
            'slug' => 'floral',
        ]);
    }

    public function test_admin_can_deactivate_and_delete_a_product_category(): void
    {
        $category = Category::factory()->create(['is_active' => true]);

        $this->actingAs($this->admin());

        Livewire::test(EditCategory::class, ['record' => $category->getKey()])
            ->fillForm([
                'is_active' => false,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($category->fresh()->is_active);

        Livewire::test(EditCategory::class, ['record' => $category->getKey()])
            ->callAction('delete');

        $this->assertModelMissing($category);
    }

    public function test_slug_is_generated_from_the_name_when_it_is_omitted(): void
    {
        $english = Category::query()->create([
            'name' => 'Rose Oud',
        ]);
        $persian = Category::query()->create([
            'name' => 'عطر مردانه',
            'usage' => CategoryUsage::Post,
        ]);
        $custom = Tag::query()->create([
            'name' => 'Citrus',
            'slug' => 'fresh-citrus',
        ]);

        $this->assertSame('rose-oud', $english->slug);
        $this->assertSame('عطر-مردانه', $persian->slug);
        $this->assertSame('fresh-citrus', $custom->slug);
    }

    public function test_admin_can_create_a_post_category(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'Notes',
                'slug' => 'notes',
                'description' => 'Stories about scent',
                'usage' => CategoryUsage::Post->value,
                'is_active' => false,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('categories', [
            'name' => 'Notes',
            'slug' => 'notes',
            'description' => 'Stories about scent',
            'usage' => CategoryUsage::Post->value,
            'is_active' => false,
        ]);
    }

    public function test_a_post_category_cannot_reuse_a_product_category_slug(): void
    {
        Category::factory()->create(['slug' => 'notes']);

        $this->actingAs($this->admin());

        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'More notes',
                'slug' => 'notes',
                'usage' => CategoryUsage::Post->value,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['slug' => 'unique']);
    }

    public function test_admin_can_create_a_tag(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(CreateTag::class)
            ->fillForm([
                'name' => 'Woody',
                'slug' => 'woody',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('tags', [
            'name' => 'Woody',
            'slug' => 'woody',
        ]);
    }

    public function test_tag_slug_must_be_unique(): void
    {
        Tag::factory()->create(['slug' => 'woody']);

        $this->actingAs($this->admin());

        Livewire::test(CreateTag::class)
            ->fillForm([
                'name' => 'Another woody',
                'slug' => 'woody',
            ])
            ->call('create')
            ->assertHasFormErrors(['slug' => 'unique']);
    }

    public function test_guest_cannot_open_catalog_management(): void
    {
        $this->get('/admin/categories')->assertRedirect('/admin/login');
        $this->get('/admin/blog-categories')->assertNotFound();
        $this->get('/admin/tags')->assertRedirect('/admin/login');
    }

    public function test_non_admin_cannot_open_catalog_management(): void
    {
        $user = User::factory()->create()->fresh();

        $this->assertFalse($user->is_admin);

        $this->actingAs($user)->get('/admin/categories')->assertForbidden();
        $this->actingAs($user)->get('/admin/blog-categories')->assertNotFound();
        $this->actingAs($user)->get('/admin/tags')->assertForbidden();
    }

    public function test_admin_can_open_catalog_lists(): void
    {
        $this->actingAs($this->admin());

        $this->get('/admin/categories')->assertOk();
        $this->get('/admin/blog-categories')->assertNotFound();
        $this->get('/admin/tags')->assertOk();
    }

    public function test_editing_cannot_take_another_records_slug(): void
    {
        $this->actingAs($this->admin());

        $category = Category::factory()->create(['slug' => 'woody']);
        Category::factory()->create(['slug' => 'floral']);

        Livewire::test(EditCategory::class, ['record' => $category->getKey()])
            ->fillForm(['slug' => 'Floral'])
            ->call('save')
            ->assertHasFormErrors(['slug' => 'unique']);

        $this->assertSame('woody', $category->fresh()->slug);

        $blogCategory = Category::factory()->forPosts()->create(['slug' => 'زنانه']);
        Category::factory()->forPosts()->create(['name' => 'مردانه', 'slug' => 'مردانه']);

        Livewire::test(EditCategory::class, ['record' => $blogCategory->getKey()])
            ->fillForm(['slug' => 'مردانه'])
            ->call('save')
            ->assertHasFormErrors(['slug' => 'unique']);

        $this->assertSame('زنانه', $blogCategory->fresh()->slug);

        $tag = Tag::factory()->create(['slug' => 'citrus']);
        Tag::factory()->create(['slug' => 'woody']);

        Livewire::test(EditTag::class, ['record' => $tag->getKey()])
            ->fillForm(['slug' => 'woody'])
            ->call('save')
            ->assertHasFormErrors(['slug' => 'unique']);

        $this->assertSame('citrus', $tag->fresh()->slug);
    }

    public function test_a_blank_slug_is_generated_from_the_name_without_blurring_the_name(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'Rose Oud',
                'slug' => '',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('categories', [
            'name' => 'Rose Oud',
            'slug' => 'rose-oud',
        ]);
    }

    public function test_a_manual_slug_is_normalized_and_not_rebuilt_from_the_name(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'Rose Oud',
                'slug' => 'Fresh-Citrus',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('categories', [
            'name' => 'Rose Oud',
            'slug' => 'fresh-citrus',
        ]);

        $category = Category::factory()->create([
            'name' => 'Floral',
            'slug' => 'floral',
        ]);

        Livewire::test(EditCategory::class, ['record' => $category->getKey()])
            ->fillForm([
                'name' => 'Rose Oud',
                'slug' => 'Floral',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Rose Oud',
            'slug' => 'floral',
        ]);
    }

    public function test_a_manual_slug_with_spaces_is_rejected(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'Rose Oud',
                'slug' => 'fresh citrus',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['slug' => 'regex']);

        $this->assertSame(0, Category::query()->count());
    }

    public function test_a_blank_slug_is_rejected_when_the_name_cannot_make_one(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => '!!!',
                'slug' => '',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['slug' => 'required']);

        $this->assertSame(0, Category::query()->count());
    }

    public function test_a_name_that_cannot_make_a_slug_is_rejected(): void
    {
        foreach ([Category::class, Tag::class] as $model) {
            try {
                $model::query()->create(['name' => '!!!']);
                $this->fail($model.' saved an empty slug.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('slug', $exception->errors());
            }

            $this->assertSame(0, $model::query()->count());
        }
    }

    public function test_a_database_slug_collision_becomes_a_validation_error(): void
    {
        foreach ([Category::class, Tag::class] as $model) {
            $model::factory()->create(['name' => 'Floral', 'slug' => 'floral']);

            try {
                $model::query()->create(['name' => 'Other', 'slug' => 'Floral']);
                $this->fail($model.' saved a duplicate slug.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('slug', $exception->errors());
            }

            $this->assertSame(1, $model::query()->count());
        }
    }

    public function test_a_duplicate_slug_from_the_database_is_a_form_validation_error(): void
    {
        Storage::fake('public');

        Category::creating(function (Category $category): void {
            if ($category->slug !== 'rose-oud') {
                return;
            }

            Category::query()->insert([
                'name' => 'Existing',
                'slug' => $category->slug,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        try {
            $this->actingAs($this->admin());

            Livewire::test(CreateCategory::class)
                ->fillForm([
                    'name' => 'Rose Oud',
                    'slug' => '',
                    'is_active' => true,
                    'image' => $this->uploadedImage('amber.png', $this->pngBytes()),
                ])
                ->call('create')
                ->assertHasFormErrors([
                    'slug' => __('validation.unique', ['attribute' => 'slug']),
                ]);

            $winner = Category::query()->first();

            $this->assertNotNull($winner);
            $this->assertSame(1, Category::query()->count());
            $this->assertSame('Existing', $winner->name);
            $this->assertSame('rose-oud', $winner->slug);
            $this->assertNull($winner->image);
            $this->assertSame([], Storage::disk('public')->allFiles('categories'));
        } finally {
            Category::flushEventListeners();
            Category::clearBootedModels();
        }
    }

    public function test_admin_can_upload_jpeg_and_webp_category_images(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin());

        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'Amber',
                'slug' => 'amber',
                'is_active' => true,
                'image' => $this->uploadedImage('amber.jpg', $this->jpegBytes()),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'Musk',
                'slug' => 'musk',
                'is_active' => true,
                'image' => $this->uploadedImage('musk.webp', $this->webpBytes()),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $jpeg = Category::query()->where('slug', 'amber')->firstOrFail();
        $webp = Category::query()->where('slug', 'musk')->firstOrFail();

        $this->assertStringStartsWith('categories/', $jpeg->image);
        Storage::disk('public')->assertExists($jpeg->image);

        $this->assertStringStartsWith('categories/', $webp->image);
        Storage::disk('public')->assertExists($webp->image);
    }

    public function test_svg_and_gif_category_images_are_rejected(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin());

        $rejected = [
            'mark.svg' => '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"></svg>',
            'mark.gif' => $this->gifBytes(),
        ];

        foreach ($rejected as $filename => $contents) {
            $component = Livewire::test(CreateCategory::class)
                ->fillForm([
                    'name' => 'Rejected',
                    'slug' => 'rejected',
                    'is_active' => true,
                    'image' => $this->uploadedImage($filename, $contents),
                ])
                ->call('create');

            $component->assertHasFormErrors(['image']);
            $this->assertStringContainsString(
                'image/jpeg, image/png, image/webp',
                implode(' ', $component->errors()->get('data.image')),
            );
        }

        $this->assertSame(0, Category::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles('categories'));
    }

    public function test_svg_and_gif_bytes_are_rejected_when_the_filename_claims_png(): void
    {
        $files = [
            '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"></svg>',
            $this->gifBytes(),
        ];

        foreach ($files as $contents) {
            $path = tempnam(sys_get_temp_dir(), 'img');
            file_put_contents($path, $contents);

            $upload = new SymfonyUploadedFile($path, 'photo.png', 'image/png', null, true);

            $validator = Validator::make(
                ['image' => $upload],
                ['image' => ['mimetypes:image/jpeg,image/png,image/webp']],
            );

            $this->assertTrue($validator->fails(), 'Disguised image ['.$upload->getMimeType().'] was accepted.');

            @unlink($path);
        }
    }

    public function test_replacing_a_category_image_deletes_only_the_old_file(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('categories/old.png', $this->pngBytes());

        $category = Category::factory()->create([
            'name' => 'Amber',
            'slug' => 'amber',
            'image' => 'categories/old.png',
        ]);

        $this->actingAs($this->admin());

        Livewire::test(EditCategory::class, ['record' => $category->getKey()])
            ->set('data.image', [])
            ->fillForm([
                'image' => $this->uploadedImage('next.png', $this->pngBytes()),
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $category->refresh();

        $this->assertNotSame('categories/old.png', $category->image);
        $this->assertStringStartsWith('categories/', $category->image);
        Storage::disk('public')->assertMissing('categories/old.png');
        Storage::disk('public')->assertExists($category->image);
    }

    public function test_clearing_a_category_image_deletes_the_old_file(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('categories/old.png', $this->pngBytes());

        $category = Category::factory()->create([
            'name' => 'Amber',
            'slug' => 'amber',
            'image' => 'categories/old.png',
        ]);

        $category->update(['image' => null]);

        $this->assertNull($category->fresh()->image);
        Storage::disk('public')->assertMissing('categories/old.png');

        Storage::disk('public')->put('categories/old.png', $this->pngBytes());
        $category->update(['image' => 'categories/old.png']);

        $this->actingAs($this->admin());

        Livewire::test(EditCategory::class, ['record' => $category->getKey()])
            ->fillForm([
                'image' => null,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($category->fresh()->image);
        Storage::disk('public')->assertMissing('categories/old.png');
    }

    public function test_deleting_a_category_deletes_its_image(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('categories/old.png', $this->pngBytes());

        $category = Category::factory()->create([
            'name' => 'Amber',
            'slug' => 'amber',
            'image' => 'categories/old.png',
        ]);

        $this->actingAs($this->admin());

        Livewire::test(EditCategory::class, ['record' => $category->getKey()])
            ->callAction('delete');

        $this->assertModelMissing($category);
        Storage::disk('public')->assertMissing('categories/old.png');
    }

    public function test_bulk_delete_removes_only_the_selected_category_images(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('categories/one.png', $this->pngBytes());
        Storage::disk('public')->put('categories/two.png', $this->pngBytes());
        Storage::disk('public')->put('categories/keep.png', $this->pngBytes());

        $first = Category::factory()->create(['slug' => 'one', 'image' => 'categories/one.png']);
        $second = Category::factory()->create(['slug' => 'two', 'image' => 'categories/two.png']);
        $kept = Category::factory()->create(['slug' => 'kept', 'image' => 'categories/keep.png']);

        $this->actingAs($this->admin());

        Livewire::test(ListCategories::class)
            ->callTableBulkAction('delete', [$first, $second]);

        $this->assertModelMissing($first);
        $this->assertModelMissing($second);
        $this->assertModelExists($kept);
        Storage::disk('public')->assertMissing('categories/one.png');
        Storage::disk('public')->assertMissing('categories/two.png');
        Storage::disk('public')->assertExists('categories/keep.png');
    }

    public function test_a_shared_category_image_is_kept_until_nothing_references_it(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('categories/shared.png', 'shared');

        $first = Category::factory()->create([
            'slug' => 'one',
            'image' => 'categories/shared.png',
        ]);
        $second = Category::factory()->create([
            'slug' => 'two',
            'image' => 'categories/shared.png',
        ]);

        $first->update(['image' => null]);

        Storage::disk('public')->assertExists('categories/shared.png');
        $this->assertNull($first->fresh()->image);

        $second->delete();

        Storage::disk('public')->assertMissing('categories/shared.png');
        $this->assertModelExists($first);
    }

    public function test_a_failed_category_save_deletes_the_new_image_and_keeps_the_old_one(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('categories/old.png', 'old');
        Storage::disk('public')->put('categories/new.png', 'new');

        $category = Category::factory()->create([
            'name' => 'Amber',
            'slug' => 'amber',
            'image' => 'categories/old.png',
        ]);
        Category::factory()->create([
            'name' => 'Taken',
            'slug' => 'taken',
        ]);

        try {
            $category->update([
                'slug' => 'taken',
                'image' => 'categories/new.png',
            ]);
            $this->fail('A duplicate slug was saved.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('slug', $exception->errors());
        }

        $category->refresh();

        $this->assertSame('amber', $category->slug);
        $this->assertSame('categories/old.png', $category->image);
        Storage::disk('public')->assertExists('categories/old.png');
        Storage::disk('public')->assertMissing('categories/new.png');
    }

    public function test_an_unmanaged_image_path_is_rejected_and_not_deleted(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('categories/keep.png', 'keep');
        Storage::disk('public')->put('secrets.txt', 'secret');

        $category = Category::factory()->create([
            'slug' => 'amber',
            'image' => 'categories/keep.png',
        ]);

        foreach (['secrets.txt', '../secrets.txt', 'categories/../secrets.txt'] as $path) {
            try {
                $category->update(['image' => $path]);
                $this->fail('Saved an unmanaged image path.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('image', $exception->errors());
            }
        }

        $category->refresh();

        $this->assertSame('categories/keep.png', $category->image);
        $this->assertNull((new Category(['image' => 'secrets.txt']))->imageUrl());
        Storage::disk('public')->assertExists('categories/keep.png');
        Storage::disk('public')->assertExists('secrets.txt');

        Category::query()->whereKey($category->id)->update(['image' => 'secrets.txt']);
        $category->refresh();
        $category->delete();

        Storage::disk('public')->assertExists('secrets.txt');
        Storage::disk('public')->assertExists('categories/keep.png');
    }

    public function test_a_rolled_back_image_change_keeps_the_old_file_and_drops_the_new_one(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('categories/old.png', 'old');
        Storage::disk('public')->put('categories/new.png', 'new');

        $category = Category::factory()->create([
            'slug' => 'amber',
            'image' => 'categories/old.png',
        ]);

        try {
            DB::transaction(function () use ($category): void {
                $category->update(['image' => 'categories/new.png']);

                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('rollback', $exception->getMessage());
        }

        $this->assertSame('categories/old.png', $category->fresh()->image);
        Storage::disk('public')->assertExists('categories/old.png');
        Storage::disk('public')->assertMissing('categories/new.png');
    }

    public function test_a_rolled_back_delete_keeps_the_image_file(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('categories/old.png', 'old');

        $category = Category::factory()->create([
            'slug' => 'amber',
            'image' => 'categories/old.png',
        ]);

        try {
            DB::transaction(function () use ($category): void {
                $category->delete();

                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('rollback', $exception->getMessage());
        }

        $this->assertModelExists($category);
        $this->assertSame('categories/old.png', Category::query()->findOrFail($category->getKey())->image);
        Storage::disk('public')->assertExists('categories/old.png');
    }

    public function test_an_inner_commit_then_outer_rollback_restores_the_old_image(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('categories/old.png', 'old');
        Storage::disk('public')->put('categories/new.png', 'new');

        $category = Category::factory()->create([
            'slug' => 'amber',
            'image' => 'categories/old.png',
        ]);

        try {
            DB::transaction(function () use ($category): void {
                DB::transaction(function () use ($category): void {
                    $category->update(['image' => 'categories/new.png']);
                });

                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('rollback', $exception->getMessage());
        }

        $this->assertSame('categories/old.png', $category->fresh()->image);
        Storage::disk('public')->assertExists('categories/old.png');
        Storage::disk('public')->assertMissing('categories/new.png');
    }

    public function test_a_sibling_rollback_keeps_a_new_image_owned_by_the_outer_transaction(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('categories/old.png', 'old');
        Storage::disk('public')->put('categories/new.png', 'new');

        $category = Category::factory()->create([
            'slug' => 'amber',
            'image' => 'categories/old.png',
        ]);

        DB::transaction(function () use ($category): void {
            DB::transaction(function () use ($category): void {
                $category->update(['image' => 'categories/new.png']);
            });

            try {
                DB::transaction(function (): void {
                    throw new RuntimeException('sibling');
                });
            } catch (RuntimeException $exception) {
                $this->assertSame('sibling', $exception->getMessage());
            }
        });

        $this->assertSame('categories/new.png', $category->fresh()->image);
        Storage::disk('public')->assertMissing('categories/old.png');
        Storage::disk('public')->assertExists('categories/new.png');
    }

    public function test_a_rolled_back_image_is_kept_when_another_category_uses_it(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('categories/old.png', 'old');
        Storage::disk('public')->put('categories/shared.png', 'shared');

        $category = Category::factory()->create([
            'slug' => 'amber',
            'image' => 'categories/old.png',
        ]);
        $other = Category::factory()->create([
            'slug' => 'other',
            'image' => 'categories/shared.png',
        ]);

        try {
            DB::transaction(function () use ($category): void {
                $category->update(['image' => 'categories/shared.png']);

                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('rollback', $exception->getMessage());
        }

        $this->assertSame('categories/old.png', $category->fresh()->image);
        $this->assertSame('categories/shared.png', $other->fresh()->image);
        Storage::disk('public')->assertExists('categories/old.png');
        Storage::disk('public')->assertExists('categories/shared.png');
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->is_admin = true;
        $admin->save();

        return $admin;
    }

    private function uploadedImage(string $name, string $contents): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    private function pngBytes(): string
    {
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    }

    private function jpegBytes(): string
    {
        return (string) base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=');
    }

    private function webpBytes(): string
    {
        return (string) base64_decode('UklGRiQAAABXRUJQVlA4IBgAAAAwAQCdASoBAAEAAwA0JaQAA3AA/vuUAAA=');
    }

    private function gifBytes(): string
    {
        return (string) base64_decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==');
    }
}
