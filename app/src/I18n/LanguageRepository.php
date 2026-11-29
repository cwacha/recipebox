<?php

declare(strict_types=1);

namespace App\I18n;

use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Shipped languages (lang/<code>/lang.php) plus local changes (var/state/lang/<code>.php).
 *
 * The shipped folder belongs to the application and is replaced on upgrades. The translator only
 * writes differences to the local file, like config/config.php does for the configuration. A local
 * file that no longer differs from its shipped language is ignored and removed automatically.
 */
final class LanguageRepository
{
    public const CORE = 'en';
    private const META = '_meta';
    private const META_FIELDS = ['name', 'author', 'direction'];

    public function __construct(
        private readonly string $shippedDir = LANGDIR,
        private readonly string $localDir = LANGSTATE,
    ) {
    }

    /** @return list<string> */
    public function shippedCodes(): array
    {
        $codes = [];
        foreach (glob($this->shippedDir . '/*/lang.php') ?: [] as $file) {
            $code = LanguageCode::normalize(basename(dirname($file)));
            if ($code !== null) {
                $codes[] = $code;
            }
        }

        return $codes;
    }

    /** @return list<string> */
    public function localCodes(): array
    {
        $codes = [];
        foreach (glob($this->localDir . '/*.php') ?: [] as $file) {
            $code = LanguageCode::normalize(basename($file, '.php'));
            if ($code !== null) {
                $codes[] = $code;
            }
        }

        return $codes;
    }

    /** @return list<string> all available codes, with the core language first */
    public function codes(): array
    {
        $codes = array_values(array_unique([...$this->shippedCodes(), ...$this->localCodes()]));
        usort($codes, static fn (string $a, string $b): int => $a === self::CORE ? -1 : ($b === self::CORE ? 1 : strcmp($a, $b)));

        return $codes;
    }

    public function exists(string $code): bool
    {
        $code = LanguageCode::normalize($code);

        return $code !== null && (is_file($this->shippedFile($code)) || is_file($this->localFile($code)));
    }

    public function isShipped(string $code): bool
    {
        $code = LanguageCode::normalize($code);

        return $code !== null && is_file($this->shippedFile($code));
    }

    public function hasLocal(string $code): bool
    {
        $code = LanguageCode::normalize($code);

        return $code !== null && is_file($this->localFile($code));
    }

    public function shippedFile(string $code): string
    {
        return $this->shippedDir . '/' . $code . '/lang.php';
    }

    public function localFile(string $code): string
    {
        return $this->localDir . '/' . $code . '.php';
    }

    /** @return array<string, mixed> */
    public function shippedData(string $code): array
    {
        $code = LanguageCode::normalize($code);

        return $code === null ? [] : $this->read($this->shippedFile($code));
    }

    /** @return array<string, mixed> */
    public function localData(string $code): array
    {
        $code = LanguageCode::normalize($code);

        return $code === null ? [] : $this->read($this->localFile($code));
    }

    /** @return array<string, string> the shipped values without the metadata */
    public function shippedStrings(string $code): array
    {
        return $this->values($this->shippedData($code));
    }

    /** @return array<string, string> the local values without the metadata */
    public function localStrings(string $code): array
    {
        return $this->values($this->localData($code));
    }

    /** @return array<string, string> shipped values overlaid with the local values */
    public function strings(string $code): array
    {
        $code = LanguageCode::normalize($code);
        if ($code === null) {
            return [];
        }

        return array_replace($this->shippedStrings($code), $this->localStrings($code));
    }

    /** @return array<string, string> the merged core language, which defines every available key */
    public function sourceStrings(): array
    {
        return $this->strings(self::CORE);
    }

    public function total(): int
    {
        return count($this->sourceStrings());
    }

    /** @return array<string, string> */
    public function shippedMeta(string $code): array
    {
        return $this->metadata($this->shippedData($code));
    }

    /** @return array<string, string> */
    public function localMeta(string $code): array
    {
        return $this->metadata($this->localData($code));
    }

