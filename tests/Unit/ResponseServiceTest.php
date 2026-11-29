<?php

namespace Tests\Unit;

use App\Services\ResponseService;
use Illuminate\Http\Response;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ResponseServiceTest extends TestCase
{
    public function test_success_uses_the_standard_envelope(): void
    {
        $response = $this->http(app(ResponseService::class)->success([
            ['id' => 1, 'name' => 'Floral'],
        ]));

        $response->assertOk();
        $response->assertExactJson([
            'data' => [
                ['id' => 1, 'name' => 'Floral'],
            ],
            'message' => null,
            'next' => null,
            'errors' => null,
            'meta' => [],
            'links' => [],
        ]);
        $this->assertStringContainsString('"meta":{}', $response->getContent());
        $this->assertStringContainsString('"links":{}', $response->getContent());
    }

    public function test_created_returns_http_201(): void
    {
        $response = $this->http(app(ResponseService::class)->created(['id' => 4], 'Created.'));

        $response->assertCreated();
        $response->assertJsonPath('data.id', 4);
        $response->assertJsonPath('message', 'Created.');
        $response->assertJsonPath('errors', null);
    }

    public function test_error_helpers_use_the_expected_status_codes(): void
    {
        $responses = app(ResponseService::class);

        $expected = [
            [$responses->badRequest(), Response::HTTP_BAD_REQUEST, 'Bad request.'],
            [$responses->unauthorized(), Response::HTTP_UNAUTHORIZED, 'Unauthenticated.'],
            [$responses->forbidden(), Response::HTTP_FORBIDDEN, 'Forbidden.'],
            [$responses->notFound(), Response::HTTP_NOT_FOUND, 'Not found.'],
            [$responses->conflict(), Response::HTTP_CONFLICT, 'Conflict.'],
            [$responses->tooManyRequests(), Response::HTTP_TOO_MANY_REQUESTS, 'Too many requests.'],
            [$responses->serverError(), Response::HTTP_INTERNAL_SERVER_ERROR, 'Server error.'],
        ];

        foreach ($expected as [$raw, $status, $message]) {
            $response = $this->http($raw);

            $response->assertStatus($status);
            $response->assertJsonPath('message', $message);
            $response->assertJsonPath('data', []);
            $response->assertJsonPath('errors', null);
        }
    }

    public function test_validation_error_returns_http_422(): void
    {
        $response = $this->http(app(ResponseService::class)->validationError([
            'name' => ['The name field is required.'],
        ]));

        $response->assertUnprocessable();
        $response->assertJsonPath('message', 'The given data was invalid.');
        $response->assertJsonPath('errors.name.0', 'The name field is required.');
        $response->assertJsonPath('data', []);
    }

    public function test_no_content_has_an_empty_body(): void
    {
        $response = app(ResponseService::class)->noContent();

        $this->assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        $this->assertSame('', $response->getContent());
    }

    private function http(mixed $response): TestResponse
    {
        return TestResponse::fromBaseResponse($response);
    }
}
