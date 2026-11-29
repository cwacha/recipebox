<?php

declare(strict_types=1);

namespace Tests\I18n;

use App\I18n\LanguageRepository;
use PHPUnit\Framework\TestCase;

final class LanguageRepositoryTest extends TestCase
{
    private string $dir;
    private LanguageRepository $languages;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/recipebox-lang-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/ship/en', 0777, true);
        mkdir($this->dir . '/ship/de', 0777, true);
        mkdir($this->dir . '/local', 0777, true);

        $this->write('ship/en/lang.php', [
            '_meta' => ['name' => 'English', 'author' => 'Recipe Box', 'direction' => 'ltr'],
            'home.title' => 'What are we cooking today?',
            'nav.new_recipe' => 'New recipe',
            'recipe.steps.one' => '{count} step',
        ]);
        $this->write('ship/de/lang.php', [
            '_meta' => ['name' => 'Deutsch', 'author' => 'Anna', 'direction' => 'ltr'],
            'home.title' => 'Was kochen wir heute?',
        ]);

        $this->languages = new LanguageRepository($this->dir . '/ship', $this->dir . '/local');
    }

    protected function tearDown(): void
    {
        $this->remove($this->dir);
    }

    public function testShippedAndLocalLanguagesAreMerged(): void
    {
        self::assertSame(['en', 'de'], $this->languages->codes());
        self::assertSame(['de', 'en'], $this->languages->chain('de'));

        $this->languages->create('de-ch', ['name' => 'Deutsch (Schweiz)', 'author' => 'Zoe', 'direction' => 'ltr'], 'admin');
        self::assertSame(['de-ch', 'en'], $this->languages->chain('de-ch'));
        self::assertTrue($this->languages->exists('de-ch'));
        self::assertFalse($this->languages->isShipped('de-ch'));
        self::assertTrue($this->languages->summary('de-ch')->localOnly);
    }

    public function testMissingValuesAreNotInheritedFromAnotherLanguage(): void
    {
        $this->languages->create('de-ch', ['name' => 'Deutsch (Schweiz)', 'author' => 'Zoe', 'direction' => 'ltr'], 'admin');
        $this->languages->save('de-ch', [
            'name' => 'Deutsch (Schweiz)',
            'author' => 'Zoe',
            'direction' => 'ltr',
        ], [
            'home.title' => 'Was chöched mir hüt?',
            'nav.new_recipe' => '',
            'recipe.steps.one' => '',
        ], 'admin');

        $strings = $this->languages->strings('de-ch');
        self::assertSame('Was chöched mir hüt?', $strings['home.title']);
        self::assertArrayNotHasKey('nav.new_recipe', $strings);
    }

    public function testOnlyDifferencesFromTheShippedLanguageAreSaved(): void
    {
        $this->languages->save('de', [
            'name' => 'Deutsch',
            'author' => 'Anna',
            'direction' => 'ltr',
        ], [
            'home.title' => 'Was kochen wir heute?',
            'nav.new_recipe' => 'Neues Rezept',
            'recipe.steps.one' => '',
        ], 'admin');

        $local = $this->languages->localStrings('de');
        self::assertSame(['nav.new_recipe' => 'Neues Rezept'], $local);
        self::assertSame('Was kochen wir heute?', $this->languages->strings('de')['home.title']);
        self::assertSame(1, $this->languages->localDiffCount('de'));

        $this->languages->save('de', [
            'name' => 'Deutsch',
            'author' => 'Anna',
            'direction' => 'ltr',
        ], [
            'home.title' => 'Was kochen wir heute?',
            'nav.new_recipe' => '',
            'recipe.steps.one' => '',
        ], 'admin');

        self::assertFalse($this->languages->hasLocal('de'), 'a local file without differences is removed');
    }

    public function testProgressCountsOnlyTheLanguageSpecificStrings(): void
    {
        $this->languages->create('de-ch', ['name' => 'Deutsch (Schweiz)', 'author' => 'Zoe', 'direction' => 'ltr'], 'admin');
        $summary = $this->languages->summary('de-ch');

        self::assertSame(0, $summary->translated);
        self::assertSame(3, $summary->total);
        self::assertSame(0, $summary->percent());

        $this->languages->save('de-ch', [
            'name' => 'Deutsch (Schweiz)',
            'author' => 'Zoe',
            'direction' => 'ltr',
        ], ['home.title' => 'Was chöched mir hüt?', 'nav.new_recipe' => '', 'recipe.steps.one' => ''], 'admin');

        $summary = $this->languages->summary('de-ch');
        self::assertSame(1, $summary->translated);
        self::assertSame(1, $summary->localEdits);
        self::assertSame(33, $summary->percent());
    }

    public function testDiscardRevertsShippedLanguagesAndRemovesLocalOnlyLanguages(): void
    {
        $this->languages->save('de', ['name' => 'Deutsch', 'author' => 'Anna', 'direction' => 'ltr'], ['nav.new_recipe' => 'Neues Rezept'], 'admin');
        self::assertTrue($this->languages->hasLocal('de'));

        $this->languages->discard('de');
        self::assertTrue($this->languages->exists('de'));
        self::assertFalse($this->languages->hasLocal('de'));

        $this->languages->create('pirate', ['name' => 'Pirate', 'author' => 'Cap', 'direction' => 'ltr'], 'admin');
        self::assertTrue($this->languages->exists('pirate'));

        $this->languages->discard('pirate');
        self::assertFalse($this->languages->exists('pirate'));
    }

    public function testUntranslatedContainsOnlyMissingKeysWithEnglishValues(): void
    {
        $missing = $this->languages->untranslated('de');
        self::assertSame([
            'nav.new_recipe' => 'New recipe',
            'recipe.steps.one' => '{count} step',
        ], $missing);

        $export = $this->languages->exportUntranslated('de');
        self::assertStringContainsString("'nav.new_recipe' => 'New recipe'", $export);
        self::assertStringContainsString("'recipe.steps.one' => '{count} step'", $export);
        self::assertStringNotContainsString("'home.title'", $export, 'translated keys are not in the work list');
        self::assertStringNotContainsString("'_meta'", $export);
    }

    public function testExportContainsTheMergedOwnLanguage(): void
    {
        $this->languages->create('de-ch', ['name' => 'Deutsch (Schweiz)', 'author' => 'Zoe', 'direction' => 'ltr'], 'admin');
        $this->languages->save('de-ch', [
            'name' => 'Deutsch (Schweiz)',
            'author' => 'Zoe',
            'direction' => 'ltr',
        ], ['home.title' => 'Was chöched mir hüt?'], 'admin');

        $export = $this->languages->export('de-ch');
        self::assertStringContainsString("'home.title' => 'Was chöched mir hüt?'", $export);
        self::assertStringContainsString("'name' => 'Deutsch (Schweiz)'", $export);
        self::assertStringNotContainsString("'nav.new_recipe'", $export);
    }

    public function testExportIgnoresKeysThatAreNoLongerInTheEnglishSource(): void
    {
        $this->languages->create('pirate', ['name' => 'Pirate', 'author' => 'Cap', 'direction' => 'ltr'], 'admin');
        $this->languages->save('pirate', [
            'name' => 'Pirate',
            'author' => 'Cap',
            'direction' => 'ltr',
        ], ['home.title' => 'What be cookin today?'], 'admin');

        // Simulate an obsolete local key left behind by an older release.
        $file = $this->dir . '/local/pirate.php';
        $data = require $file;
        $data['translator.download_local'] = 'Download local changes';
        $this->write('local/pirate.php', $data);

        self::assertSame(1, $this->languages->localDiffCount('pirate'), 'obsolete keys are not local edits');

        $export = $this->languages->export('pirate');
        self::assertStringContainsString("'home.title' => 'What be cookin today?'", $export);
        self::assertStringNotContainsString('translator.download_local', $export);
        self::assertStringContainsString("'_meta'", $export);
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
