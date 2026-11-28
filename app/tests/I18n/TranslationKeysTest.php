<?php

declare(strict_types=1);

namespace Tests\I18n;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class TranslationKeysTest extends TestCase
{
    public function testEveryStaticTranslationKeyExistsInShippedEnglish(): void
    {
        $english = require BASEDIR . '/lang/en/lang.php';
        self::assertIsArray($english);
        $used = $this->usedKeys();

        self::assertNotEmpty($used);
        $missing = array_values(array_filter(
            array_diff(array_keys($used), array_keys($english)),
            static fn (string $key): bool => !str_ends_with($key, '.'),
        ));
        sort($missing);
        self::assertSame([], $missing, 'Missing English keys: ' . implode(', ', $missing));
    }

    public function testEveryEnglishStringIsNonEmpty(): void
    {
        $english = require BASEDIR . '/lang/en/lang.php';

        foreach ($english as $key => $value) {
            if ($key === '_meta') {
                continue;
            }
            self::assertIsString($value, (string) $key);
            self::assertNotSame('', trim($value), (string) $key);
        }
    }

    public function testTheCoreLanguageHasMetadata(): void
    {
        $english = require BASEDIR . '/lang/en/lang.php';

        self::assertSame('English', $english['_meta']['name']);
        self::assertSame('ltr', $english['_meta']['direction']);
        self::assertNotSame('', $english['_meta']['author']);
    }

    /** @return array<string, true> */
    private function usedKeys(): array
    {
        $keys = [];
        $roots = [BASEDIR . '/src', BASEDIR . '/templates', BASEDIR . '/public/assets/js'];
        $patterns = [
            '/\$t\(\s*\'([^\']+)\'/',
            '/\$t\(\s*"([^"]+)"/',
            '/\$this->t\(\s*\$request\s*,\s*\'([^\']+)\'/',
            '/\$this->translator\(\$request\)->t\(\s*\'([^\']+)\'/',
            '/\$translate\(\s*\'([^\']+)\'/',
            '/R\.t\(\s*\'([^\']+)\'/',
            '/R\.t\(\s*"([^"]+)"/',
        ];

        foreach ($roots as $root) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
            foreach ($iterator as $file) {
                if (!$file instanceof SplFileInfo || !$file->isFile()) {
                    continue;
                }
                if (!in_array($file->getExtension(), ['php', 'js'], true)) {
                    continue;
                }

                $contents = (string) file_get_contents($file->getPathname());
                foreach ($patterns as $pattern) {
                    preg_match_all($pattern, $contents, $matches);
                    foreach ($matches[1] as $key) {
                        $keys[$key] = true;
                    }
                }
            }
        }

        return $keys;
    }
}
