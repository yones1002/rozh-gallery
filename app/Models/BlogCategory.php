<?php

namespace App\Models;

use App\Models\Concerns\GeneratesSlug;
use App\Support\CatalogCache;
use Database\Factories\BlogCategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BlogCategory extends Model
{
    /** @use HasFactory<BlogCategoryFactory> */
    use GeneratesSlug, HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'description',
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
        static::saved(fn () => CatalogCache::forget(CatalogCache::BLOG_CATEGORIES));
        static::deleted(fn () => CatalogCache::forget(CatalogCache::BLOG_CATEGORIES));
    }
}
