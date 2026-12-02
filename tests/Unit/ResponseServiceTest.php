<?php

namespace Tests\Unit;

use App\Http\Collections\Category\BlogCategoryCollection;
use App\Http\Collections\Category\CategoryCollection;
use App\Http\Collections\Tag\TagCollection;
use App\Models\Category;
use App\Models\Tag;
use App\Services\ResponseService;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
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

    public function test_paginated_keeps_the_collection_fields_and_page_links(): void
    {
        $category = new Category([
            'name' => 'Floral',
            'slug' => 'floral',
            'description' => 'Light florals',
            'image' => 'categories/floral.jpg',
        ]);
        $category->id = 7;

        $response = $this->http(app(ResponseService::class)->paginated(
            paginator: $this->page(collect([$category]), total: 3, perPage: 2, path: 'http://localhost/api/categories'),
            collection: CategoryCollection::class,
        ));

        $response->assertOk();
        $response->assertExactJson([
            'data' => [
                'items' => [(new CategoryCollection($category))->collect()],
                'page' => [
                    'current_page' => 1,
                    'last_page' => 2,
                    'per_page' => 2,
                    'total' => 3,
                ],
            ],
            'message' => null,
            'next' => 'http://localhost/api/categories?page=2',
            'errors' => null,
            'meta' => [],
            'links' => [
                'first' => 'http://localhost/api/categories?page=1',
                'last' => 'http://localhost/api/categories?page=2',
                'prev' => null,
                'next' => 'http://localhost/api/categories?page=2',
            ],
        ]);
        $this->assertStringContainsString('"meta":{}', $response->getContent());
        $this->assertSame(
            (new CategoryCollection($category))->collect(),
            $response->json('data.items.0'),
        );

        $post = new Category([
            'name' => 'Notes',
            'slug' => 'notes',
            'description' => 'Stories',
        ]);
        $post->id = 2;
        $posts = $this->http(app(ResponseService::class)->paginated(
            paginator: $this->page(collect([$post]), total: 1, perPage: 15, path: 'http://localhost/api/blog-categories'),
            collection: BlogCategoryCollection::class,
            message: 'Notes.',
        ));
        $posts->assertExactJson([
            'data' => [
                'items' => [(new BlogCategoryCollection($post))->collect()],
                'page' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => 15,
                    'total' => 1,
                ],
            ],
            'message' => 'Notes.',
            'next' => null,
            'errors' => null,
            'meta' => [],
            'links' => [
                'first' => 'http://localhost/api/blog-categories?page=1',
                'last' => 'http://localhost/api/blog-categories?page=1',
                'prev' => null,
                'next' => null,
            ],
        ]);
        $this->assertArrayNotHasKey('image', $posts->json('data.items.0'));

        $tag = new Tag(['name' => 'Woody', 'slug' => 'woody']);
        $tag->id = 4;
        $tags = $this->http(app(ResponseService::class)->paginated(
            paginator: $this->page(collect([$tag]), total: 1, perPage: 15, path: 'http://localhost/api/tags'),
            collection: TagCollection::class,
        ));
        $this->assertSame(
            ['id', 'name', 'slug'],
            array_keys((new TagCollection($tag))->collect()),
        );
        $this->assertSame(
            (new TagCollection($tag))->collect(),
            $tags->json('data.items.0'),
        );
    }

    public function test_an_empty_page_keeps_the_list_envelope(): void
    {
        $response = $this->http(app(ResponseService::class)->paginated(
            paginator: $this->page(collect(), total: 0, perPage: 15, path: 'http://localhost/api/categories'),
            collection: CategoryCollection::class,
        ));

        $response->assertOk()
            ->assertExactJson([
                'data' => [
                    'items' => [],
                    'page' => [
                        'current_page' => 1,
                        'last_page' => 1,
                        'per_page' => 15,
                        'total' => 0,
                    ],
                ],
                'message' => null,
                'next' => null,
                'errors' => null,
                'meta' => [],
                'links' => [
                    'first' => 'http://localhost/api/categories?page=1',
                    'last' => 'http://localhost/api/categories?page=1',
                    'prev' => null,
                    'next' => null,
                ],
            ]);
        $this->assertStringContainsString('"meta":{}', $response->getContent());
    }

    public function test_a_collection_must_return_an_array(): void
    {
        $collection = new class(null)
        {
            public function __construct(public mixed $model) {}

            public function collect(): string
            {
                return 'nope';
            }
        };

        $this->expectException(InvalidArgumentException::class);

        app(ResponseService::class)->paginated(
            paginator: $this->page(collect([(object) ['id' => 1]]), total: 1, perPage: 15, path: 'http://localhost/api/categories'),
            collection: $collection::class,
        );
    }

    /**
     * @param  Collection<int, mixed>  $items
     */
    private function page(
        Collection $items,
        int $total,
        int $perPage,
        string $path,
        int $current = 1,
    ): LengthAwarePaginator {
        return new LengthAwarePaginator($items, $total, $perPage, $current, [
            'path' => $path,
            'pageName' => 'page',
        ]);
    }

    private function http(mixed $response): TestResponse
    {
        return TestResponse::fromBaseResponse($response);
    }
}
