<?php

namespace App\Http\Controllers\Api;

use App\Http\Collections\Tag\TagCollection;
use App\Http\Controllers\Controller;
use App\Models\Tag;
use App\Services\ResponseService;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TagController extends Controller
{
    public function index(Request $request, ResponseService $responses): JsonResponse
    {
        $parameters = CatalogCache::pageParameters($request);

        $tags = Tag::query()
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(perPage: $parameters['per_page'], page: $parameters['page']);

        return $responses->paginated(
            paginator: $tags,
            collection: TagCollection::class,
        );
    }
}
