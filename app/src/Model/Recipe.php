<?php

declare(strict_types=1);

namespace App\Model;

use DateTimeImmutable;
use DateTimeInterface;
use JsonSerializable;

/**
 * A cooking recipe. All quantities are for a fixed number of servings (SERVINGS).
 */
final readonly class Recipe implements JsonSerializable
{
    public const SERVINGS = 4;

    /**
     * @param list<Ingredient> $ingredients
     * @param list<string>     $steps
     * @param list<string>     $tags
     */
    public function __construct(
        public string $id,
        public string $slug,
        public string $title,
        public string $description,
        public string $category,
        public string $originUrl,
        public ?string $image,
        public int $cookingTime,
        public array $ingredients,
        public array $steps,
        public array $tags,
        public string $createdBy,
        public string $updatedBy,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }

    /**
     * Builds a new recipe from already validated input (see RecipeValidator).
     * Timestamps from the input are kept when present, so an archive import can restore them.
     */
    public static function create(string $id, array $data): self
    {
        $now = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
        $createdAt = self::text($data['created_at'] ?? null);
        $updatedAt = self::text($data['updated_at'] ?? null);

        return self::fromArray([
            ...$data,
            'id' => $id,
            'created_at' => $createdAt !== '' ? $createdAt : $now,
            'updated_at' => $updatedAt !== '' ? $updatedAt : $now,
        ]);
    }

    /** Returns a copy with new content, keeping id, slug (stable URL), creation date and creator. */
    public function withData(array $data): self
    {
        return self::fromArray([
            ...$this->jsonSerialize(),
            ...$data,
            'id' => $this->id,
            'slug' => $this->slug,
            'created_at' => $this->createdAt,
            'updated_at' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
        ]);
    }

    /** Returns a copy with another picture; unlike withData() this does not count as an edit. */
    public function withImage(?string $image): self
    {
        return self::fromArray([...$this->jsonSerialize(), 'image' => $image]);
    }

    public function withSlug(string $slug): self
    {
        return self::fromArray([...$this->jsonSerialize(), 'slug' => $slug]);
    }

    /** An empty slug means "not assigned yet"; repositories assign one when saving. */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) $data['id'],
            slug: (string) ($data['slug'] ?? ''),
            title: (string) $data['title'],
            description: (string) ($data['description'] ?? ''),
            category: (string) ($data['category'] ?? ''),
            originUrl: self::text($data['origin_url'] ?? null),
            image: ($data['image'] ?? '') !== '' ? (string) $data['image'] : null,
            cookingTime: (int) $data['cooking_time'],
            ingredients: array_map(
                static fn (array|Ingredient $i): Ingredient => $i instanceof Ingredient ? $i : Ingredient::fromArray($i),
                array_values($data['ingredients'] ?? []),
            ),
            steps: array_map('strval', array_values($data['steps'] ?? [])),
            tags: array_map('strval', array_values($data['tags'] ?? [])),
            createdBy: self::text($data['created_by'] ?? null),
            updatedBy: self::text($data['updated_by'] ?? null),
            createdAt: self::text($data['created_at'] ?? null),
            updatedAt: self::text($data['updated_at'] ?? null),
        );
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'description' => $this->description,
            'category' => $this->category,
            'origin_url' => $this->originUrl,
            'image' => $this->image,
            'servings' => self::SERVINGS,
            'cooking_time' => $this->cookingTime,
            'ingredients' => $this->ingredients,
            'steps' => $this->steps,
            'tags' => $this->tags,
            'created_by' => $this->createdBy,
            'updated_by' => $this->updatedBy,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}
