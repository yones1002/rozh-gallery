<?php

use App\Http\Controllers\Api\BlogCategoryController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\TagController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
Route::get('/blog-categories', [BlogCategoryController::class, 'index'])->name('blog-categories.index');
Route::get('/tags', [TagController::class, 'index'])->name('tags.index');
