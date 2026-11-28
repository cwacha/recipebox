<?php

declare(strict_types=1);

namespace Tests\I18n;

use App\Application;
use App\Config\ConfigStore;
use App\Http\Request;
use App\Http\Session;
use App\I18n\LanguageRepository;
use App\Repository\JsonFileRecipeRepository;
use PHPUnit\Framework\TestCase;

final class LanguageSwitchTest extends TestCase
{
    private string $dir;
    private Application $app;
    private Session $session;
    private LanguageRepository $languages;
    private ConfigStore $configStore;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/recipebox-switch-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/lang/ship/en', 0777, true);
        mkdir($this->dir . '/lang/ship/de', 0777, true);
        mkdir($this->dir . '/lang/local', 0777, true);
        mkdir($this->dir . '/config', 0777, true);
        mkdir($this->dir . '/defaults', 0777, true);

        file_put_contents($this->dir . '/defaults/config.php', (string) file_get_contents(BASEDIR . '/defaults/config.php'));
        file_put_contents($this->dir . '/config/config.php', "<?php\n\nreturn [];\n");
        $this->write('lang/ship/en/lang.php', [
            '_meta' => ['name' => 'English', 'author' => 'Recipe Box', 'direction' => 'ltr'],
            'app.tagline' => 'your kitchen companion',
            'home.title' => 'What are we cooking today?',
            'nav.new_recipe' => 'New recipe',
        ]);
        $this->write('lang/ship/de/lang.php', [
            '_meta' => ['name' => 'Deutsch', 'author' => 'Anna', 'direction' => 'ltr'],
            'home.title' => 'Was kochen wir heute?',
            'nav.new_recipe' => 'Neues Rezept',
        ]);

        $this->languages = new LanguageRepository($this->dir . '/lang/ship', $this->dir . '/lang/local');
        $this->languages->create('pirate', ['name' => 'Pirate', 'author' => 'Cap', 'direction' => 'ltr'], 'admin');
        $this->languages->save('pirate', ['name' => 'Pirate', 'author' => 'Cap', 'direction' => 'ltr'], ['home.title' => 'What be cookin today?'], 'admin');

        $this->configStore = new ConfigStore($this->dir . '/defaults/config.php', $this->dir . '/config/config.php');
        $this->app = new Application(
            new JsonFileRecipeRepository($this->dir . '/recipes.json'),
            config: ['auth_enabled' => false],
            configStore: $this->configStore,
            languages: $this->languages,
        );
        $this->session = Session::memory();
    }

    protected function tearDown(): void
    {
        $this->remove($this->dir);
    }

    public function testTheParameterSwitchesTheLanguageAndIsKeptInTheSession(): void
    {
        $body = $this->get('/', ['language' => 'de'])->body();
        self::assertStringContainsString('Was kochen wir heute?', $body);
        self::assertSame('de', $this->session->get('language'));

        $body = $this->get('/')->body();
        self::assertStringContainsString('Was kochen wir heute?', $body, 'the session value survives a request without the parameter');
        self::assertSame('de', $this->session->get('language'));
    }

    public function testANewParameterReplacesTheStoredLanguage(): void
    {
        $this->get('/', ['language' => 'de']);
        $body = $this->get('/', ['language' => 'en'])->body();

        self::assertStringContainsString('What are we cooking today?', $body);
        self::assertSame('en', $this->session->get('language'));
    }

    public function testUnderscoresAndUppercaseAreNormalised(): void
    {
        $body = $this->get('/', ['language' => 'DE'])->body();

        self::assertStringContainsString('Was kochen wir heute?', $body);
        self::assertSame('de', $this->session->get('language'));
    }

    public function testALocalOnlyLanguageCanBeSelected(): void
    {
        $body = $this->get('/', ['language' => 'pirate'])->body();

        self::assertStringContainsString('What be cookin today?', $body);
        self::assertSame('pirate', $this->session->get('language'));
    }

    public function testAnUnknownLanguageIsIgnored(): void
    {
        $this->get('/', ['language' => 'de']);
        $body = $this->get('/', ['language' => 'does-not-exist'])->body();

        self::assertStringContainsString('Was kochen wir heute?', $body);
        self::assertSame('de', $this->session->get('language'));
    }

    public function testTheConfiguredLanguageIsUsedWithoutAParameter(): void
    {
        $app = new Application(
            new JsonFileRecipeRepository($this->dir . '/recipes.json'),
            config: ['auth_enabled' => false, 'language' => 'de'],
            configStore: $this->configStore,
            languages: $this->languages,
        );

        $body = $app->handle(new Request('GET', '/', '', session: Session::memory()))->body();
        self::assertStringContainsString('Was kochen wir heute?', $body);
    }

    public function testSigningOutClearsTheOverride(): void
    {
        $this->get('/', ['language' => 'de']);
        $this->app->handle(new Request('POST', '/logout', '', session: $this->session));

        self::assertNull($this->session->get('language'));
        self::assertStringContainsString('What are we cooking today?', $this->get('/')->body());
    }

    /** @param array<string, string> $query */
    private function get(string $path, array $query = []): \App\Http\Response
    {
        return $this->app->handle(new Request('GET', $path, '', $query, session: $this->session));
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
