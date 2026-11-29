<?php

declare(strict_types=1);

namespace Tests\Auth;

use App\Config\ConfigForm;
use App\I18n\LanguageRepository;

final class TranslatorAdminTest extends AuthWebTestCase
{
    private string $langDir;
    private Browser $admin;

    protected function setUp(): void
    {
        $this->langDir = sys_get_temp_dir() . '/recipebox-admin-lang-' . bin2hex(random_bytes(4));
        mkdir($this->langDir . '/ship/en', 0777, true);
        mkdir($this->langDir . '/ship/de', 0777, true);
        mkdir($this->langDir . '/local', 0777, true);
        copy(BASEDIR . '/lang/en/lang.php', $this->langDir . '/ship/en/lang.php');
        file_put_contents($this->langDir . '/ship/de/lang.php', "<?php\n\nreturn " . var_export([
            '_meta' => ['name' => 'Deutsch', 'author' => 'Anna', 'direction' => 'ltr'],
            'home.title' => 'Was kochen wir heute?',
        ], true) . ";\n");
        $this->languages = new LanguageRepository($this->langDir . '/ship', $this->langDir . '/local');

        parent::setUp();
        $this->admin = $this->loggedIn('admin', 'adminpass1');
    }

    protected function tearDown(): void
    {
        $this->remove($this->langDir);
        parent::tearDown();
    }

    public function testTheListShowsShippedLanguagesAndProgress(): void
    {
        $body = $this->admin->get('/admin/translator')->body();

        self::assertStringContainsString('Translator', $body);
        self::assertStringContainsString('English', $body);
        self::assertStringContainsString('Deutsch', $body);
        self::assertStringContainsString('de', $body);
        self::assertStringContainsString('progress-bar', $body);
        self::assertStringContainsString('Create a new language', $body);
    }

    public function testCreatingALanguageRedirectsToTheEditor(): void
    {
        $response = $this->admin->post('/admin/translator/create', [
            'code' => 'de_CH',
            'name' => 'Deutsch (Schweiz)',
            'author' => 'Zoe',
            'direction' => 'ltr',
        ]);

        self::assertSame(303, $response->status());
        self::assertSame('/admin/translator/edit?lang=de-ch', Browser::location($response));
        self::assertStringContainsString('has been created', $this->flashMessages($this->admin));
        self::assertFileExists($this->langDir . '/local/de-ch.php');

        $edit = $this->admin->get('/admin/translator/edit', ['lang' => 'de-ch'])->body();
        self::assertStringContainsString('home.title', $edit);
        self::assertStringContainsString('What are we cooking today?', $edit);
        self::assertStringContainsString('name="strings[home.title]"', $edit);
        self::assertStringContainsString('data-shipped=', $edit);
        self::assertStringContainsString('data-initial-empty=', $edit);
        self::assertStringContainsString('/admin/translator/untranslated?lang=de-ch', $edit);
        self::assertStringContainsString('Download untranslated keys', $edit);
        self::assertStringNotContainsString('Download local changes', $edit);
        self::assertStringContainsString('translator-savebar', $edit, 'the save action stays visible while scrolling');
    }

    public function testSavingWritesOnlyLocalDifferencesAndDownloadContainsTheMergedFile(): void
    {
        $this->admin->post('/admin/translator/create', [
            'code' => 'de-ch',
            'name' => 'Deutsch (Schweiz)',
            'author' => 'Zoe',
            'direction' => 'ltr',
        ]);

        $response = $this->admin->post('/admin/translator/edit', [
            'lang' => 'de-ch',
            'meta' => ['name' => 'Deutsch (Schweiz)', 'author' => 'Zoe', 'direction' => 'ltr'],
            'strings' => ['home.title' => 'Was chöched mir hüt?'],
        ]);

        self::assertSame(303, $response->status());
        $local = (string) file_get_contents($this->langDir . '/local/de-ch.php');
        self::assertStringContainsString("'home.title' => 'Was chöched mir hüt?'", $local);
        self::assertStringNotContainsString("'nav.new_recipe'", $local);
        self::assertStringContainsString('has been saved', $this->flashMessages($this->admin));

        $download = $this->admin->get('/admin/translator/download', ['lang' => 'de-ch']);
        self::assertSame(200, $download->status());
        self::assertStringContainsString('lang-de-ch.php', (string) ($download->headers()['Content-Disposition'] ?? ''));
        self::assertStringContainsString("'home.title' => 'Was chöched mir hüt?'", $download->body());
        self::assertStringContainsString("'name' => 'Deutsch (Schweiz)'", $download->body());

        $untranslated = $this->admin->get('/admin/translator/untranslated', ['lang' => 'de-ch']);
        self::assertSame(200, $untranslated->status());
        self::assertStringContainsString('untranslated-de-ch.php', (string) ($untranslated->headers()['Content-Disposition'] ?? ''));
        self::assertStringContainsString("'recipe.new_recipe' => 'New recipe'", $untranslated->body());
        self::assertStringNotContainsString("'home.title'", $untranslated->body(), 'translated keys are omitted');
        self::assertStringNotContainsString("'_meta'", $untranslated->body());
    }

    public function testDiscardingRevertsToTheShippedLanguage(): void
    {
        $this->admin->post('/admin/translator/create', [
            'code' => 'de-ch',
            'name' => 'Deutsch (Schweiz)',
            'author' => 'Zoe',
            'direction' => 'ltr',
        ]);
        $this->admin->post('/admin/translator/edit', [
            'lang' => 'de-ch',
            'meta' => ['name' => 'Deutsch (Schweiz)', 'author' => 'Zoe', 'direction' => 'ltr'],
            'strings' => ['home.title' => 'Was chöched mir hüt?'],
        ]);

        $this->admin->post('/admin/translator/discard', ['lang' => 'de-ch']);

        self::assertFileDoesNotExist($this->langDir . '/local/de-ch.php');
        self::assertStringContainsString('has been deleted', $this->flashMessages($this->admin));
    }

    public function testTheTranslatorNeedsItsPermissions(): void
    {
        $reader = $this->loggedIn('rd', 'readerpass1');
        self::assertSame(302, $reader->get('/admin/translator')->status());
        self::assertSame(302, $reader->get('/admin/translator/edit', ['lang' => 'de'])->status());
    }

    public function testTheConfigurationListsAvailableLanguagesAndValidatesTheChoice(): void
    {
        $body = $this->admin->get('/admin/config')->body();
        self::assertStringContainsString('config[language]', $body);
        self::assertStringContainsString('Deutsch (de)', $body);

        $defaults = require BASEDIR . '/defaults/config.php';
        $form = new ConfigForm(null, ['en' => 'English (en)', 'de' => 'Deutsch (de)']);

        $valid = $form->parse($defaults, $defaults, ['language' => 'de']);
        self::assertSame('de', $valid['values']['language']);
        self::assertSame([], $valid['errors']);

        $invalid = $form->parse($defaults, $defaults, ['language' => 'pirate']);
        self::assertArrayHasKey('language', $invalid['errors']);
    }

    public function testAnRtlLanguageChangesTheLayoutDirection(): void
    {
        $this->admin->post('/admin/translator/create', [
            'code' => 'ar',
            'name' => 'العربية',
            'author' => 'Translator',
            'direction' => 'rtl',
        ]);

        $body = $this->admin->get('/', ['language' => 'ar'])->body();
        self::assertStringContainsString('<html lang="ar" dir="rtl"', $body);
        self::assertStringContainsString('/assets/css/rtl.css', $body);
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
