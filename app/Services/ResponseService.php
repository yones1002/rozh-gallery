<?php

namespace App\Services;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;
use stdClass;

final class ResponseService
{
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
        [$data, $resourceMeta, $resourceLinks] = $this->unwrap($data);

        if ($meta === []) {
            $meta = $resourceMeta;
        }

        if ($links === []) {
            $links = $resourceLinks;
        }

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
     * @return array{0: mixed, 1: array<string, mixed>, 2: array<string, mixed>}
     */
    private function unwrap(mixed $data): array
    {
        if (! $data instanceof JsonResource) {
            return [$data ?? [], [], []];
        }

        $payload = $data->response()->getData(true);
        $meta = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
        $links = is_array($payload['links'] ?? null) ? $payload['links'] : [];

        return [$payload['data'] ?? [], $meta, $links];
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function objectWhenEmpty(array $value): array|stdClass
    {
        return $value === [] ? new stdClass : $value;
    }
}
