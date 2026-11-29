<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exception\NotFoundException;
use App\Http\Request;
use App\Http\Response;
use App\I18n\LanguageCode;
use App\I18n\LanguageRepository;
use App\View\View;
use InvalidArgumentException;
use RuntimeException;

/** Administration of shipped and local translations. */
final class TranslatorController extends AbstractController
{
    public function __construct(
        private readonly LanguageRepository $languages,
        private readonly string $templateDir,
    ) {
    }

    public function index(Request $request): Response
    {
        return $this->indexPage($request, [
            'code' => '',
            'name' => '',
            'author' => $this->currentAccount($request),
            'direction' => 'ltr',
        ], []);
    }

    public function create(Request $request): Response
    {
        $post = $request->post;
        $form = [
            'code' => trim((string) ($post['code'] ?? '')),
            'name' => trim((string) ($post['name'] ?? '')),
            'author' => trim((string) ($post['author'] ?? '')),
            'direction' => strtolower(trim((string) ($post['direction'] ?? 'ltr'))) === 'rtl' ? 'rtl' : 'ltr',
        ];
        $errors = [];

        $code = LanguageCode::normalize($form['code']);
        if ($code === null) {
            $errors['code'] = $this->t($request, 'translator.invalid_code', fallback: 'Use a code such as de-ch or pirate (lowercase letters, digits and hyphens).');
        } elseif ($this->languages->exists($code)) {
            $errors['code'] = $this->t($request, 'translator.exists', fallback: 'A language with this code already exists.');
        }
        if ($form['name'] === '' || !mb_check_encoding($form['name'], 'UTF-8')) {
            $errors['name'] = $this->t($request, 'translator.invalid_name', fallback: 'Enter a name for the language.');
        }
        if (!mb_check_encoding($form['author'], 'UTF-8')) {
            $errors['author'] = $this->t($request, 'translator.invalid_name', fallback: 'Enter a name for the language.');
        }

        if ($errors !== [] || $code === null) {
            return $this->indexPage($request, $form, $errors, 422);
        }

        try {
            $this->languages->create($code, ['name' => $form['name'], 'author' => $form['author'], 'direction' => $form['direction']], $this->currentAccount($request));
            $request->session()->flash('success', $this->t($request, 'translator.created', ['name' => $form['name']], 'The language "{name}" has been created.'));

            return $this->redirect($request->basePath . '/admin/translator/edit?lang=' . rawurlencode($code), 303);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $errors['form'] = $e->getMessage();

            return $this->indexPage($request, $form, $errors, 422);
        }
    }

    public function edit(Request $request): Response
    {
        return $this->editPage($request, null, null, []);
    }

    public function save(Request $request): Response
    {
        $code = $this->code($request, (string) ($request->post['lang'] ?? ''));
        $meta = [
            'name' => trim((string) ($request->post['meta']['name'] ?? '')),
            'author' => trim((string) ($request->post['meta']['author'] ?? '')),
            'direction' => strtolower(trim((string) ($request->post['meta']['direction'] ?? 'ltr'))) === 'rtl' ? 'rtl' : 'ltr',
        ];
        $submitted = $request->post['strings'] ?? [];
        $submitted = is_array($submitted) ? $submitted : [];
        $errors = [];

        if ($meta['name'] === '') {
            $errors['name'] = $this->t($request, 'translator.invalid_name', fallback: 'Enter a name for the language.');
        }
        foreach (['name', 'author'] as $field) {
            if (!mb_check_encoding($meta[$field], 'UTF-8')) {
                $errors[$field] = $this->t($request, 'translator.invalid_name', fallback: 'Enter a name for the language.');
            }
        }

        $source = $this->languages->sourceStrings();
        $strings = [];
        foreach ($source as $key => $value) {
            $translation = $submitted[$key] ?? '';
            $translation = is_scalar($translation) ? (string) $translation : '';
            if (!mb_check_encoding($translation, 'UTF-8')) {
                $errors['form'] = $this->t($request, 'translator.invalid_encoding', fallback: 'The translations contain characters that are not valid UTF-8.');
                $translation = '';
            }
            $strings[$key] = $translation;
        }

        if ($errors !== []) {
            return $this->editPage($request, $strings, $meta, $errors, 422);
        }

        try {
            $this->languages->save($code, $meta, $strings, $this->currentAccount($request));
            $request->session()->flash('success', $this->t($request, 'translator.saved', ['name' => $meta['name']], 'The translation of "{name}" has been saved.'));

            return $this->redirect($request->basePath . '/admin/translator/edit?lang=' . rawurlencode($code), 303);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $errors['form'] = $e->getMessage();

            return $this->editPage($request, $strings, $meta, $errors, 422);
        }
    }

