<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\HttpException;
use App\I18n\Translator;
use InvalidArgumentException;
use JsonException;
use Throwable;
use ZipArchive;

/**
 * Writes the export as a ZIP archive with the referenced pictures and reads such an archive for the import.
 * The archive contains recipes.json in the same shape the JSON import accepts, plus the local image files
 * below images/ and uploads/.
 */
final class RecipeArchive
{
    private const JSON_ENTRY = 'recipes.json';
    private const MAX_ENTRIES = 2000;

    public function __construct(
        private readonly ImageStorage $images,
        private readonly ?Translator $translator = null,
        private readonly int $maxJsonBytes = 10 * 1024 * 1024,
        private readonly int $maxImageBytes = 8 * 1024 * 1024,
        private readonly int $maxTotalBytes = 64 * 1024 * 1024,
        private readonly int $maxRecipes = 200,
    ) {
    }

    /**
     * @param  list<array<string, mixed>> $recipes the exported recipe objects
     * @return string path to a temporary ZIP file that the caller must stream and delete
     */
    public function write(array $recipes): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new HttpException(500, $this->t('archive.no_zip', fallback: 'The PHP zip extension is not installed.'));
        }

        $file = tempnam(sys_get_temp_dir(), 'recipebox-export-');
        if ($file === false) {
            throw new HttpException(500, $this->t('archive.export_file', fallback: 'Could not create the export file.'));
        }

        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($file);
            throw new HttpException(500, $this->t('archive.create', fallback: 'Could not create the ZIP archive.'));
        }

        try {
            if (!$zip->addFromString(
                self::JSON_ENTRY,
                json_encode(['recipes' => $recipes], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            )) {
                throw new HttpException(500, $this->t('archive.write_json', fallback: 'Could not write recipes.json into the ZIP archive.'));
            }

            $added = [];
            foreach ($recipes as $recipe) {
                $entry = $recipe['image'] ?? null;
                if (!is_string($entry) || $entry === '' || isset($added[$entry]) || ImageLocalizer::isRemote($entry)) {
                    continue;
                }

                $local = $this->localFile($entry);
                if ($local === null) {
                    continue;
                }
                if (!$zip->addFile($local, $entry)) {
                    throw new HttpException(500, $this->t('archive.add_image', fallback: 'Could not add an image to the ZIP archive.'));
                }
                $added[$entry] = true;
            }
        } catch (Throwable $e) {
            $zip->close();
            @unlink($file);
            throw $e;
        }

        if (!$zip->close()) {
            @unlink($file);
            throw new HttpException(500, $this->t('archive.finish', fallback: 'Could not finish the ZIP archive.'));
        }

        return $file;
    }

    /**
     * Reads recipes.json and stores the pictures it references, so the ordinary JSON import can attach them.
     *
     * @return array{recipes: list<mixed>, created: list<string>, warnings: list<string>}
     */
    public function read(string $file): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new HttpException(500, $this->t('archive.no_zip', fallback: 'The PHP zip extension is not installed.'));
        }

        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::RDONLY) !== true) {
            throw new HttpException(400, $this->t('archive.not_zip', fallback: 'The uploaded file is not a ZIP archive.'));
        }

        /** @var list<string> $created */
        $created = [];

        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                throw new HttpException(413, $this->t('archive.too_many', fallback: 'The archive contains too many files.'));
            }

            $stat = $zip->statName(self::JSON_ENTRY);
            if ($stat === false) {
                throw new HttpException(400, $this->t('archive.no_json', fallback: 'The archive does not contain a recipes.json file.'));
            }
            if ($this->maxJsonBytes > 0 && (int) ($stat['size'] ?? 0) > $this->maxJsonBytes) {
                throw new HttpException(413, $this->t('archive.json_too_large', fallback: 'The recipes.json file in the archive is too large.'));
            }

            $json = $this->readEntry($zip, self::JSON_ENTRY, $this->maxJsonBytes);
            if ($json === false) {
                throw new HttpException(400, $this->t('archive.json_unreadable', fallback: 'The recipes.json file in the archive could not be read.'));
            }
            if ($this->maxJsonBytes > 0 && strlen($json) > $this->maxJsonBytes) {
                throw new HttpException(413, $this->t('archive.json_too_large', fallback: 'The recipes.json file in the archive is too large.'));
            }

            try {
                $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new HttpException(400, $this->t('archive.json_invalid', fallback: 'The recipes.json file in the archive is not valid JSON.'));
            }
            if (!is_array($payload)) {
                throw new HttpException(400, $this->t('archive.json_empty', fallback: 'The recipes.json file in the archive does not contain recipes.'));
            }

            $recipes = $this->recipeList($payload);
            if ($this->maxRecipes > 0 && count($recipes) > $this->maxRecipes) {
                throw new HttpException(413, $this->t('import.too_many', ['max' => $this->maxRecipes], 'Too many recipes in one import (max ' . $this->maxRecipes . ').'));
            }

            $images = [];
            $warnings = [];
            $total = 0;

            foreach ($recipes as $index => &$recipe) {
                if (!is_array($recipe)) {
                    continue;
                }

                $entry = $recipe['image'] ?? null;
                if (!is_string($entry) || $entry === '' || ImageLocalizer::isRemote($entry) || !$this->isImageEntry($entry)) {
                    continue;
                }

                if (isset($images[$entry])) {
                    $recipe['image'] = $images[$entry];
                    continue;
                }

                // A path that is not in the archive stays untouched; the existing importer then warns about it.
                $stat = $zip->statName($entry);
                if ($stat === false) {
                    continue;
                }

                $size = (int) ($stat['size'] ?? 0);
                if ($this->maxImageBytes > 0 && $size > $this->maxImageBytes) {
                    $warnings[] = $this->t('archive.image_too_large', ['number' => $index + 1, 'image' => $entry, 'max' => $this->megabytes($this->maxImageBytes)], 'recipe ' . ($index + 1) . ': image "' . $entry . '" is larger than ' . $this->megabytes($this->maxImageBytes) . ' MB');
                    $recipe['image'] = '';
                    continue;
                }

                $bytes = $this->readEntry($zip, $entry, $this->maxImageBytes);
                if ($bytes === false) {
                    $warnings[] = $this->t('archive.image_unreadable', ['number' => $index + 1, 'image' => $entry], 'recipe ' . ($index + 1) . ': image "' . $entry . '" could not be read from the archive');
                    $recipe['image'] = '';
                    continue;
                }

                // The ZIP directory can lie about the uncompressed size; count the bytes that were actually read.
                $size = strlen($bytes);
                if ($this->maxImageBytes > 0 && $size > $this->maxImageBytes) {
                    $warnings[] = $this->t('archive.image_too_large', ['number' => $index + 1, 'image' => $entry, 'max' => $this->megabytes($this->maxImageBytes)], 'recipe ' . ($index + 1) . ': image "' . $entry . '" is larger than ' . $this->megabytes($this->maxImageBytes) . ' MB');
                    $recipe['image'] = '';
                    continue;
                }
                $total += $size;
                if ($this->maxTotalBytes > 0 && $total > $this->maxTotalBytes) {
                    throw new HttpException(413, $this->t('archive.pictures_too_large', fallback: 'The pictures in the archive are too large.'));
                }

                try {
                    $path = $this->images->storeImported($bytes);
                } catch (InvalidArgumentException $e) {
                    $warnings[] = $this->t('archive.image_unusable', ['number' => $index + 1, 'image' => $entry, 'error' => $e->getMessage()], 'recipe ' . ($index + 1) . ': image "' . $entry . '" could not be used: ' . $e->getMessage());
                    $recipe['image'] = '';
                    continue;
                }

                $images[$entry] = $path;
                $created[] = $path;
                $recipe['image'] = $path;
            }
            unset($recipe);

            return ['recipes' => $recipes, 'created' => $created, 'warnings' => $warnings];
        } catch (Throwable $e) {
            foreach (array_unique($created) as $path) {
                $this->images->remove($path);
            }
            throw $e;
        } finally {
            $zip->close();
        }
    }

    /** @param array<string, scalar|null> $params */
    private function t(string $key, array $params = [], ?string $fallback = null): string
    {
        return $this->translator?->t($key, $params, $fallback) ?? ($fallback ?? $key);
    }

    private function megabytes(int $bytes): int
    {
        return max(1, (int) ceil($bytes / 1048576));
    }

    /**
     * Reads one archive entry with a hard memory bound. A positive limit reads at most one byte
     * more than allowed, so the caller can detect an oversized entry without decompressing it all.
     *
     * @return string|false
     */
    private function readEntry(ZipArchive $zip, string $entry, int $maxBytes): string|false
    {
        $stream = $zip->getStream($entry);
        if ($stream === false) {
            return false;
        }

        try {
            $bytes = $maxBytes > 0
                ? stream_get_contents($stream, $maxBytes + 1)
                : stream_get_contents($stream);
        } finally {
            fclose($stream);
        }

        return $bytes;
    }

    /** @return list<mixed> */
    private function recipeList(array $payload): array
    {
        if (isset($payload['recipes']) && is_array($payload['recipes'])) {
            return array_values($payload['recipes']);
        }

        return array_is_list($payload) ? $payload : [$payload];
    }

    /** The image file for a local path, or null when it is missing, remote or outside public/. */
    private function localFile(string $entry): ?string
    {
        if (!$this->isImageEntry($entry)) {
            return null;
        }

        $root = realpath($this->images->publicDir());
        $file = realpath($this->images->publicDir() . '/' . $entry);
        if ($root === false || $file === false || !is_file($file)) {
            return null;
        }

        return str_starts_with($file, $root . DIRECTORY_SEPARATOR) ? $file : null;
    }

    /** Whether a name is a file below images/ or uploads/, without traversal or directory entries. */
    private function isImageEntry(string $entry): bool
    {
        if ($entry === '' || str_contains($entry, '\\') || str_ends_with($entry, '/') || in_array('..', explode('/', $entry), true)) {
            return false;
        }

        return preg_match('#^(?:images|uploads)/.+$#', $entry) === 1;
    }
}
