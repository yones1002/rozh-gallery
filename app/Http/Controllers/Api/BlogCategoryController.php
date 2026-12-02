<?php

namespace App\Http\Controllers\Api;

use App\Http\Collections\Category\BlogCategoryCollection;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\ResponseService;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BlogCategoryController extends Controller
{
    public function index(Request $request, ResponseService $responses): JsonResponse
    {
        $parameters = CatalogCache::pageParameters($request);

        $categories = Category::query()
            ->forPosts()
            ->active()
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(perPage: $parameters['per_page'], page: $parameters['page']);

        return $responses->paginated(
            paginator: $categories,
            collection: BlogCategoryCollection::class,
        );
    }
}
