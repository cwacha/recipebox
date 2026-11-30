<?php

declare(strict_types=1);

namespace Tests\I18n;

use App\Auth\PermissionCatalog;
use App\Config\ConfigSchema;
use App\I18n\LanguageRepository;
use App\I18n\Translator;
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

    public function testThereAreNoSeparateJsKeys(): void
    {
        $english = require BASEDIR . '/lang/en/lang.php';

        $jsKeys = array_values(array_filter(array_keys($english), static fn (string $key): bool => str_starts_with($key, 'js.')));
        self::assertSame([], $jsKeys, 'JavaScript strings belong to common/recipe/import');
    }

    public function testEveryJavaScriptKeyIsExposedToTheBrowser(): void
    {
        $translator = new Translator(new LanguageRepository());
        $available = $translator->jsStrings();
        $used = $this->javaScriptKeys();

        self::assertNotEmpty($used);
        $missing = array_values(array_diff(array_keys($used), array_keys($available)));
        sort($missing);
        self::assertSame([], $missing, 'Missing JavaScript translation keys: ' . implode(', ', $missing));
    }

    public function testTheCoreLanguageHasMetadata(): void
    {
        $english = require BASEDIR . '/lang/en/lang.php';

        self::assertSame('English', $english['_meta']['name']);
        self::assertSame('ltr', $english['_meta']['direction']);
        self::assertNotSame('', $english['_meta']['author']);
    }

    public function testEveryShippedConfigSettingHasEnglishLabels(): void
    {
        $english = require BASEDIR . '/lang/en/lang.php';
        $defaults = require BASEDIR . '/defaults/config.php';

        foreach ($defaults as $key => $default) {
            $meta = ConfigSchema::describe((string) $key, $default);
            self::assertArrayHasKey('config.setting.' . $key . '.label', $english, (string) $key);
            if ($meta['description'] !== '') {
                self::assertArrayHasKey('config.setting.' . $key . '.description', $english, (string) $key);
            }
        }
    }

    public function testEveryConfigGroupHasAnEnglishLabel(): void
    {
        $english = require BASEDIR . '/lang/en/lang.php';
        $defaults = require BASEDIR . '/defaults/config.php';

        foreach (ConfigSchema::groups(array_keys($defaults)) as $group) {
            $suffix = $group['prefix'] === '' ? 'general' : trim($group['prefix'], '_');
            self::assertArrayHasKey('config.group.' . $suffix, $english, $group['prefix']);
        }
    }

    public function testEveryConfigChoiceHasAnEnglishLabelExceptLanguageNames(): void
    {
        $english = require BASEDIR . '/lang/en/lang.php';
        $defaults = require BASEDIR . '/defaults/config.php';

        foreach ($defaults as $key => $default) {
            if ($key === 'language') {
                continue; // language names are shown in their native form
            }
            foreach (ConfigSchema::describe((string) $key, $default)['choices'] as $choice) {
                self::assertArrayHasKey('config.choice.' . $key . '.' . $choice['key'], $english, (string) $key);
            }
        }
    }

    public function testEveryPermissionHasAnEnglishDescription(): void
    {
        $english = require BASEDIR . '/lang/en/lang.php';

        foreach (array_keys(PermissionCatalog::DESCRIPTIONS) as $permission) {
            self::assertArrayHasKey('permission.' . $permission . '.description', $english, $permission);
        }
    }

    /** @return array<string, true> */
    private function usedKeys(): array    {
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

    /** @return array<string, true> keys passed to R.t() in public/assets/js */
    private function javaScriptKeys(): array
    {
        $keys = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(BASEDIR . '/public/assets/js'));
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile() || $file->getExtension() !== 'js') {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());
            preg_match_all('/\'((?:common|form|import|recipe)\.[a-z0-9_.]+)\'/i', $contents, $matches);
            foreach ($matches[1] as $key) {
                $keys[$key] = true;
            }
        }

        return $keys;
    }
}
