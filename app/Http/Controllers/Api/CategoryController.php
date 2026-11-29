<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Category\CategoryMiniResource;
use App\Models\Category;
use App\Services\ResponseService;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index(Request $request, ResponseService $responses): JsonResponse
    {
        $categories = CatalogCache::remember(
            CatalogCache::key(CatalogCache::CATEGORIES, $request->only(CatalogCache::CATEGORY_QUERY)),
            function (): array {
                return CategoryMiniResource::collection(
                    Category::query()
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->get(),
                )->resolve();
            },
        );

        return $responses->success($categories);
    }
}
