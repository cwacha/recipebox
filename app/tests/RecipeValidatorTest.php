<?php

declare(strict_types=1);

namespace Tests;

use App\Exception\ValidationException;
use App\Validation\RecipeValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RecipeValidatorTest extends TestCase
{
    public function testNormalisesLenientInput(): void
    {
        $data = (new RecipeValidator())->validate([
            'title' => '  Soup ',
            'cookingTime' => '30',
            'ingredients' => ['2 carrots', ['amount' => '1 l', 'item' => 'water'], ['name' => ' ']],
            'steps' => ['Chop', ['text' => 'Boil'], ''],
            'tags' => 'Quick, quick , Vegan',
        ]);

        self::assertSame('Soup', $data['title']);
        self::assertSame(30, $data['cooking_time']);
        self::assertSame([['quantity' => '', 'name' => '2 carrots'], ['quantity' => '1 l', 'name' => 'water']], $data['ingredients']);
        self::assertSame(['Chop', 'Boil'], $data['steps']);
        self::assertSame(['quick', 'vegan'], $data['tags']);
    }

    public function testReportsAllMissingFields(): void
    {
        try {
            (new RecipeValidator())->validate(['title' => '', 'cooking_time' => 0]);
            self::fail('Expected ValidationException');
        } catch (ValidationException $e) {
            self::assertSame(['title', 'cooking_time', 'ingredients', 'steps'], array_keys($e->errors));
        }
    }

    #[DataProvider('badImages')]
    public function testRejectsUnsafeImagePaths(string $image): void
    {
        $this->expectException(ValidationException::class);
        (new RecipeValidator())->validate($this->minimal(['image' => $image]));
    }

    /** @return iterable<string, array{string}> */
    public static function badImages(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'traversal' => ['../../etc/passwd.png'];
        yield 'absolute' => ['/etc/passwd.png'];
        yield 'php file' => ['uploads/shell.php'];
    }

    public function testAcceptsUrlAndRelativeImages(): void
    {
        $v = new RecipeValidator();
        self::assertSame('https://x.test/a.jpg', $v->validate($this->minimal(['image' => 'https://x.test/a.jpg']))['image']);
        self::assertSame('uploads/ab12.png', $v->validate($this->minimal(['image' => 'uploads/ab12.png']))['image']);
    }

    public function testAcceptsOptionalOriginUrl(): void
    {
        $v = new RecipeValidator();
        self::assertSame('', $v->validate($this->minimal())['origin_url']);
        self::assertSame('https://x.test/recipe', $v->validate($this->minimal(['origin_url' => ' https://x.test/recipe ']))['origin_url']);
        self::assertSame('https://x.test/recipe', $v->validate($this->minimal(['originUrl' => 'https://x.test/recipe']))['origin_url']);
    }

    #[DataProvider('badOriginUrls')]
    public function testRejectsUnsafeOriginUrls(string $url): void
    {
        $this->expectException(ValidationException::class);
        (new RecipeValidator())->validate($this->minimal(['origin_url' => $url]));
    }

    #[DataProvider('overlongFields')]
    public function testRejectsOverlongFields(string $field, mixed $value, string $errorKey): void
    {
        try {
            (new RecipeValidator())->validate($this->minimal([$field => $value]));
            self::fail('Expected ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey($errorKey, $e->errors);
        }
    }

    /** @return iterable<string, array{string, mixed, string}> */
    public static function overlongFields(): iterable
    {
        yield 'description' => ['description', str_repeat('d', RecipeValidator::MAX_DESCRIPTION + 1), 'description'];
        yield 'category' => ['category', str_repeat('c', RecipeValidator::MAX_CATEGORY + 1), 'category'];
        yield 'image' => ['image', 'https://x.test/' . str_repeat('a', RecipeValidator::MAX_IMAGE) . '.png', 'image'];
        yield 'origin url' => ['origin_url', 'https://x.test/' . str_repeat('a', RecipeValidator::MAX_URL), 'origin_url'];
        yield 'ingredient amount' => ['ingredients', [['quantity' => str_repeat('q', RecipeValidator::MAX_INGREDIENT_QUANTITY + 1), 'name' => 'salt']], 'ingredients'];
        yield 'ingredient name' => ['ingredients', [['quantity' => '1', 'name' => str_repeat('n', RecipeValidator::MAX_INGREDIENT_NAME + 1)]], 'ingredients'];
        yield 'step' => ['steps', [str_repeat('s', RecipeValidator::MAX_STEP + 1)], 'steps'];
        yield 'tag' => ['tags', [str_repeat('t', RecipeValidator::MAX_TAG + 1)], 'tags'];
    }

    #[DataProvider('tooManyItems')]
    public function testRejectsTooManyItems(string $field, array $value, string $errorKey): void
    {
        try {
            (new RecipeValidator())->validate($this->minimal([$field => $value]));
            self::fail('Expected ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey($errorKey, $e->errors);
        }
    }

    /** @return iterable<string, array{string, list<string>, string}> */
    public static function tooManyItems(): iterable
    {
        yield 'ingredients' => ['ingredients', array_fill(0, RecipeValidator::MAX_INGREDIENTS + 1, 'salt'), 'ingredients'];
        yield 'steps' => ['steps', array_fill(0, RecipeValidator::MAX_STEPS + 1, 'Cook.'), 'steps'];
        yield 'tags' => ['tags', array_map(static fn (int $i): string => 'tag' . $i, range(1, RecipeValidator::MAX_TAGS + 1)), 'tags'];
    }

    public function testAcceptsValuesAtTheirLimits(): void
    {
        $data = (new RecipeValidator())->validate($this->minimal([
            'description' => str_repeat('d', RecipeValidator::MAX_DESCRIPTION),
            'category' => str_repeat('c', RecipeValidator::MAX_CATEGORY),
            'ingredients' => array_fill(0, RecipeValidator::MAX_INGREDIENTS, 'salt'),
            'steps' => array_fill(0, RecipeValidator::MAX_STEPS, 'Cook.'),
            'tags' => array_map(static fn (int $i): string => 'tag' . $i, range(1, RecipeValidator::MAX_TAGS)),
        ]));

        self::assertCount(RecipeValidator::MAX_INGREDIENTS, $data['ingredients']);
        self::assertCount(RecipeValidator::MAX_STEPS, $data['steps']);
        self::assertCount(RecipeValidator::MAX_TAGS, $data['tags']);
    }

    public function testMetadataIsValidated(): void
    {
        $validator = new RecipeValidator();

        self::assertSame([
            'created_by' => 'Ada Lovelace',
            'created_at' => '2020-01-02T03:04:05+00:00',
        ], $validator->metadata([
            'created_by' => 'Ada Lovelace',
            'created_at' => '2020-01-02T03:04:05+00:00',
        ]));

        try {
            $validator->metadata(['created_by' => str_repeat('a', RecipeValidator::MAX_AUTHOR + 1)]);
            self::fail('Expected ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('created_by', $e->errors);
        }

        try {
            $validator->metadata(['created_at' => 'yesterday']);
            self::fail('Expected ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('created_at', $e->errors);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function badOriginUrls(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'ftp' => ['ftp://example.com/recipe'];
        yield 'relative' => ['/recipes/soup'];
        yield 'space' => ['https://example.com/a recipe'];
        yield 'too long' => ['https://example.com/' . str_repeat('a', 2000)];
    }

    /** @return array<string, mixed> */
    private function minimal(array $override = []): array
    {
        return $override + [
            'title' => 'T',
            'cooking_time' => 5,
            'ingredients' => ['x'],
            'steps' => ['y'],
        ];
    }
}