    /** @return array<string, string> */
    public function meta(string $code): array
    {
        $code = LanguageCode::normalize($code);
        if ($code === null) {
            return $this->normalizeMeta([]);
        }

        $meta = $this->shippedMeta($code);
        $localData = $this->localData($code);
        $local = is_array($localData[self::META] ?? null) ? $localData[self::META] : [];
        foreach (self::META_FIELDS as $field) {
            if (array_key_exists($field, $local)) {
                $meta[$field] = trim((string) $local[$field]);
            }
        }

        return $this->normalizeMeta($meta);
    }

    /**
     * The language itself, then English. A variant does not inherit from its base language.
     *
     * @return list<string>
     */
    public function chain(string $code): array
    {
        $code = LanguageCode::normalize($code) ?? self::CORE;
        if (!$this->exists($code) || $code === self::CORE) {
            return [self::CORE];
        }

        return [$code, self::CORE];
    }

    /** @return list<Language> */
    public function all(): array
    {
        return array_map($this->summary(...), $this->codes());
    }

    public function summary(string $code): Language
    {
        $code = LanguageCode::normalize($code) ?? self::CORE;
        $source = $this->sourceStrings();
        $own = $this->strings($code);
        $translated = 0;

        foreach (array_keys($source) as $key) {
            if (trim($own[$key] ?? '') !== '') {
                ++$translated;
            }
        }

        $meta = $this->meta($code);
        $shipped = $this->isShipped($code);
        $localOnly = !$shipped && $this->hasLocal($code);

        return new Language(
            code: $code,
            name: $meta['name'] !== '' ? $meta['name'] : $code,
            author: $meta['author'],
            direction: $meta['direction'] === 'rtl' ? 'rtl' : 'ltr',
            translated: $translated,
            total: count($source),
            shipped: $shipped,
            localOnly: $localOnly,
            localEdits: $this->localDiffCount($code),
        );
    }

    /** @return array<string, string> code => "Name (code)" for the configuration select */
    public function choices(): array
    {
        $choices = [];
        foreach ($this->all() as $language) {
            $choices[$language->code] = $language->label() . ' (' . $language->code . ')';
        }

        return $choices;
    }

    /** Creates a local-only language. A shipped language cannot be created again. */
    public function create(string $code, array $meta, ?string $editedBy = null): void
    {
        $code = LanguageCode::normalize($code) ?? throw new InvalidArgumentException('Invalid language code.');
        if ($this->exists($code)) {
            throw new InvalidArgumentException('This language already exists.');
        }

        $meta = $this->normalizeMeta($meta);
        if ($meta['name'] === '') {
            throw new InvalidArgumentException('A language needs a name.');
        }
        if (!mb_check_encoding($meta['name'] . $meta['author'], 'UTF-8')) {
            throw new InvalidArgumentException('Language metadata must be valid UTF-8.');
        }

        $this->writeLocal($code, $this->withEditor(['_meta' => $meta], $editedBy));
    }

    /**
     * Saves the submitted values as local differences from the shipped language. For a local-only
     * language every value is a local value. When nothing differs from the shipped file, the local
     * file is removed again.
     *
     * @param array<string, mixed> $meta
     * @param array<string, mixed> $strings
     */
    public function save(string $code, array $meta, array $strings, ?string $editedBy = null): void
    {
        $code = LanguageCode::normalize($code) ?? throw new InvalidArgumentException('Invalid language code.');
        if (!$this->exists($code)) {
            throw new InvalidArgumentException('This language does not exist.');
        }

        $shippedStrings = $this->shippedStrings($code);
        $shippedMeta = $this->shippedMeta($code);
        $sourceKeys = array_keys($this->sourceStrings());
        $local = [];
        $meta = $this->normalizeMeta($meta);
        if (!mb_check_encoding($meta['name'] . $meta['author'], 'UTF-8')) {
            throw new InvalidArgumentException('Language metadata must be valid UTF-8.');
        }

        foreach ($sourceKeys as $key) {
            $value = $strings[$key] ?? '';
            $value = is_scalar($value) ? (string) $value : '';
            if (!mb_check_encoding($value, 'UTF-8')) {
                throw new InvalidArgumentException('Translations must be valid UTF-8.');
            }
            if (trim($value) === '') {
                continue;
            }
            if (($shippedStrings[$key] ?? null) === $value) {
                continue;
            }
            $local[$key] = $value;
        }

        $localMeta = [];
        foreach (self::META_FIELDS as $field) {
            if ($this->isShipped($code) && ($shippedMeta[$field] ?? '') === $meta[$field]) {
                continue;
            }
            $localMeta[$field] = $meta[$field];
        }

        if ($local === [] && $localMeta === [] && $this->isShipped($code)) {
            $this->deleteLocal($code);

            return;
        }

        $this->writeLocal($code, $this->withEditor(['_meta' => $localMeta] + $local, $editedBy));
    }

