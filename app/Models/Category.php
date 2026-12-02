<?php

namespace App\Models;

use App\Enums\CategoryUsage;
use App\Models\Concerns\GeneratesSlug;
use App\Support\CatalogCache;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use GeneratesSlug, HasFactory;

    /**
     * New files whose database change can still roll back.
     *
     * The level is the transaction that currently owns the change. An inner
     * commit moves that level to the parent. A real commit drops the entry.
     * A rollback that undoes the change deletes the file when no category uses it.
     *
     * @var list<array{connection: string, level: int, path: string}>
     */
    private static array $imagesWaitingForRollback = [];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'description',
        'image',
        'is_active',
        'usage',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'usage' => 'product',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'usage' => CategoryUsage::class,
        ];
    }

    /**
     * @param  Builder<Category>  $query
     * @return Builder<Category>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Categories shown on the public product list.
     *
     * @param  Builder<Category>  $query
     * @return Builder<Category>
     */
    public function scopeForProducts(Builder $query): Builder
    {
        return $query->whereIn('usage', [CategoryUsage::Product, CategoryUsage::Both]);
    }

    /**
     * Categories shown on the public blog list.
     *
     * @param  Builder<Category>  $query
     * @return Builder<Category>
     */
    public function scopeForPosts(Builder $query): Builder
    {
        return $query->whereIn('usage', [CategoryUsage::Post, CategoryUsage::Both]);
    }

    protected static function booted(): void
    {
        self::$imagesWaitingForRollback = [];

        Event::listen(TransactionCommitted::class, function (TransactionCommitted $event): void {
            self::settleCommittedImages($event->connection);
        });
        Event::listen(TransactionRolledBack::class, function (TransactionRolledBack $event): void {
            self::discardRolledBackImages($event->connection);
        });

        static::saving(function (Category $category): void {
            $category->ensureManagedImage();
        });

        static::saved(function (Category $category): void {
            self::forgetCatalogsAfterCommit(
                self::catalogUsages($category->getOriginal('usage'), $category->usage),
            );
            self::replaceImageAfterCommit($category);
        });

        static::deleted(function (Category $category): void {
            $image = $category->getAttribute('image');
            $usages = self::catalogUsages($category->usage);
            $path = is_string($image) ? $image : null;

            DB::afterCommit(function () use ($usages, $path): void {
                foreach ($usages as $usage) {
                    self::forgetCatalog($usage);
                }

                self::deleteManagedImageIfUnreferenced($path);
            });
        });
    }

    private function ensureManagedImage(): void
    {
        $image = $this->getAttribute('image');

        if ($image === null || $image === '') {
            $this->setAttribute('image', null);

            return;
        }

        if (! is_string($image) || ! self::isManagedImagePath($image)) {
            throw ValidationException::withMessages([
                'image' => 'The image must be a file in the categories directory.',
            ]);
        }
    }

    private static function replaceImageAfterCommit(Category $category): void
    {
        $previous = $category->getOriginal('image');
        $incoming = $category->getAttribute('image');

        if (self::imagePathsMatch($previous, $incoming)) {
            return;
        }

        self::deleteImageAfterCommit(is_string($previous) ? $previous : null);
        self::deleteImageIfRolledBack(is_string($incoming) ? $incoming : null);
    }

    private static function deleteImageAfterCommit(?string $path): void
    {
        if (! self::isManagedImagePath($path)) {
            return;
        }

        DB::afterCommit(function () use ($path): void {
            self::deleteManagedImageIfUnreferenced($path);
        });
    }

    /**
     * A save outside a transaction is already durable, so the new file stays.
     * The testing transaction also counts as durable: its later rollback must
     * not remove a file the test successfully stored.
     */
    private static function deleteImageIfRolledBack(?string $path): void
    {
        if (! self::isManagedImagePath($path)) {
            return;
        }

        $level = DB::transactionLevel();

        if ($level === 0 || self::transactionIsDurable($level)) {
            return;
        }

        self::$imagesWaitingForRollback[] = [
            'connection' => DB::connection()->getName(),
            'level' => $level,
            'path' => $path,
        ];
    }

    private static function settleCommittedImages(Connection $connection): void
    {
        if (self::$imagesWaitingForRollback === []) {
            return;
        }

        $level = $connection->transactionLevel();
        $durable = $level === 0 || self::transactionIsDurable($level);
        $kept = [];

        foreach (self::$imagesWaitingForRollback as $pending) {
            if ($pending['connection'] !== $connection->getName() || $pending['level'] <= $level) {
                $kept[] = $pending;

                continue;
            }

            if (! $durable) {
                $pending['level'] = $level;
                $kept[] = $pending;
            }
        }

        self::$imagesWaitingForRollback = $kept;
    }

    private static function discardRolledBackImages(Connection $connection): void
    {
        if (self::$imagesWaitingForRollback === []) {
            return;
        }

        $level = $connection->transactionLevel();
        $kept = [];

        foreach (self::$imagesWaitingForRollback as $pending) {
            if ($pending['connection'] !== $connection->getName() || $pending['level'] <= $level) {
                $kept[] = $pending;

                continue;
            }

            self::deleteManagedImageIfUnreferenced($pending['path']);
        }

        self::$imagesWaitingForRollback = $kept;
    }

    private static function transactionIsDurable(int $level): bool
    {
        return app('db.transactions')->afterCommitCallbacksShouldBeExecuted($level);
    }

    /**
     * @return list<string>
     */
    private static function catalogUsages(mixed ...$usages): array
    {
        $values = [];

        foreach ($usages as $usage) {
            $value = $usage instanceof CategoryUsage ? $usage->value : $usage;

            if (is_string($value) && $value !== '') {
                $values[$value] = $value;
            }
        }

        return array_values($values);
    }

    /**
     * @param  list<string>  $usages
     */
    private static function forgetCatalogsAfterCommit(array $usages): void
    {
        if ($usages === []) {
            return;
        }

        DB::afterCommit(function () use ($usages): void {
            foreach ($usages as $usage) {
                self::forgetCatalog($usage);
            }
        });
    }

    private static function forgetCatalog(string $usage): void
    {
        if ($usage === CategoryUsage::Product->value || $usage === CategoryUsage::Both->value) {
            CatalogCache::forget(CatalogCache::CATEGORIES);
        }

        if ($usage === CategoryUsage::Post->value || $usage === CategoryUsage::Both->value) {
            CatalogCache::forget(CatalogCache::BLOG_CATEGORIES);
        }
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
