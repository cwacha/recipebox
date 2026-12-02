<?php

declare(strict_types=1);

namespace Tests;

use App\Application;
use App\Http\Request;
use App\Repository\JsonFileRecipeRepository;
use App\Validation\RecipeValidator;
use PHPUnit\Framework\TestCase;

final class RecipeApiTest extends TestCase
{
    private string $dir;
    private Application $app;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/recipes-test-' . bin2hex(random_bytes(4));
        $this->app = new Application(
            new JsonFileRecipeRepository($this->dir . '/recipes.json'),
            config: ['auth_enabled' => false, 'language' => 'en', 'import_max_json_mb' => 1],
        );
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        @rmdir($this->dir);
    }

    public function testCrudAndSearchLifecycle(): void
    {
        $pasta = $this->call('POST', '/api/recipes', $this->recipe('Tomato Pasta', ['400 g spaghetti', '1 tin tomatoes'], ['italian']));
        self::assertSame(201, $pasta['status']);
        $id = $pasta['json']['id'];

        $this->call('POST', '/api/recipes', $this->recipe('Pancakes', ['flour', 'milk'], ['breakfast'], 'Breakfast'));

        self::assertCount(2, $this->call('GET', '/api/recipes')['json']['recipes']);

        $byIngredient = $this->call('GET', '/api/recipes', query: ['q' => 'SPAGHETTI'])['json']['recipes'];
        self::assertSame([$id], array_column($byIngredient, 'id'));

        self::assertSame([], $this->call('GET', '/api/recipes', query: ['q' => 'pasta milk'])['json']['recipes']);
        self::assertSame(['Breakfast'], $this->call('GET', '/api/recipes', query: ['category' => 'breakfast'])['json']['categories']);

        $updated = $this->call('PUT', "/api/recipes/$id", $this->recipe('Tomato Penne', ['penne'], []));
        self::assertSame('Tomato Penne', $updated['json']['title']);
        self::assertSame($pasta['json']['created_at'], $updated['json']['created_at']);

        self::assertSame(204, $this->call('DELETE', "/api/recipes/$id")['status']);
        self::assertSame(404, $this->call('GET', "/api/recipes/$id")['status']);
        self::assertSame(404, $this->call('DELETE', "/api/recipes/$id")['status']);
    }

    public function testOriginUrlIsEditableExportedAndNotSearchable(): void
    {
        $created = $this->call('POST', '/api/recipes', $this->recipe('Tomato Soup', ['tomatoes'], []) + [
            'origin_url' => 'https://example.com/tomato-soup',
        ]);
        self::assertSame(201, $created['status']);
        self::assertSame('https://example.com/tomato-soup', $created['json']['origin_url']);
        $id = $created['json']['id'];

        $updated = $this->call('PUT', "/api/recipes/$id", $this->recipe('Tomato Soup', ['tomatoes'], []) + [
            'origin_url' => 'https://example.com/better-soup',
        ]);
        self::assertSame('https://example.com/better-soup', $updated['json']['origin_url']);

        $export = $this->call('GET', "/api/recipes/$id/export");
        self::assertSame('https://example.com/better-soup', $export['json']['origin_url']);

        self::assertSame([], $this->call('GET', '/api/recipes', query: ['q' => 'better-soup'])['json']['recipes']);
        self::assertSame([$id], array_column($this->call('GET', '/api/recipes', query: ['q' => 'tomato'])['json']['recipes'], 'id'));
    }

    public function testImportKeepsOriginUrlAndJsonExportKeepsMetadata(): void
    {
        $imported = $this->call('POST', '/api/recipes/import', $this->recipe('Imported', ['x'], []) + [
            'origin_url' => 'https://example.com/imported',
        ]);
        self::assertSame(201, $imported['status']);
        self::assertSame('https://example.com/imported', $imported['json']['recipes'][0]['origin_url']);

        $export = $this->call('GET', '/api/recipes/' . $imported['json']['recipes'][0]['id'] . '/export');
        self::assertSame('https://example.com/imported', $export['json']['origin_url']);
        self::assertArrayHasKey('created_by', $export['json']);
        self::assertArrayHasKey('updated_by', $export['json']);
        self::assertArrayHasKey('created_at', $export['json']);
        self::assertArrayHasKey('updated_at', $export['json']);
    }

    public function testImportIsAllOrNothing(): void
    {
        $bad = $this->call('POST', '/api/recipes/import', ['recipes' => [$this->recipe('Good', ['a'], []), ['title' => 'Bad']]]);
        self::assertSame(422, $bad['status']);
        self::assertArrayHasKey('recipe 2: cooking_time', $bad['json']['errors']);
        self::assertCount(0, $this->call('GET', '/api/recipes')['json']['recipes']);

        $ok = $this->call('POST', '/api/recipes/import', [$this->recipe('One', ['a'], []), $this->recipe('Two', ['b'], [])]);
        self::assertSame(2, $ok['json']['imported']);
        self::assertCount(2, $this->call('GET', '/api/recipes')['json']['recipes']);

        $single = $this->call('POST', '/api/recipes/import', $this->recipe('Single', ['c'], []));
        self::assertSame(1, $single['json']['imported']);
    }

    public function testJsonImportTruncatesTooManyTagsAndWarns(): void
    {
        $tags = array_map(static fn (int $i): string => 'tag' . $i, range(1, 14));

        $imported = $this->call('POST', '/api/recipes/import', $this->recipe('Many tags', ['salt'], $tags));

        self::assertSame(201, $imported['status']);
        self::assertCount(RecipeValidator::MAX_TAGS, $imported['json']['recipes'][0]['tags']);
        self::assertStringContainsString('only the first 12 tags were imported', $imported['json']['warnings'][0]);
    }

    public function testCreateAndEditRejectTooManyTags(): void
    {
        $tags = array_map(static fn (int $i): string => 'tag' . $i, range(1, 14));

        $created = $this->call('POST', '/api/recipes', $this->recipe('Many tags', ['salt'], $tags));
        self::assertSame(422, $created['status']);
        self::assertArrayHasKey('tags', $created['json']['errors']);

        $existing = $this->call('POST', '/api/recipes', $this->recipe('Few tags', ['salt'], ['quick']));
        $edited = $this->call('PUT', '/api/recipes/' . $existing['json']['id'], $this->recipe('Few tags', ['salt'], $tags));
        self::assertSame(422, $edited['status']);
        self::assertArrayHasKey('tags', $edited['json']['errors']);
    }

    public function testImportRejectsAnOversizedJsonBody(): void
    {
        $response = $this->call('POST', '/api/recipes/import', raw: str_repeat('x', 1024 * 1024 + 1));

        self::assertSame(413, $response['status']);
        self::assertArrayHasKey('error', $response['json']);
    }

    public function testValidationAndErrors(): void
    {
        $res = $this->call('POST', '/api/recipes', ['title' => '']);
        self::assertSame(422, $res['status']);
        self::assertArrayHasKey('title', $res['json']['errors']);

        self::assertSame(404, $this->call('GET', '/api/nope')['status']);
        self::assertSame(405, $this->call('PATCH', '/api/recipes')['status']);
        self::assertSame(400, $this->call('POST', '/api/recipes', raw: '{broken')['status']);
    }

    /**
     * @param  array<string, mixed>|null $body
     * @param  array<string, string>     $query
     * @return array{status: int, json: array<string, mixed>}
     */
    private function call(string $method, string $path, ?array $body = null, array $query = [], ?string $raw = null): array
    {
        $response = $this->app->handle(new Request($method, $path, '', $query, $raw ?? ($body === null ? '' : json_encode($body))));

        return ['status' => $response->status(), 'json' => json_decode($response->body(), true) ?? []];
    }

    /**
     * @param  list<string> $ingredients
     * @param  list<string> $tags
     * @return array<string, mixed>
     */
    private function recipe(string $title, array $ingredients, array $tags, string $category = ''): array
    {
        return [
            'title' => $title,
            'category' => $category,
            'cooking_time' => 20,
            'ingredients' => $ingredients,
            'steps' => ['Cook it.'],
            'tags' => $tags,
        ];
    }
}
