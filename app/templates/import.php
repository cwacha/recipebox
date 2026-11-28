<?php
/**
 * @var \Closure $e
 * @var \Closure $url
 * @var \Closure $can
 * @var \Closure $t
 * @var array<string, mixed> $example
 * @var bool $llmImportEnabled
 */
?>
<main class="container py-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= $e($url('/')) ?>"><?= $e($t('recipe.all_recipes')) ?></a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= $e($t('import.import')) ?></li>
        </ol>
    </nav>

    <h1 class="h2 recipe-title mb-4"><?= $e($t('import.title')) ?></h1>

<div class="content-narrow">
<?php if ($llmImportEnabled): ?>
    <section class="card shadow-sm mb-4">
        <div class="card-body">
            <h2 class="h4 mb-1"><i class="bi bi-stars"></i> <?= $e($t('import.url.title')) ?></h2>
            <p class="small text-body-secondary mb-3"><?= $e($t('import.url.description')) ?></p>

            <div class="alert alert-danger d-none" id="urlImportError"></div>
            <div class="alert alert-warning d-none" id="urlImportWarning"></div>

            <form class="d-flex flex-column flex-sm-row gap-2" id="urlImportForm" novalidate>
                <label class="visually-hidden" for="importUrl"><?= $e($t('import.url.label')) ?></label>
                <input type="url" class="form-control" id="importUrl" placeholder="<?= $e($t('import.url.placeholder')) ?>" autocomplete="off" required>
                <button class="btn btn-primary text-nowrap" type="submit" id="btnFetchRecipe"><i class="bi bi-stars"></i> <?= $e($t('import.url.fetch')) ?></button>
            </form>

            <div class="import-progress d-none" id="urlImportProgress" aria-live="polite">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="import-status" id="urlImportStatus"><span class="spinner-border spinner-border-sm"></span> <?= $e($t('import.url.working')) ?></span>
                    <span class="import-timer" id="urlImportTimer" title="<?= $e($t('import.url.timer_title')) ?>">0.0 s</span>
                </div>
                <ol class="import-steps" id="urlImportSteps">
                    <li data-step="check"><i class="bi bi-circle" aria-hidden="true"></i><span class="step-label"><?= $e($t('import.url.step_check')) ?></span><span class="step-time"></span></li>
                    <li data-step="download"><i class="bi bi-circle" aria-hidden="true"></i><span class="step-label"><?= $e($t('import.url.step_download')) ?></span><span class="step-time"></span></li>
                    <li data-step="ask"><i class="bi bi-circle" aria-hidden="true"></i><span class="step-label"><?= $e($t('import.url.step_ask')) ?></span><span class="step-time"></span></li>
                    <li data-step="parse"><i class="bi bi-circle" aria-hidden="true"></i><span class="step-label"><?= $e($t('import.url.step_parse')) ?></span><span class="step-time"></span></li>
                </ol>
            </div>

            <div class="card mt-3 d-none" id="urlImportPreview" aria-live="polite">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span><i class="bi bi-eye"></i> <?= $e($t('recipe.preview')) ?> <span class="badge text-bg-secondary"><?= $e($t('import.url.not_saved')) ?></span></span>
                    <a class="small text-body-secondary text-truncate" id="previewSource" href="#" target="_blank" rel="noopener noreferrer" style="max-width: 55%"></a>
                </div>
                <div class="card-body">
                    <h3 class="h4 recipe-title mb-1" id="previewTitle"></h3>
                    <p class="text-body-secondary d-none" id="previewDescription"></p>
                    <div class="my-3">
                        <div class="d-flex flex-wrap align-items-center gap-2" id="previewMeta"></div>
                        <div class="preview-tags d-flex flex-wrap gap-2 mt-2 d-none" id="previewTags"></div>
                    </div>

                    <div class="row g-4">
                        <div class="col-md-5">
                            <h4 class="section-label h6"><?= $e($t('recipe.ingredients')) ?></h4>
                            <ul class="mb-0" id="previewIngredients"></ul>
                        </div>
                        <div class="col-md-7">
                            <h4 class="section-label h6"><?= $e($t('recipe.steps_label')) ?></h4>
                            <ol class="mb-0" id="previewSteps"></ol>
                        </div>
                    </div>

                    <div class="mt-3 d-none" id="previewImageWrap">
                        <img class="img-fluid rounded" id="previewImage" alt="<?= $e($t('import.url.recipe_picture')) ?>" loading="lazy" referrerpolicy="no-referrer" style="max-height: 220px">
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-link text-body-secondary" id="btnDiscardPreview"><?= $e($t('common.discard')) ?></button>
                    <button type="button" class="btn btn-primary" id="btnImportPreview"><i class="bi bi-upload"></i> <?= $e($t('import.recipe')) ?></button>
                </div>
            </div>
        </div>
    </section>
<?php endif; ?>

    <section class="card shadow-sm mb-4">
        <div class="card-body">
            <h2 class="h4 mb-1"><i class="bi bi-filetype-json"></i> <?= $e($t('import.json.title')) ?></h2>
            <p class="small text-body-secondary mb-3"><?= $e($t('import.json.description')) ?></p>

            <div class="alert alert-danger d-none" id="importError"></div>

            <div class="dropzone" id="dropzone">
                <i class="bi bi-file-earmark-code"></i>
                <p class="mb-1"><?= $e($t('import.dropzone.before')) ?> <code>.json</code> / <code>.zip</code> <?= $e($t('import.dropzone.or')) ?></p>
                <label class="btn btn-outline-primary btn-sm mb-0" for="importFile"><?= $e($t('import.dropzone.choose')) ?></label>
                <input type="file" id="importFile" accept=".json,.zip,application/json,application/zip" hidden>
            </div>
            <p class="small text-body-secondary mt-2 mb-0 d-none" id="importFileName"></p>

            <?php if ($can('recipe_delete')): ?>
                <div class="form-check mt-3 d-none" id="replaceWrap">
                    <input class="form-check-input" type="checkbox" id="importReplace">
                    <label class="form-check-label" for="importReplace"><?= $e($t('import.replace')) ?></label>
                    <div class="form-text text-danger"><?= $e($t('import.replace_hint')) ?></div>
                </div>
            <?php endif; ?>

            <label class="form-label mt-3" for="importText"><?= $e($t('import.paste')) ?></label>
            <textarea class="form-control font-monospace small" id="importText" rows="8" spellcheck="false" placeholder='{"title": "…"}'></textarea>

            <details class="mt-3">
                <summary class="small text-body-secondary"><?= $e($t('import.expected_format')) ?></summary>
                <pre class="code-sample mt-2"><?= $e(json_encode($example, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></pre>
                <p class="small text-body-secondary mb-0"><?= $e($t('import.format_hint')) ?></p>
            </details>
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <a class="btn btn-link text-body-secondary" href="<?= $e($url('/')) ?>"><?= $e($t('common.cancel')) ?></a>
            <button type="button" class="btn btn-primary" id="btnDoImport"><i class="bi bi-upload"></i> <?= $e($t('import.import')) ?></button>
        </div>
    </section>
</div>
</main>
