<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\JsonResponse;
use App\Http\RedirectResponse;
use App\Http\Request;
use App\Http\Response;
use App\I18n\LanguageRepository;
use App\I18n\Translator;

abstract class AbstractController
{
    /**
     * Translates a key for the request's current locale, with optional interpolation parameters and fallback text.
     *
     * @param Request $request The request whose current locale determines the translation.
     * @param string $key The translation key to resolve.
     * @param array<string, scalar|null> $params Optional interpolation parameters keyed by placeholder name.
     * @param string|null $fallback Optional text to return when no translation is found.
     * @return string The translated text, or the fallback text if provided.
     */
    protected function t(Request $request, string $key, array $params = [], ?string $fallback = null): string
    {
        return $this->translator($request)->t($key, $params, $fallback);
    }

    protected function translator(Request $request): Translator
    {
        $translator = $request->attribute('translator');

        return $translator instanceof Translator ? $translator : new Translator(new LanguageRepository());
    }

    /** The configured site title, the product name when it is empty (e.g. on the setup pages). */
    protected function appTitle(Request $request): string
    {
        $shared = $request->attribute('shared', []);
        $title = is_array($shared) ? trim((string) ($shared['appTitle'] ?? '')) : '';

        return $title === '' ? $this->t($request, 'app.name', fallback: 'Recipe Box') : $title;
    }

    protected function json(mixed $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status);
    }

    protected function noContent(): JsonResponse
    {
        return new JsonResponse(null, 204);
    }

    protected function download(mixed $data, string $filename): JsonResponse
    {
        return new class ($data, $filename) extends JsonResponse {
            public function __construct(mixed $data, string $filename)
            {
                parent::__construct($data, 200, [
                    'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                ]);
            }
        };
    }

    protected function redirect(string $location, int $status = 301): RedirectResponse
    {
        return new RedirectResponse($location, $status);
    }

    protected function html(string $html, int $status = 200): Response
    {
        return new Response($html, $status);
    }
}
