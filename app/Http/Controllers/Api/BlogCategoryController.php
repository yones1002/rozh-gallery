<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BlogCategory\BlogCategoryMiniResource;
use App\Models\BlogCategory;
use App\Services\ResponseService;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BlogCategoryController extends Controller
{
    public function index(Request $request, ResponseService $responses): JsonResponse
    {
        $categories = CatalogCache::remember(
            CatalogCache::key(CatalogCache::BLOG_CATEGORIES, $request->only(CatalogCache::BLOG_CATEGORY_QUERY)),
            function (): array {
                return BlogCategoryMiniResource::collection(
                    BlogCategory::query()
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->get(),
                )->resolve();
            },
        );

        return $responses->success($categories);
    }
}
