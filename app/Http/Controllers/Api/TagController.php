<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Tag\TagMiniResource;
use App\Models\Tag;
use App\Services\ResponseService;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TagController extends Controller
{
    public function index(Request $request, ResponseService $responses): JsonResponse
    {
        $tags = CatalogCache::remember(
            CatalogCache::key(CatalogCache::TAGS, $request->only(CatalogCache::TAG_QUERY)),
            function (): array {
                return TagMiniResource::collection(
                    Tag::query()
                        ->orderBy('name')
                        ->get(),
                )->resolve();
            },
        );

        return $responses->success($tags);
    }
}