    /** Removes the local changes. A shipped language reverts to its shipped state; a local-only language disappears. */
    public function discard(string $code): void
    {
        $code = LanguageCode::normalize($code) ?? throw new InvalidArgumentException('Invalid language code.');
        $this->deleteLocal($code);
    }

    public function hasLocalEdits(string $code): bool
    {
        return $this->localDiffCount($code) > 0;
    }

    /** Number of locally changed strings and metadata fields. */
    public function localDiffCount(string $code): int
    {
        $code = LanguageCode::normalize($code);
        if ($code === null || !$this->hasLocal($code)) {
            return 0;
        }

        $local = $this->localStrings($code);
        $shipped = $this->shippedStrings($code);
        $source = $this->sourceStrings();
        $count = 0;
        foreach ($local as $key => $value) {
            // Ignore keys that were removed from the English source.
            if (!array_key_exists($key, $source)) {
                continue;
            }
            if (($shipped[$key] ?? null) !== $value) {
                ++$count;
            }
        }

        if (!$this->isShipped($code)) {
            return $count;
        }

        $localData = $this->localData($code);
        $localMeta = is_array($localData[self::META] ?? null) ? $localData[self::META] : [];
        $shippedMeta = $this->shippedMeta($code);
        foreach (self::META_FIELDS as $field) {
            if (array_key_exists($field, $localMeta) && ($shippedMeta[$field] ?? '') !== trim((string) $localMeta[$field])) {
                ++$count;
            }
        }

        return $count;
    }

    /** A complete language file for the developer, including local changes. */
    public function export(string $code): string
    {
        $code = LanguageCode::normalize($code) ?? throw new InvalidArgumentException('Invalid language code.');
        $own = $this->strings($code);
        $values = [];

        // Follow the English source order and ignore obsolete keys that are no longer in the source.
        foreach ($this->sourceStrings() as $key => $english) {
            if (array_key_exists($key, $own)) {
                $values[$key] = $own[$key];
            }
        }

        $data = ['_meta' => $this->meta($code)] + $values;

        return $this->exportArray($code, $data);
    }

    /**
     * Keys without a translation in this language, with the English original as the value.
     *
     * @return array<string, string>
     */
    public function untranslated(string $code): array
    {
        $code = LanguageCode::normalize($code) ?? throw new InvalidArgumentException('Invalid language code.');
        $own = $this->strings($code);
        $missing = [];

        foreach ($this->sourceStrings() as $key => $english) {
            if (trim($own[$key] ?? '') === '') {
                $missing[$key] = $english;
            }
        }

        return $missing;
    }

    /** A PHP file with only the untranslated keys and their English originals. */
    public function exportUntranslated(string $code): string
    {
        $code = LanguageCode::normalize($code) ?? throw new InvalidArgumentException('Invalid language code.');
        $meta = $this->meta($code);
        $name = $meta['name'] !== '' ? $meta['name'] : $code;

        return $this->exportArray(
            $code,
            $this->untranslated($code),
            [
                ' * Untranslated keys for ' . $name . ' (' . $code . ').',
                ' *',
                ' * Replace the English values with translations and paste the entries',
                ' * into var/state/lang/' . $code . '.php).',
            ],
        );
    }

