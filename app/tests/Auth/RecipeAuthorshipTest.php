<?php

declare(strict_types=1);

namespace Tests\Auth;

final class RecipeAuthorshipTest extends AuthWebTestCase
{
    public function testCreationAndEditingRecordTheAccountDisplayName(): void
    {
        $editor = $this->loggedIn('ed', 'editorpass1');
        $created = $editor->json('POST', '/api/recipes', $this->recipePayload('Edna Soup') + [
            'origin_url' => 'https://example.com/edna-soup',
        ]);
        self::assertSame(201, $created->status());
        $recipe = Browser::data($created);
        self::assertSame('Edna Editor', $recipe['created_by']);
        self::assertSame('Edna Editor', $recipe['updated_by']);
        self::assertSame('https://example.com/edna-soup', $recipe['origin_url']);

        $admin = $this->loggedIn('admin', 'adminpass1');
        $updated = $admin->json('PUT', '/api/recipes/' . $recipe['id'], $this->recipePayload('Edna Soup') + [
            'origin_url' => 'https://example.com/edna-soup-updated',
        ]);
        self::assertSame(200, $updated->status());
        $updatedRecipe = Browser::data($updated);
        self::assertSame('Edna Editor', $updatedRecipe['created_by'], 'the creator is kept');
        self::assertSame('Administrator', $updatedRecipe['updated_by'], 'the editor is the account that changed it');
        self::assertSame('https://example.com/edna-soup-updated', $updatedRecipe['origin_url']);

        self::assertSame([$recipe['id']], $this->searchIds($editor, 'Editor'), 'the creator name is searchable');
        self::assertSame([$recipe['id']], $this->searchIds($admin, 'Administrator'), 'the editor name is searchable');
        self::assertSame([], $this->searchIds($admin, 'edna-soup-updated'), 'the origin URL is not searchable');
    }

    public function testTheRecipePageShowsAuthorEditorAndOriginUrl(): void
    {
        $editor = $this->loggedIn('ed', 'editorpass1');
        $created = Browser::data($editor->json('POST', '/api/recipes', $this->recipePayload('Visible Soup') + [
            'origin_url' => 'https://example.com/visible-soup',
        ]));

        $body = $editor->get('/recipes/' . $created['slug'])->body();
        self::assertStringContainsString('Created by Edna Editor on', $body);
        self::assertStringContainsString('Last edited by Edna Editor on', $body);
        self::assertStringContainsString('href="https://example.com/visible-soup"', $body);
        self::assertStringContainsString('Original URL', $body);
    }

    /** @return list<string> */
    private function searchIds(Browser $browser, string $query): array
    {
        $response = $browser->get('/api/recipes', ['q' => $query]);

        return array_column(Browser::data($response)['recipes'], 'id');
    }
}
