<?php

namespace App\Models;

use App\Models\Concerns\GeneratesSlug;
use App\Support\CatalogCache;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use GeneratesSlug, HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'description',
        'image',
        'is_active',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Category $category): void {
            $image = $category->getAttribute('image');

            if ($image === null || $image === '') {
                $category->setAttribute('image', null);

                return;
            }

            if (! is_string($image) || ! self::isManagedImagePath($image)) {
                throw ValidationException::withMessages([
                    'image' => 'The image must be a file in the categories directory.',
                ]);
            }
        });

        static::updated(function (Category $category): void {
            $previous = $category->getOriginal('image');

            if (self::imagePathsMatch($previous, $category->getAttribute('image'))) {
                return;
            }

            self::deleteManagedImageIfUnreferenced(is_string($previous) ? $previous : null);
        });

        static::deleted(function (Category $category): void {
            $image = $category->getAttribute('image');

            self::deleteManagedImageIfUnreferenced(is_string($image) ? $image : null);
        });

        static::saved(fn () => CatalogCache::forget(CatalogCache::CATEGORIES));
        static::deleted(fn () => CatalogCache::forget(CatalogCache::CATEGORIES));
    }

    public function imageUrl(): ?string
    {
        $image = $this->image;

        if (! is_string($image) || ! self::isManagedImagePath($image)) {
            return null;
        }

        return Storage::disk('public')->url($image);
    }

    protected function discardUnsavedImageAfterFailedSave(): void
    {
        $original = $this->exists ? $this->getOriginal('image') : null;
        $incoming = $this->getAttribute('image');

        if (self::imagePathsMatch($original, $incoming)) {
            return;
        }

        self::deleteManagedImageIfUnreferenced(is_string($incoming) ? $incoming : null);
    }

    private static function deleteManagedImageIfUnreferenced(?string $path): void
    {
        if (! self::isManagedImagePath($path)) {
            return;
        }

        $stillUsed = static::query()->where('image', $path)->exists();

        if ($stillUsed) {
            return;
        }

        Storage::disk('public')->delete($path);
    }

    private static function isManagedImagePath(?string $path): bool
    {
        if (! is_string($path) || $path === '') {
            return false;
        }

        if (str_contains($path, "\0") || str_contains($path, '\\') || str_contains($path, '..')) {
            return false;
        }

        return preg_match('#^categories/[^/]+$#', $path) === 1;
    }

    private static function imagePathsMatch(mixed $left, mixed $right): bool
    {
        $normalize = static function (mixed $path): ?string {
            if (! is_string($path) || $path === '') {
                return null;
            }

            return $path;
        };

        return $normalize($left) === $normalize($right);
    }
}
