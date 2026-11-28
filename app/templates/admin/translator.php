<?php
/**
 * @var \Closure $e
 * @var \Closure $url
 * @var \Closure $can
 * @var \Closure $csrf
 * @var \Closure $t
 * @var list<\App\I18n\Language> $languages
 * @var int $total
 * @var array<string, string> $form
 * @var array<string, string> $errors
 * @var string $configured
 * @var string $lang
 * @var \App\I18n\Language $currentLanguage
 */
$invalid = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
$override = $lang !== $configured;
$canEdit = $can('translator_edit');
?>
<main class="container py-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= $e($url('/admin')) ?>"><?= $e($t('admin.title')) ?></a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= $e($t('translator.title')) ?></li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="recipe-title h2 mb-0"><i class="bi bi-translate"></i> <?= $e($t('translator.title')) ?></h1>
        <span class="badge text-bg-secondary align-self-center"><?= $e($t('translator.strings')) ?>: <?= $total ?></span>
    </div>
    <?= $this->render('admin/_nav', ['section' => 'translator']) ?>

    <?php if ($override): ?>
        <div class="alert alert-info d-flex gap-2 align-items-start">
            <i class="bi bi-eye"></i>
            <div><?= $e($t('translator.override_notice', ['name' => $currentLanguage->label(), 'code' => $lang, 'configured' => $configured])) ?></div>
        </div>
    <?php endif; ?>

    <p class="text-body-secondary"><?= $e($t('translator.intro')) ?></p>

    <div class="table-responsive mb-4">
        <table class="table align-middle admin-table">
            <thead>
                <tr>
                    <th><?= $e($t('translator.language')) ?></th>
                    <th><?= $e($t('translator.author')) ?></th>
                    <th style="min-width: 220px"><?= $e($t('translator.progress')) ?></th>
                    <th class="text-end"><?= $e($t('translator.actions')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($languages as $language): ?>
                    <tr>
                        <td>
                            <div class="fw-semibold">
                                <?= $e($language->label()) ?>
                                <code class="text-body-secondary"><?= $e($language->code) ?></code>
                            </div>
                            <div class="d-flex flex-wrap gap-1 mt-1">
                                <?php if ($language->isCore()): ?><span class="badge text-bg-primary"><?= $e($t('translator.core')) ?></span><?php endif; ?>
                                <?php if ($language->shipped && !$language->isCore()): ?><span class="badge text-bg-secondary"><?= $e($t('translator.shipped')) ?></span><?php endif; ?>
                                <?php if ($language->localOnly): ?><span class="badge text-bg-warning"><?= $e($t('translator.local_only')) ?></span><?php endif; ?>
                                <?php if ($language->shipped && $language->hasLocalEdits()): ?><span class="badge text-bg-info"><?= $e($t('translator.local_edits')) ?></span><?php endif; ?>
                            </div>
                        </td>
                        <td class="text-body-secondary small"><?= $e($language->author !== '' ? $language->author : '–') ?></td>
                        <td>
                            <div class="d-flex justify-content-between small mb-1">
                                <span><?= $e($t('translator.own', ['translated' => $language->translated, 'total' => $language->total, 'percent' => $language->percent()])) ?></span>
                                <span class="text-body-secondary"><?= $language->percent() ?>%</span>
                            </div>
                            <div class="progress" role="progressbar" aria-valuenow="<?= $language->percent() ?>" aria-valuemin="0" aria-valuemax="100" style="height: .55rem">
                                <div class="progress-bar" style="width: <?= $language->percent() ?>%"></div>
                            </div>

                        </td>
                        <td class="text-end text-nowrap">
                            <?php if ($can('/admin/translator/edit')): ?>
                                <a class="btn btn-sm btn-outline-secondary" href="<?= $e($url('/admin/translator/edit?lang=' . rawurlencode($language->code))) ?>" title="<?= $e($t('translator.edit')) ?>"><i class="bi bi-pencil"></i></a>
                            <?php endif; ?>
                            <a class="btn btn-sm btn-outline-secondary" href="<?= $e($url('/admin/translator/download?lang=' . rawurlencode($language->code))) ?>" title="<?= $e($t('translator.download_merged')) ?>"><i class="bi bi-download"></i></a>
                            <?php if ($canEdit && ($language->hasLocalEdits() || $language->localOnly)): ?>
                                <form class="d-inline" method="post" action="<?= $e($url('/admin/translator/discard')) ?>" data-confirm="<?= $e($t($language->shipped ? 'translator.discard_confirm' : 'translator.delete_confirm', ['name' => $language->label()])) ?>">
                                    <input type="hidden" name="_csrf" value="<?= $e($csrf()) ?>">
                                    <input type="hidden" name="lang" value="<?= $e($language->code) ?>">
                                    <button class="btn btn-sm btn-outline-danger" type="submit" title="<?= $e($language->shipped ? $t('translator.discard') : $t('translator.delete')) ?>"><i class="bi bi-arrow-counterclockwise"></i></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($canEdit): ?>
    <section class="card shadow-sm" style="max-width: 760px">
        <div class="card-body">
            <h2 class="h5 mb-3"><i class="bi bi-plus-circle"></i> <?= $e($t('translator.new')) ?></h2>

            <?php if (isset($errors['form'])): ?>
                <div class="alert alert-danger" role="alert"><?= $e($errors['form']) ?></div>
            <?php endif; ?>

            <form method="post" action="<?= $e($url('/admin/translator/create')) ?>" class="row g-3" novalidate>
                <input type="hidden" name="_csrf" value="<?= $e($csrf()) ?>">

                <div class="col-md-4">
                    <label class="form-label" for="language-code"><?= $e($t('translator.code')) ?></label>
                    <input class="form-control<?= $invalid('code') ?>" id="language-code" name="code" value="<?= $e($form['code']) ?>" maxlength="32" autocapitalize="none" required>
                    <div class="invalid-feedback"><?= $e($errors['code'] ?? '') ?></div>
                    <div class="form-text"><?= $e($t('translator.code_hint')) ?></div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="language-name"><?= $e($t('translator.name')) ?></label>
                    <input class="form-control<?= $invalid('name') ?>" id="language-name" name="name" value="<?= $e($form['name']) ?>" maxlength="80" required>
                    <div class="invalid-feedback"><?= $e($errors['name'] ?? '') ?></div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="language-author"><?= $e($t('translator.author')) ?></label>
                    <input class="form-control<?= $invalid('author') ?>" id="language-author" name="author" value="<?= $e($form['author']) ?>" maxlength="80">
                    <div class="invalid-feedback"><?= $e($errors['author'] ?? '') ?></div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="language-direction"><?= $e($t('translator.direction')) ?></label>
                    <select class="form-select" id="language-direction" name="direction">
                        <option value="ltr"<?= $form['direction'] === 'ltr' ? ' selected' : '' ?>><?= $e($t('translator.ltr')) ?></option>
                        <option value="rtl"<?= $form['direction'] === 'rtl' ? ' selected' : '' ?>><?= $e($t('translator.rtl')) ?></option>
                    </select>
                    <div class="form-text"><?= $e($t('translator.direction_hint')) ?></div>
                </div>
                <div class="col-12 d-flex justify-content-end">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-plus-lg"></i> <?= $e($t('translator.create')) ?></button>
                </div>
            </form>
        </div>
    </section>
    <?php endif; ?>
</main>
