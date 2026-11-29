<?php

namespace App\Exceptions;

use App\Services\ResponseService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ApiExceptionResponse
{
    public function __construct(private readonly ResponseService $responses) {}

    public function __invoke(Throwable $exception, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        if ($exception instanceof ValidationException) {
            return $this->responses->validationError(
                $exception->errors(),
                $exception->getMessage(),
            );
        }

        if ($exception instanceof AuthenticationException) {
            return $this->responses->unauthorized('Unauthenticated.');
        }

        if ($exception instanceof HttpExceptionInterface) {
            return $this->fromHttpException($exception);
        }

        return $this->responses->serverError('Server error.');
    }

    private function fromHttpException(HttpExceptionInterface $exception): JsonResponse
    {
        $status = $exception->getStatusCode();

        if ($status >= 500) {
            Log::error($exception->getMessage(), ['exception' => $exception]);

            return $this->responses->serverError('Server error.');
        }

        return match ($status) {
            400 => $this->responses->badRequest('Bad request.'),
            401 => $this->responses->unauthorized('Unauthenticated.'),
            403 => $this->responses->forbidden('Forbidden.'),
            404 => $this->responses->notFound('Not found.'),
            409 => $this->responses->conflict('Conflict.'),
            422 => $this->responses->validationError([], 'The given data was invalid.'),
            429 => $this->responses->tooManyRequests('Too many requests.'),
            default => $this->responses->response(
                message: 'Request failed.',
                status: $status,
            ),
        };
    }
}
