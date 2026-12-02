<?php

namespace App\Services;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;
use stdClass;

final class ResponseService
{
    public const ITEMS = 'items';

    public const ITEM = 'item';

    public const PAGE = 'page';

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>  $links
     */
    public function response(
        mixed $data = null,
        ?string $message = null,
        mixed $next = null,
        mixed $errors = null,
        int $status = 200,
        array $meta = [],
        array $links = [],
    ): JsonResponse {
        if ($next === null && array_key_exists('next', $links)) {
            $next = $links['next'];
        }

        return response()->json([
            'data' => $data ?? [],
            'message' => $message,
            'next' => $next,
            'errors' => $errors,
            'meta' => $this->objectWhenEmpty($meta),
            'links' => $this->objectWhenEmpty($links),
        ], $status);
    }

    public function success(mixed $data = null, ?string $message = null): JsonResponse
    {
        return $this->response($data, $message);
    }

    /**
     * Paginated list. The collection turns one model into an array.
     *
     * @param  class-string  $collection
     */
    public function paginated(LengthAwarePaginator $paginator, string $collection, ?string $message = null): JsonResponse
    {
        $items = [];

        foreach ($paginator->getCollection() as $model) {
            $items[] = $this->collectItem($model, $collection);
        }

        return $this->response(
            data: [
                self::ITEMS => $items,
                self::PAGE => $this->page($paginator),
            ],
            message: $message,
            next: $paginator->nextPageUrl(),
            links: [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
        );
    }

    /**
     * One object shape for every single-record response.
     *
     * @param  array<string, mixed>  $item
     */
    public function single(array $item, ?string $message = null): JsonResponse
    {
        return $this->response([
            self::ITEM => $item,
        ], $message);
    }

    /**
     * @param  class-string  $collection
     * @return array<string, mixed>
     */
    private function collectItem(mixed $model, string $collection): array
    {
        $instance = new $collection($model);
        $item = $instance->collect();

        if (! is_array($item)) {
            throw new InvalidArgumentException('A list collection must return an array.');
        }

        return $item;
    }

    /**
     * @return array{current_page: int, last_page: int, per_page: int, total: int}
     */
    private function page(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }

    public function created(mixed $data = null, ?string $message = null): JsonResponse
    {
        return $this->response($data, $message, status: Response::HTTP_CREATED);
    }

    public function badRequest(?string $message = null): JsonResponse
    {
        return $this->response(
            message: $message ?? 'Bad request.',
            status: Response::HTTP_BAD_REQUEST,
        );
    }

    public function unauthorized(?string $message = null): JsonResponse
    {
        return $this->response(
            message: $message ?? 'Unauthenticated.',
            status: Response::HTTP_UNAUTHORIZED,
        );
    }

    public function forbidden(?string $message = null): JsonResponse
    {
        return $this->response(
            message: $message ?? 'Forbidden.',
            status: Response::HTTP_FORBIDDEN,
        );
    }

    public function notFound(?string $message = null): JsonResponse
    {
        return $this->response(
            message: $message ?? 'Not found.',
            status: Response::HTTP_NOT_FOUND,
        );
    }

    public function conflict(?string $message = null): JsonResponse
    {
        return $this->response(
            message: $message ?? 'Conflict.',
            status: Response::HTTP_CONFLICT,
        );
    }

    /**
     * @param  array<string, mixed>  $errors
     */
    public function validationError(array $errors, ?string $message = null): JsonResponse
    {
        return $this->response(
            message: $message ?? 'The given data was invalid.',
            errors: $errors,
            status: Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }

    public function tooManyRequests(?string $message = null): JsonResponse
    {
        return $this->response(
            message: $message ?? 'Too many requests.',
            status: Response::HTTP_TOO_MANY_REQUESTS,
        );
    }

    public function serverError(?string $message = null): JsonResponse
    {
        return $this->response(
            message: $message ?? 'Server error.',
            status: Response::HTTP_INTERNAL_SERVER_ERROR,
        );
    }

    public function noContent(): Response
    {
        return response()->noContent();
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function objectWhenEmpty(array $value): array|stdClass
    {
        return $value === [] ? new stdClass : $value;
    }
}
