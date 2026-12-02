<?php

use App\Http\Controllers\Api\BlogCategoryController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\TagController;
use App\Http\Middleware\CachePublicCatalog;
use App\Support\CatalogCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::middleware(CachePublicCatalog::class)->group(function (): void {
    Route::get('/categories', [CategoryController::class, 'index'])
        ->name('categories.index')
        ->defaults('catalogCache', CatalogCache::CATEGORIES);

    Route::get('/blog-categories', [BlogCategoryController::class, 'index'])
        ->name('blog-categories.index')
        ->defaults('catalogCache', CatalogCache::BLOG_CATEGORIES);

    Route::get('/tags', [TagController::class, 'index'])
        ->name('tags.index')
        ->defaults('catalogCache', CatalogCache::TAGS);
});
