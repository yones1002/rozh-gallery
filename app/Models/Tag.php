<?php

namespace App\Models;

use App\Models\Concerns\GeneratesSlug;
use App\Support\CatalogCache;
use Database\Factories\TagFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Tag extends Model
{
    /** @use HasFactory<TagFactory> */
    use GeneratesSlug, HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
    ];

    protected static function booted(): void
    {
        static::saved(function (): void {
            DB::afterCommit(fn () => CatalogCache::forget(CatalogCache::TAGS));
        });
        static::deleted(function (): void {
            DB::afterCommit(fn () => CatalogCache::forget(CatalogCache::TAGS));
        });
    }
}