    /** @return array<string, string> */
    private function values(array $data): array
    {
        $strings = [];
        foreach ($data as $key => $value) {
            if ($key === self::META || !is_string($key) || !is_string($value)) {
                continue;
            }
            $strings[$key] = $value;
        }

        return $strings;
    }

    /** @return array<string, string> */
    private function metadata(array $data): array
    {
        $meta = $data[self::META] ?? [];

        return $this->normalizeMeta(is_array($meta) ? $meta : []);
    }

    /** @return array{name: string, author: string, direction: string} */
    private function normalizeMeta(array $meta): array
    {
        $direction = strtolower(trim((string) ($meta['direction'] ?? 'ltr')));

        return [
            'name' => trim((string) ($meta['name'] ?? '')),
            'author' => trim((string) ($meta['author'] ?? '')),
            'direction' => $direction === 'rtl' ? 'rtl' : 'ltr',
        ];
    }

    /** @return array<string, mixed> */
    private function read(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }

        try {
            $data = require $file;
        } catch (Throwable $e) {
            error_log('[i18n] could not read ' . $file . ': ' . $e->getMessage());

            return [];
        }

        return is_array($data) ? $data : [];
    }

    /** @param array<string, mixed> $data */
    private function withEditor(array $data, ?string $editedBy): array
    {
        $meta = is_array($data['_meta'] ?? null) ? $data['_meta'] : [];
        if ($editedBy !== null && trim($editedBy) !== '') {
            $meta['edited_by'] = trim($editedBy);
        }
        $meta['updated_at'] = gmdate('c');
        $data['_meta'] = $meta;

        return $data;
    }

    /** @param array<string, mixed> $data */
    private function writeLocal(string $code, array $data): void
    {
        if (!is_dir($this->localDir) && !mkdir($this->localDir, 0775, true) && !is_dir($this->localDir)) {
            throw new RuntimeException('Cannot create the language directory: ' . $this->localDir);
        }

        $file = $this->localFile($code);
        $contents = $this->exportArray($code, $data);
        $temp = $file . '.tmp.' . bin2hex(random_bytes(6));
        $mode = is_file($file) ? (fileperms($file) & 0777) : 0640;

        try {
            if (@file_put_contents($temp, $contents, LOCK_EX) === false) {
                throw new RuntimeException('Cannot write ' . $file . '. Check the permissions of the state directory.');
            }
            @chmod($temp, $mode);
            if (!@rename($temp, $file)) {
                throw new RuntimeException('Cannot replace ' . $file . '. Check the permissions of the state directory.');
            }
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($file, true);
            }
        } finally {
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }

    private function deleteLocal(string $code): void
    {
        $file = $this->localFile($code);
        if (is_file($file) && !@unlink($file)) {
            throw new RuntimeException('Cannot remove ' . $file . '. Check the permissions of the state directory.');
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string>         $comment extra comment lines (including the leading " *")
     */
    private function exportArray(string $code, array $data, array $comment = []): string
    {
        $meta = is_array($data['_meta'] ?? null) ? $data['_meta'] : [];
        $name = trim((string) ($meta['name'] ?? $code));
        $author = trim((string) ($meta['author'] ?? ''));

        if ($comment === []) {
            $comment = [
                ' * Language file: ' . $name . ' (' . $code . ')',
                ' * Translator: ' . ($author === '' ? 'unknown' : $author),
            ];
        }

        $lines = [
            '<?php',
            '',
            'declare(strict_types=1);',
            '',
            '/*',
            ...$comment,
            ' */',
            '',
            'return [',
        ];

        foreach ($data as $key => $value) {
            $lines[] = '    ' . var_export((string) $key, true) . ' => ' . var_export($value, true) . ',';
        }

        $lines[] = '];';

        return implode("\n", $lines) . "\n";
    }
}
