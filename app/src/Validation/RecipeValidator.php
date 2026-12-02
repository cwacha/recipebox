<?php

declare(strict_types=1);

namespace App\Validation;

use App\Exception\ValidationException;
use App\I18n\Translator;
use DateTimeImmutable;
use Throwable;

/**
 * Validates and normalises recipe input (from the editor form or from uploaded JSON).
 *
 * Lenient on input shape: ingredients may be plain strings or {quantity, name} objects,
 * tags may be an array or a comma separated string, steps may be strings or {text} objects.
 */
final class RecipeValidator
{
    public const MAX_TITLE = 150;
    public const MAX_TIME = 10080; // one week in minutes
    public const MAX_DESCRIPTION = 5000;
    public const MAX_CATEGORY = 50;
    public const MAX_URL = 2000;
    public const MAX_IMAGE = 2048;
    public const MAX_INGREDIENTS = 100;
    public const MAX_INGREDIENT_QUANTITY = 40;
    public const MAX_INGREDIENT_NAME = 150;
    public const MAX_STEPS = 100;
    public const MAX_STEP = 2000;
    public const MAX_TAGS = 12;
    public const MAX_TAG = 50;
    public const MAX_AUTHOR = 100;
    public const MAX_DATE = 40;

    public function __construct(private readonly ?Translator $translator = null)
    {
    }

