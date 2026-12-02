<?php

namespace App\Http\Controllers\Api;

use App\Http\Collections\Category\CategoryCollection;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\ResponseService;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index(Request $request, ResponseService $responses): JsonResponse
    {
        $parameters = CatalogCache::pageParameters($request);

        $categories = Category::query()
            ->forProducts()
            ->active()
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(perPage: $parameters['per_page'], page: $parameters['page']);

        return $responses->paginated(
            paginator: $categories,
            collection: CategoryCollection::class,
        );
    }
}
