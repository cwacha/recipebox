<?php

declare(strict_types=1);

namespace App\Controller;

use App\Config\ConfigForm;
use App\Config\ConfigSchema;
use App\Config\ConfigStore;
use App\Http\Request;
use App\Http\Response;
use App\I18n\LanguageRepository;
use App\Install\Requirements;
use App\View\View;
use RuntimeException;

/**
 * First-run setup: show the server requirements and, once they are all met, save the initial
 * configuration. The application treats a missing config/config.php as "not installed yet" and
 * sends every request here until the configuration has been written.
 */
final class InstallController extends AbstractController
{
    public function __construct(
        private readonly string $templateDir,
        private readonly ConfigStore $configStore,
        private readonly Requirements $requirements = new Requirements(),
        private readonly string $version = '',
    ) {
    }

    public function check(Request $request): Response
    {
        return $this->page($request, 'install/check', [
            'report' => $this->requirements->run(),
            'version' => $this->version,
            'step' => 'check',
        ], 'Setup – Recipe Box');
    }

    public function config(Request $request): Response
    {
        $report = $this->requirements->run();
        if (!$report['ok']) {
            return $this->redirect($request->basePath . '/install', 302);
        }

        return $this->form(
            $request,
            $this->configStore->current(),
            $this->configStore->defaults(),
            [],
        );
    }

    public function save(Request $request): Response
    {
        $report = $this->requirements->run();
        if (!$report['ok']) {
            return $this->redirect($request->basePath . '/install', 302);
        }

        $defaults = $this->configStore->defaults();
        $current = $this->configStore->current();
        $posted = $request->post['config'] ?? [];
        $result = (new ConfigForm(null, (new LanguageRepository())->choices()))->parse($defaults, $current, is_array($posted) ? $posted : []);

        if (($result['values']['storage'] ?? 'json') === 'sqlite' && !extension_loaded('pdo_sqlite')) {
            $result['errors']['storage'] = 'SQLite storage needs the pdo_sqlite PHP extension. Choose JSON storage.';
        }

        if ($result['errors'] === []) {
            try {
                // Saving the local file is what turns this installation into a configured application.
                $this->configStore->save($result['values']);

                return $this->redirect($request->basePath . '/', 303);
            } catch (RuntimeException $e) {
                $result['errors']['form'] = 'The configuration could not be saved: ' . $e->getMessage();
            }
        }

        return $this->form($request, $result['values'], $defaults, $result['errors'], 422);
    }

    /**
     * @param array<string, mixed>  $values
     * @param array<string, mixed>  $defaults
     * @param array<string, string> $errors
     */
    private function form(Request $request, array $values, array $defaults, array $errors, int $status = 200): Response
    {
        // The same groups as Administration -> Configuration, generated from defaults/config.php.
        $sections = [];
        $languageChoices = (new LanguageRepository())->choices();
        foreach (ConfigSchema::groups(array_keys($defaults)) as $group) {
            $fields = [];
            foreach ($group['keys'] as $key) {
                $default = $defaults[$key];
                $meta = ConfigSchema::describe($key, $default, $key === 'language' ? $languageChoices : []);

                if ($key === 'storage' && !extension_loaded('pdo_sqlite')) {
                    $meta['choices'] = array_values(array_filter(
                        $meta['choices'],
                        static fn (array $choice): bool => $choice['value'] !== 'sqlite',
                    ));
                    if (($values[$key] ?? null) === 'sqlite') {
                        $values[$key] = 'json';
                    }
                }

                $fields[] = [
                    'key' => $key,
                    'meta' => $meta,
                    'value' => $values[$key] ?? $default,
                    'default' => $default,
                    'error' => $errors[$key] ?? null,
                ];
            }

            $sections[] = [
                'title' => $group['label'],
                'icon' => $group['icon'],
                'keys' => $group['keys'],
                'fields' => $fields,
            ];
        }

        return $this->page($request, 'install/config', [
            'sections' => $sections,
            'errors' => $errors,
            'step' => 'config',
        ], 'Initial configuration – Recipe Box', $status);
    }

    /** @param array<string, mixed> $vars */
    private function page(Request $request, string $template, array $vars, string $title, int $status = 200): Response
    {
        $view = View::forRequest($this->templateDir, $request);
        $html = $view->render('install/layout', [
            'title' => $title,
            'content' => $view->render($template, $vars),
            'step' => $vars['step'] ?? 'check',
        ]);

        return $this->html($html, $status);
    }
}