    /**
     * @param  array<mixed> $input
     * @return array{title: string, description: string, category: string, origin_url: string, image: string, cooking_time: int, ingredients: list<array{quantity: string, name: string}>, steps: list<string>, tags: list<string>}
     * @throws ValidationException
     */
    public function validate(array $input, string $prefix = ''): array
    {
        $errors = [];

        $title = $this->text($input['title'] ?? '');
        if ($title === '') {
            $errors['title'] = $this->t('recipe.title_required', fallback: 'A title is required.');
        } elseif (mb_strlen($title) > self::MAX_TITLE) {
            $errors['title'] = $this->t('recipe.title_too_long', ['max' => self::MAX_TITLE], 'The title is too long (max ' . self::MAX_TITLE . ' characters).');
        }

        $timeRaw = $input['cooking_time'] ?? $input['cookingTime'] ?? null;
        $time = filter_var($timeRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_TIME]]);
        if ($time === false) {
            $errors['cooking_time'] = $this->t('recipe.cooking_time_invalid', fallback: 'Cooking time must be a whole number of minutes (1 or more).');
        }

        $description = $this->text($input['description'] ?? '');
        if (mb_strlen($description) > self::MAX_DESCRIPTION) {
            $errors['description'] = $this->t('recipe.description_too_long', ['max' => self::MAX_DESCRIPTION], 'The description is too long (max ' . self::MAX_DESCRIPTION . ' characters).');
        }

        $category = $this->text($input['category'] ?? '');
        if (mb_strlen($category) > self::MAX_CATEGORY) {
            $errors['category'] = $this->t('recipe.category_too_long', ['max' => self::MAX_CATEGORY], 'The category is too long (max ' . self::MAX_CATEGORY . ' characters).');
        }

        $image = $this->text($input['image'] ?? '');
        if (mb_strlen($image) > self::MAX_IMAGE) {
            $errors['image'] = $this->t('recipe.image_too_long', ['max' => self::MAX_IMAGE], 'The image address is too long (max ' . self::MAX_IMAGE . ' characters).');
        } elseif ($image !== '' && !$this->isAllowedImage($image)) {
            $errors['image'] = $this->t('recipe.image_invalid', fallback: 'Image must be an http(s) URL or a path to an uploaded image.');
        }

        $originUrl = $this->text($input['origin_url'] ?? $input['originUrl'] ?? '');
        if (mb_strlen($originUrl) > self::MAX_URL) {
            $errors['origin_url'] = $this->t('recipe.origin_url_too_long', ['max' => self::MAX_URL], 'The original URL is too long (max ' . self::MAX_URL . ' characters).');
        } elseif ($originUrl !== '' && !$this->isAllowedOriginUrl($originUrl)) {
            $errors['origin_url'] = $this->t('recipe.origin_url_invalid', fallback: 'Original URL must be a valid http(s) URL.');
        }

        $ingredients = [];
        $rawIngredients = $input['ingredients'] ?? [];
        if (!is_array($rawIngredients)) {
            $errors['ingredients'] = $this->t('recipe.ingredients_list', fallback: 'Ingredients must be a list.');
        } elseif (count($rawIngredients) > self::MAX_INGREDIENTS) {
            $errors['ingredients'] = $this->t('recipe.ingredients_too_many', ['max' => self::MAX_INGREDIENTS], 'Too many ingredients (max ' . self::MAX_INGREDIENTS . ').');
        } else {
            $number = 0;
            foreach ($rawIngredients as $raw) {
                ++$number;
                $ingredient = $this->ingredient($raw);
                if ($ingredient === null) {
                    continue;
                }
                if (mb_strlen($ingredient['quantity']) > self::MAX_INGREDIENT_QUANTITY) {
                    $errors['ingredients'] ??= $this->t('recipe.ingredient_quantity_too_long', ['number' => $number, 'max' => self::MAX_INGREDIENT_QUANTITY], 'Ingredient ' . $number . ': the amount is too long (max ' . self::MAX_INGREDIENT_QUANTITY . ' characters).');
                }
                if (mb_strlen($ingredient['name']) > self::MAX_INGREDIENT_NAME) {
                    $errors['ingredients'] ??= $this->t('recipe.ingredient_name_too_long', ['number' => $number, 'max' => self::MAX_INGREDIENT_NAME], 'Ingredient ' . $number . ': the name is too long (max ' . self::MAX_INGREDIENT_NAME . ' characters).');
                }
                $ingredients[] = $ingredient;
            }
            if ($ingredients === []) {
                $errors['ingredients'] = $this->t('recipe.ingredients_required', fallback: 'Add at least one ingredient.');
            }
        }

        $steps = [];
        $rawSteps = $input['steps'] ?? [];
        if (!is_array($rawSteps)) {
            $errors['steps'] = $this->t('recipe.steps_list', fallback: 'Steps must be a list.');
        } elseif (count($rawSteps) > self::MAX_STEPS) {
            $errors['steps'] = $this->t('recipe.steps_too_many', ['max' => self::MAX_STEPS], 'Too many preparation steps (max ' . self::MAX_STEPS . ').');
        } else {
            $number = 0;
            foreach ($rawSteps as $raw) {
                ++$number;
                $text = $this->text(is_array($raw) ? ($raw['text'] ?? '') : $raw);
                if ($text === '') {
                    continue;
                }
                if (mb_strlen($text) > self::MAX_STEP) {
                    $errors['steps'] ??= $this->t('recipe.step_too_long', ['number' => $number, 'max' => self::MAX_STEP], 'Step ' . $number . ' is too long (max ' . self::MAX_STEP . ' characters).');
                }
                $steps[] = $text;
            }
            if ($steps === []) {
                $errors['steps'] = $this->t('recipe.steps_required', fallback: 'Add at least one preparation step.');
            }
        }

        $tags = $this->normalizedTags($input['tags'] ?? []);
        if (count($tags) > self::MAX_TAGS) {
            $errors['tags'] = $this->t('recipe.tags_too_many', ['max' => self::MAX_TAGS], 'Too many tags (max ' . self::MAX_TAGS . ').');
        } else {
            foreach ($tags as $index => $tag) {
                if (mb_strlen($tag) > self::MAX_TAG) {
                    $number = $index + 1;
                    $errors['tags'] = $this->t('recipe.tag_too_long', ['number' => $number, 'max' => self::MAX_TAG], 'Tag ' . $number . ' is too long (max ' . self::MAX_TAG . ' characters).');
                    break;
                }
            }
        }

        if ($errors !== []) {
            $this->raise($errors, $prefix);
        }

        return [
            'title' => $title,
            'description' => $description,
            'category' => $category,
            'origin_url' => $originUrl,
            'image' => $image,
            'cooking_time' => $time,
            'ingredients' => $ingredients,
            'steps' => $steps,
            'tags' => $tags,
        ];
    }

    /**
     * Validates the metadata that a ZIP export may restore. Ordinary JSON imports do not use this:
     * their author and timestamps are assigned by the importing installation.
     *
     * @param  array<mixed> $input
     * @return array{created_by?: string, updated_by?: string, created_at?: string, updated_at?: string}
     * @throws ValidationException
     */
    public function metadata(array $input, string $prefix = ''): array
    {
        $errors = [];
        $metadata = [];

        foreach (['created_by', 'updated_by'] as $key) {
            $value = $this->text($input[$key] ?? '');
            if ($value === '') {
                continue;
            }
            if (mb_strlen($value) > self::MAX_AUTHOR) {
                $errors[$key] = $this->t('recipe.' . $key . '_too_long', ['max' => self::MAX_AUTHOR], 'The author name is too long (max ' . self::MAX_AUTHOR . ' characters).');
                continue;
            }
            $metadata[$key] = $value;
        }

        foreach (['created_at', 'updated_at'] as $key) {
            $value = $this->text($input[$key] ?? '');
            if ($value === '') {
                continue;
            }
            if (mb_strlen($value) > self::MAX_DATE || !$this->isIsoDate($value)) {
                $errors[$key] = $this->t('recipe.' . $key . '_invalid', fallback: 'The date is not valid.');
                continue;
            }
            $metadata[$key] = $value;
        }

        if ($errors !== []) {
            $this->raise($errors, $prefix);
        }

        return $metadata;
    }

    /**
     * Normalises a tag list without applying the count limit. Imports use this to truncate
     * old data before the ordinary validator sees it.
     *
     * @return list<string>
     */
    public function normalizedTags(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }
        if (!is_array($raw)) {
            return [];
        }

        $tags = [];
        $seen = [];
        foreach ($raw as $tag) {
            $tag = mb_strtolower($this->text($tag));
            if ($tag !== '' && !isset($seen[$tag])) {
                $seen[$tag] = true;
                $tags[] = $tag;
            }
        }

        return $tags;
    }

    /** @param array<string, scalar|null> $params */
    private function t(string $key, array $params = [], ?string $fallback = null): string
    {
        return $this->translator?->t($key, $params, $fallback) ?? ($fallback ?? $key);
    }

    /** @param array<string, string> $errors */
    private function raise(array $errors, string $prefix): never
    {
        throw new ValidationException($prefix === ''
            ? $errors
            : array_combine(array_map(fn (string $k): string => $prefix . $k, array_keys($errors)), $errors));
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** @return array{quantity: string, name: string}|null */
    private function ingredient(mixed $raw): ?array
    {
        if (is_array($raw)) {
            $name = $this->text($raw['name'] ?? $raw['item'] ?? '');
            $quantity = $this->text($raw['quantity'] ?? $raw['amount'] ?? '');
        } else {
            $name = $this->text($raw);
            $quantity = '';
        }

        return $name === '' ? null : ['quantity' => $quantity, 'name' => $name];
    }

    private function isIsoDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/', $value) !== 1) {
            return false;
        }

        try {
            new DateTimeImmutable($value);
        } catch (Throwable) {
            return false;
        }

        return true;
    }

    private function isAllowedImage(string $image): bool
    {
        if (preg_match('#^https?://[^\s]+$#i', $image) === 1) {
            return true;
        }

        // relative path inside the public directory, no traversal, no scheme
        return preg_match('#^(?!/)(?!.*\.\.)[\w\-./]+\.(?:jpe?g|png|webp|gif|avif)$#i', $image) === 1;
    }

    private function isAllowedOriginUrl(string $url): bool
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return mb_strlen($url) <= self::MAX_URL
            && filter_var($url, FILTER_VALIDATE_URL) !== false
            && in_array($scheme, ['http', 'https'], true)
            && preg_match('/[\x00-\x20]/', $url) !== 1;
    }
}
