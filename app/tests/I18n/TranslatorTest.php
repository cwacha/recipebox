<?php

declare(strict_types=1);

namespace Tests\I18n;

use App\I18n\LanguageRepository;
use App\I18n\Translator;
use PHPUnit\Framework\TestCase;

final class TranslatorTest extends TestCase
{
    private string $dir;
    private LanguageRepository $languages;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/recipebox-translator-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/ship/en', 0777, true);
        mkdir($this->dir . '/ship/de', 0777, true);
        mkdir($this->dir . '/local', 0777, true);

        $this->write('ship/en/lang.php', [
            '_meta' => ['name' => 'English', 'author' => 'Recipe Box', 'direction' => 'ltr'],
            'greeting' => 'Hello {name}',
            'steps.one' => '{count} step',
            'steps.many' => '{count} steps',
        ]);
        $this->write('ship/de/lang.php', [
            '_meta' => ['name' => 'Deutsch', 'author' => 'Anna', 'direction' => 'ltr'],
            'greeting' => 'Hallo {name}',
        ]);

        $this->languages = new LanguageRepository($this->dir . '/ship', $this->dir . '/local');
    }

    protected function tearDown(): void
    {
        $this->remove($this->dir);
    }

    public function testPlaceholdersAndFallbacks(): void
    {
        $translator = new Translator($this->languages, 'de');

        self::assertSame('Hallo Bob', $translator->t('greeting', ['name' => 'Bob']));
        self::assertSame('2 steps', $translator->t('steps.many', ['count' => 2]));
        self::assertSame('de', $translator->code());
        self::assertSame('ltr', $translator->direction());
    }

    public function testAVariantFallsBackDirectlyToEnglish(): void
    {
        $this->languages->create('de-ch', ['name' => 'Deutsch (Schweiz)', 'author' => 'Zoe', 'direction' => 'ltr'], 'admin');
        $this->languages->save('de-ch', [
            'name' => 'Deutsch (Schweiz)',
            'author' => 'Zoe',
            'direction' => 'ltr',
        ], ['greeting' => 'Grüezi {name}'], 'admin');

        $translator = new Translator($this->languages, 'de-ch');
        self::assertSame('Grüezi Bob', $translator->t('greeting', ['name' => 'Bob']));
        self::assertSame('2 steps', $translator->t('steps.many', ['count' => 2]), 'English is the direct fallback');
    }

    public function testAnUnknownLanguageFallsBackToEnglish(): void
    {
        $translator = new Translator($this->languages, 'does-not-exist');

        self::assertSame('en', $translator->code());
        self::assertSame('Hello Bob', $translator->t('greeting', ['name' => 'Bob']));
    }

    public function testRtlMetadataIsExposed(): void
    {
        $this->languages->create('ar', ['name' => 'العربية', 'author' => 'Translator', 'direction' => 'rtl'], 'admin');
        $translator = new Translator($this->languages, 'ar');

        self::assertSame('rtl', $translator->direction());
        self::assertSame('ar', $translator->code());
    }

    /** @param array<string, mixed> $data */
    private function write(string $path, array $data): void
    {
        file_put_contents($this->dir . '/' . $path, "<?php\n\nreturn " . var_export($data, true) . ";\n");
    }

    private function remove(string $path): void
    {
        if (is_dir($path)) {
            foreach (scandir($path) ?: [] as $item) {
                if ($item !== '.' && $item !== '..') {
                    $this->remove($path . '/' . $item);
                }
            }
            rmdir($path);

            return;
        }
        if (is_file($path)) {
            unlink($path);
        }
    }
}
