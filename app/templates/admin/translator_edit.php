<?php
/**
 * @var \Closure $e
 * @var \Closure $url
 * @var \Closure $can
 * @var \Closure $csrf
 * @var \Closure $t
 * @var \App\I18n\Language $language
 * @var string $code
 * @var array<string, string> $meta
 * @var list<array{key: string, source: string, value: string, shipped: string, changed: bool}> $rows
 * @var array<string, string> $errors
 * @var int $localEdits
 * @var string $configured
 * @var string $lang
 * @var \App\I18n\Language $currentLanguage
 */
$invalid = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
$highlightPlaceholders = static function (string $text) use ($e): string {
    return (string) preg_replace('/\{[a-z0-9_]+\}/i', '<code>$0</code>', $e($text));
};
$override = $lang !== $configured;
$canEdit = $can('translator_edit');
$untranslatedCount = max(0, $language->total - $language->translated);
?>
<main class="container py-4 translator-page">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= $e($url('/admin')) ?>"><?= $e($t('admin.title')) ?></a></li>
            <li class="breadcrumb-item"><a href="<?= $e($url('/admin/translator')) ?>"><?= $e($t('translator.title')) ?></a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= $e($language->label()) ?></li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="recipe-title h2 mb-1"><?= $e($language->label()) ?> <code class="fs-6 text-body-secondary"><?= $e($code) ?></code></h1>
            <div class="d-flex flex-wrap gap-1">
                <?php if ($language->isCore()): ?><span class="badge text-bg-primary"><?= $e($t('translator.core')) ?></span><?php endif; ?>
                <?php if ($language->shipped && !$language->isCore()): ?><span class="badge text-bg-secondary"><?= $e($t('translator.shipped')) ?></span><?php endif; ?>
                <?php if ($language->localOnly): ?><span class="badge text-bg-warning"><?= $e($t('translator.local_only')) ?></span><?php endif; ?>
                <?php if ($language->shipped && $localEdits > 0): ?><span class="badge text-bg-info"><?= $e($t('translator.local_changes', ['count' => $localEdits])) ?></span><?php endif; ?>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="<?= $e($url('/admin/translator/download?lang=' . rawurlencode($code))) ?>"><i class="bi bi-download"></i> <?= $e($t('translator.download_merged')) ?></a>
            <?php if ($untranslatedCount > 0): ?>
                <a class="btn btn-outline-secondary" href="<?= $e($url('/admin/translator/untranslated?lang=' . rawurlencode($code))) ?>"><i class="bi bi-file-arrow-down"></i> <?= $e($t('translator.download_untranslated')) ?></a>
            <?php endif; ?>
            <?php if ($canEdit && ($localEdits > 0 || $language->localOnly)): ?>
                <form method="post" action="<?= $e($url('/admin/translator/discard')) ?>" data-confirm="<?= $e($t($language->shipped ? 'translator.discard_confirm' : 'translator.delete_confirm', ['name' => $language->label()])) ?>">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf()) ?>">
                    <input type="hidden" name="lang" value="<?= $e($code) ?>">
                    <button class="btn btn-outline-danger" type="submit"><i class="bi bi-arrow-counterclockwise"></i> <?= $e($language->shipped ? $t('translator.discard') : $t('translator.delete')) ?></button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($override): ?>
        <div class="alert alert-info d-flex gap-2 align-items-start">
            <i class="bi bi-eye"></i>
            <div><?= $e($t('translator.override_notice', ['name' => $currentLanguage->label(), 'code' => $lang, 'configured' => $configured])) ?></div>
        </div>
    <?php endif; ?>

    <p class="text-body-secondary"><?= $e($t('translator.edit_intro')) ?></p>

    <?php if (!$canEdit): ?>
        <div class="alert alert-secondary"><i class="bi bi-eye"></i> <?= $e($t('translator.read_only')) ?></div>
    <?php endif; ?>

    <?php if (isset($errors['form'])): ?>
        <div class="alert alert-danger" role="alert"><?= $e($errors['form']) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= $e($url('/admin/translator/edit')) ?>" id="translatorForm" novalidate>
        <input type="hidden" name="_csrf" value="<?= $e($csrf()) ?>">
        <input type="hidden" name="lang" value="<?= $e($code) ?>">

        <div class="card shadow-sm mb-3">
            <div class="card-body row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="meta-name"><?= $e($t('translator.name')) ?></label>
                    <input class="form-control<?= $invalid('name') ?>" id="meta-name" name="meta[name]" value="<?= $e($meta['name'] ?? '') ?>" maxlength="80" required<?= $canEdit ? '' : ' disabled' ?>>
                    <div class="invalid-feedback"><?= $e($errors['name'] ?? '') ?></div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="meta-author"><?= $e($t('translator.author')) ?></label>
                    <input class="form-control<?= $invalid('author') ?>" id="meta-author" name="meta[author]" value="<?= $e($meta['author'] ?? '') ?>" maxlength="80"<?= $canEdit ? '' : ' disabled' ?>>
                    <div class="invalid-feedback"><?= $e($errors['author'] ?? '') ?></div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="meta-direction"><?= $e($t('translator.direction')) ?></label>
                    <select class="form-select" id="meta-direction" name="meta[direction]"<?= $canEdit ? '' : ' disabled' ?>>
                        <option value="ltr"<?= ($meta['direction'] ?? 'ltr') === 'ltr' ? ' selected' : '' ?>><?= $e($t('translator.ltr')) ?></option>
                        <option value="rtl"<?= ($meta['direction'] ?? 'ltr') === 'rtl' ? ' selected' : '' ?>><?= $e($t('translator.rtl')) ?></option>
                    </select>
                    <div class="form-text"><?= $e($t('translator.direction_hint')) ?></div>
                </div>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
            <input type="search" class="form-control" id="translationFilter" placeholder="<?= $e($t('translator.filter')) ?>" style="max-width: 320px">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="onlyUntranslated">
                <label class="form-check-label" for="onlyUntranslated"><?= $e($t('translator.only_untranslated')) ?></label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="onlyChanged">
                <label class="form-check-label" for="onlyChanged"><?= $e($t('translator.only_changed')) ?></label>
            </div>
            <span class="ms-auto small text-body-secondary" id="translationCount"><?= count($rows) ?> / <?= count($rows) ?></span>
        </div>

        <div class="table-responsive">
            <table class="table align-middle admin-table" id="translationTable">
                <thead>
                    <tr>
                        <th style="width: 24%"><?= $e($t('translator.key')) ?></th>
                        <th style="width: 34%"><?= $e($t('translator.english')) ?></th>
                        <th><?= $e($t('translator.translation')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php $initialEmpty = trim($row['value']) === ''; ?>
                        <tr data-key="<?= $e($row['key']) ?>" data-source="<?= $e($row['source']) ?>" data-value="<?= $e($row['value']) ?>" data-shipped="<?= $e($row['shipped']) ?>" data-initial-empty="<?= $initialEmpty ? '1' : '0' ?>" data-changed="<?= $row['changed'] ? '1' : '0' ?>" class="<?= $row['changed'] ? 'table-warning' : '' ?>">
                            <td><code class="small"><?= $e($row['key']) ?></code></td>
                            <td>
                                <div class="small"><?= $highlightPlaceholders($row['source']) ?></div>
                                <?php if ($row['shipped'] !== ''): ?>
                                    <div class="small text-body-secondary mt-1 translation-shipped<?= $row['changed'] ? '' : ' d-none' ?>"><?= $e($t('translator.shipped_value', ['value' => $row['shipped']])) ?></div>
                                <?php endif; ?>

                            </td>
                            <td>
                                <textarea class="form-control translation-input" name="strings[<?= $e($row['key']) ?>]" rows="<?= max(2, min(6, substr_count($row['value'], "\n") + 2)) ?>" spellcheck="true"<?= $canEdit ? '' : ' disabled' ?>><?= $e($row['value']) ?></textarea>
                                <div class="small text-danger d-none translation-missing"><?= $e($t('translator.english_fallback')) ?></div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="translator-savebar">
            <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2">
                <a class="btn btn-link text-body-secondary" href="<?= $e($url('/admin/translator')) ?>"><?= $e($t('translator.back')) ?></a>
                <?php if ($canEdit): ?>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-check-lg"></i> <?= $e($t('translator.save')) ?></button>
                <?php endif; ?>
            </div>
        </div>
    </form>
</main>