    public function discard(Request $request): Response
    {
        $code = $this->code($request, (string) ($request->post['lang'] ?? ''));
        $summary = $this->languages->summary($code);
        $this->languages->discard($code);

        $message = $summary->shipped
            ? $this->t($request, 'translator.discarded', ['name' => $summary->label()], 'The local changes for "{name}" have been discarded.')
            : $this->t($request, 'translator.deleted', ['name' => $summary->label()], 'The language "{name}" has been deleted.');
        $request->session()->flash('success', $message);

        return $this->redirect($request->basePath . '/admin/translator', 303);
    }

    public function delete(Request $request): Response
    {
        $code = $this->code($request, (string) ($request->post['lang'] ?? ''));
        $summary = $this->languages->summary($code);
        if ($summary->shipped) {
            throw new NotFoundException($this->t($request, 'translator.not_found', fallback: 'This language does not exist (anymore).'));
        }

        $this->languages->discard($code);
        $request->session()->flash('success', $this->t($request, 'translator.deleted', ['name' => $summary->label()], 'The language "{name}" has been deleted.'));

        return $this->redirect($request->basePath . '/admin/translator', 303);
    }

    public function exportLanguage(Request $request): Response
    {
        $code = $this->code($request, (string) ($request->query('lang') ?? ''));
        $contents = $this->languages->export($code);

        return new Response($contents, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="lang-' . $code . '.php"',
        ]);
    }

    public function exportUntranslated(Request $request): Response
    {
        $code = $this->code($request, (string) ($request->query('lang') ?? ''));
        $contents = $this->languages->exportUntranslated($code);

        return new Response($contents, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="untranslated-' . $code . '.php"',
        ]);
    }

    /** @param array<string, string> $form @param array<string, string> $errors */
    private function indexPage(Request $request, array $form, array $errors, int $status = 200): Response
    {
        $html = View::forRequest($this->templateDir, $request)
            ->page('admin/translator', [
                'languages' => $this->languages->all(),
                'total' => $this->languages->total(),
                'form' => $form,
                'errors' => $errors,
                'configured' => (string) $request->attribute('configuredLanguage', 'en'),
                'currentLanguage' => $this->languages->summary($this->translator($request)->code()),
            ], $this->t($request, 'translator.title', fallback: 'Translator') . ' – ' . $this->t($request, 'admin.title', fallback: 'Administration') . ' – ' . $this->appTitle($request), 'admin', ['translator.js']);

        return $this->html($html, $status);
    }

    /**
     * @param array<string, string>|null $strings
     * @param array<string, string>|null $meta
     * @param array<string, string>      $errors
     */
    private function editPage(Request $request, ?array $strings, ?array $meta, array $errors, int $status = 200): Response
    {
        $code = $this->code($request, (string) ($request->query('lang') ?? ($request->post['lang'] ?? '')));
        $language = $this->languages->summary($code);
        $source = $this->languages->sourceStrings();
        $shipped = $this->languages->shippedStrings($code);
        $local = $this->languages->localStrings($code);
        $own = $strings ?? array_replace($shipped, $local);
        $meta = $meta ?? $this->languages->meta($code);
        $rows = [];

        foreach ($source as $key => $english) {
            $value = (string) ($own[$key] ?? '');
            $rows[] = [
                'key' => $key,
                'source' => $english,
                'value' => $value,
                'shipped' => $shipped[$key] ?? '',
                'changed' => array_key_exists($key, $local) || ($value !== '' && ($shipped[$key] ?? null) !== $value),
            ];
        }

        $html = View::forRequest($this->templateDir, $request)
            ->page('admin/translator_edit', [
                'language' => $language,
                'code' => $code,
                'meta' => $meta,
                'rows' => $rows,
                'errors' => $errors,
                'localEdits' => $language->localEdits,
                'configured' => (string) $request->attribute('configuredLanguage', 'en'),
                'currentLanguage' => $this->languages->summary($this->translator($request)->code()),
            ], $this->t($request, 'translator.edit_title', ['name' => $language->label()], 'Edit ' . $language->label()) . ' – ' . $this->t($request, 'admin.title', fallback: 'Administration') . ' – ' . $this->appTitle($request), 'admin', ['translator.js']);

        return $this->html($html, $status);
    }

    private function code(Request $request, string $value): string
    {
        $code = LanguageCode::normalize($value);
        if ($code === null || !$this->languages->exists($code)) {
            throw new NotFoundException($this->t($request, 'translator.not_found', fallback: 'This language does not exist (anymore).'));
        }

        return $code;
    }

    private function currentAccount(Request $request): string
    {
        $identity = $request->attribute('identity');

        return $identity instanceof \App\Auth\Identity && $identity->accountId !== null ? $identity->accountId : '';
    }
}
