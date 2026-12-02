<?php

namespace Tests\Feature;

use App\Http\Collections\Category\CategoryCollection;
use App\Models\Category;
use App\Services\ResponseService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class ApiResponseTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_single_resource_and_a_collection_use_the_envelope(): void
    {
        $category = Category::factory()->create([
            'name' => 'Floral',
            'slug' => 'floral',
            'description' => 'Light florals',
            'image' => 'categories/floral.jpg',
        ]);

        $detail = $this->http(app(ResponseService::class)->single(
            (new CategoryCollection($category))->collect(),
        ));

        $detail->assertOk()
            ->assertJsonPath('data.item.id', $category->id)
            ->assertJsonPath('data.item.name', 'Floral')
            ->assertJsonPath('data.item.slug', 'floral')
            ->assertJsonPath('data.item.description', 'Light florals')
            ->assertJsonPath('data.item.image', $category->imageUrl())
            ->assertJsonPath('message', null)
            ->assertJsonPath('errors', null)
            ->assertJsonMissingPath('data.item.is_active')
            ->assertJsonMissingPath('data.item.created_at');
        $this->assertStringContainsString('"meta":{}', $detail->getContent());

        $list = $this->http(app(ResponseService::class)->paginated(
            paginator: Category::query()->orderBy('name')->paginate(perPage: 15, page: 1),
            collection: CategoryCollection::class,
        ));

        $list->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.slug', 'floral')
            ->assertJsonPath('data.page.total', 1)
            ->assertJsonMissingPath('data.items.0.is_active')
            ->assertJsonMissingPath('data.categories');
        $this->assertStringContainsString('"meta":{}', $list->getContent());
    }

    public function test_a_paginated_collection_keeps_page_and_links(): void
    {
        Category::factory()->count(3)->create();

        $response = $this->http(app(ResponseService::class)->paginated(
            paginator: Category::query()->orderBy('id')->paginate(perPage: 2, page: 1),
            collection: CategoryCollection::class,
        ));

        $response->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.page.current_page', 1)
            ->assertJsonPath('data.page.per_page', 2)
            ->assertJsonPath('data.page.total', 3)
            ->assertJsonPath('data.page.last_page', 2)
            ->assertJsonPath('links.prev', null);

        $this->assertNotNull($response->json('links.first'));
        $this->assertNotNull($response->json('links.next'));
        $this->assertSame($response->json('links.next'), $response->json('next'));
    }

    public function test_api_exceptions_use_the_standard_envelope(): void
    {
        Route::get('/api/testing/validation', function (): void {
            throw ValidationException::withMessages([
                'name' => ['The name field is required.'],
            ]);
        });
        Route::get('/api/testing/missing', function (): void {
            throw (new ModelNotFoundException)->setModel(Category::class, [99]);
        });
        Route::get('/api/testing/forbidden', function (): void {
            throw new AuthorizationException('policy-internals');
        });
        Route::get('/api/testing/denied', function (): void {
            abort(403, 'policy-internals');
        });
        Route::get('/api/testing/missing-message', function (): void {
            abort(404, 'App\\Models\\Category');
        });
        Route::get('/api/testing/bad-request', fn () => abort(400));
        Route::get('/api/testing/conflict', fn () => abort(409));
        Route::get('/api/testing/throttle', fn () => abort(429));
        Route::get('/api/testing/boom', function (): void {
            throw new RuntimeException('leaked-secret');
        });
        Route::get('/api/testing/abort-500', function (): void {
            abort(500, 'internal-disk-path');
        });

        $logged = [];
        Log::listen(function (MessageLogged $event) use (&$logged): void {
            $logged[] = (string) $event->message;
        });

        $this->getJson('/api/testing/validation')
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'The name field is required.')
            ->assertJsonPath('data', []);

        $this->getJson('/api/testing/missing')
            ->assertNotFound()
            ->assertJsonPath('message', 'Not found.')
            ->assertDontSee('Category');

        $this->getJson('/api/testing/missing-message')
            ->assertNotFound()
            ->assertDontSee('App\\Models\\Category');

        $this->getJson('/api/testing/forbidden')
            ->assertForbidden()
            ->assertJsonPath('message', 'Forbidden.')
            ->assertDontSee('policy-internals');

        $this->getJson('/api/testing/denied')
            ->assertForbidden()
            ->assertJsonPath('message', 'Forbidden.')
            ->assertDontSee('policy-internals');

        $this->getJson('/api/testing/bad-request')
            ->assertStatus(400)
            ->assertJsonPath('message', 'Bad request.');

        $this->getJson('/api/testing/conflict')
            ->assertStatus(409)
            ->assertJsonPath('message', 'Conflict.');

        $this->getJson('/api/testing/throttle')
            ->assertStatus(429)
            ->assertJsonPath('message', 'Too many requests.');

        $this->getJson('/api/user')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.')
            ->assertJsonPath('data', [])
            ->assertJsonPath('errors', null);

        $this->get('/api/user')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.')
            ->assertJsonPath('data', [])
            ->assertJsonPath('errors', null);

        $this->getJson('/api/testing/boom')
            ->assertStatus(500)
            ->assertJsonPath('message', 'Server error.')
            ->assertDontSee('leaked-secret')
            ->assertDontSee('trace');

        $this->getJson('/api/testing/abort-500')
            ->assertStatus(500)
            ->assertJsonPath('message', 'Server error.')
            ->assertDontSee('internal-disk-path');

        $this->assertSame(1, $this->logCount($logged, 'leaked-secret'));
        $this->assertSame(1, $this->logCount($logged, 'internal-disk-path'));
    }

    public function test_web_and_filament_requests_keep_their_responses(): void
    {
        Route::get('/testing/web-invalid', function (): void {
            throw ValidationException::withMessages([
                'name' => ['The name field is required.'],
            ]);
        });

        $this->get('/testing/web-invalid')->assertRedirect();

        $this->getJson('/testing/web-invalid')
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'The name field is required.')
            ->assertJsonMissingPath('next');

        $this->assertHtml($this->get('/')->assertOk());

        $this->get('/admin/categories')->assertRedirect('/admin/login');
        $this->assertHtml($this->get('/admin/login')->assertOk());
    }

    private function http(mixed $response): TestResponse
    {
        return TestResponse::fromBaseResponse($response);
    }

    /**
     * @param  list<string>  $messages
     */
    private function logCount(array $messages, string $needle): int
    {
        return count(array_filter(
            $messages,
            fn (string $message): bool => str_contains($message, $needle),
        ));
    }

    private function assertHtml(TestResponse $response): void
    {
        $type = strtolower((string) $response->headers->get('content-type'));

        $this->assertStringStartsWith('text/html', $type);
        $this->assertStringNotContainsString('json', $type);
    }
}
