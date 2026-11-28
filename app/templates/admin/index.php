<?php

/**
 * @var \Closure $e
 * @var \Closure $url
 * @var \Closure $can
 * @var \Closure $t
 * @var int    $accountCount
 * @var int    $signInCount
 * @var int    $roleCount
 * @var int    $permissionCount
 * @var int    $languageCount
 * @var bool   $defaultPassword
 * @var string $version           the application version from the root VERSION file
 * @var string $appTitle          the configured site title
 */
$tiles = [
    ['/admin/accounts', 'bi-people', $accountCount, $t('accounts.title'), $t('admin.tiles.can_sign_in', ['count' => $signInCount]), '/admin/accounts'],
    ['/admin/roles', 'bi-diagram-3', $roleCount, $t('roles.title'), $t('admin.tiles.permissions', ['count' => $permissionCount]), '/admin/roles'],
    ['/admin/translator', 'bi-translate', $languageCount, $t('admin.tiles.languages'), $t('admin.tiles.translations', ['count' => $languageCount]), '/admin/translator'],
];
?>
<main class="container py-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item active" aria-current="page"><?= $e($t('admin.title')) ?></li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="recipe-title h2 mb-0"><i class="bi bi-shield-lock"></i> <?= $e($t('admin.title')) ?></h1>
    </div>
    <?= $this->render('admin/_nav', ['section' => 'overview']) ?>

    <?php if ($defaultPassword): ?>
        <div class="alert alert-warning d-flex gap-3 align-items-start" role="alert">
            <i class="bi bi-exclamation-triangle-fill fs-4"></i>
            <div>
                <strong><?= $e($t('admin.default_password_title')) ?></strong>
                <?= $e($t('admin.default_password_body')) ?>
                <a class="alert-link" href="<?= $e($url('/admin/account/password?id=admin')) ?>"><?= $e($t('admin.set_new_password')) ?></a>.
            </div>
        </div>
    <?php endif; ?>

    <div class="row g-4 mb-4">
        <?php foreach ($tiles as [$permission, $icon, $count, $label, $detail, $path]): ?>
            <?php if ($can($permission)): ?>
                <div class="col-md-4">
                    <a class="card admin-tile h-100 text-decoration-none" href="<?= $e($url($path)) ?>">
                        <div class="card-body d-flex align-items-center gap-3">
                            <i class="bi <?= $icon ?> display-5 text-primary"></i>
                            <div>
                                <div class="display-6 lh-1"><?= $count ?></div>
                                <div class="fw-semibold"><?= $e($label) ?></div>
                                <div class="small text-body-secondary"><?= $e($detail) ?></div>
                            </div>
                        </div>
                    </a>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>

    <h2 class="section-label h6"><?= $e($t('admin.quick_actions')) ?></h2>
    <div class="d-flex flex-wrap gap-2 mb-4">
        <?php if ($can('/admin/account/edit')): ?>
            <a class="btn btn-primary" href="<?= $e($url('/admin/account/edit')) ?>"><i class="bi bi-person-plus"></i> <?= $e($t('admin.new_account')) ?></a>
        <?php endif; ?>
        <?php if ($can('/admin/role/edit')): ?>
            <a class="btn btn-outline-primary" href="<?= $e($url('/admin/role/edit')) ?>"><i class="bi bi-plus-circle"></i> <?= $e($t('admin.new_role')) ?></a>
        <?php endif; ?>
        <?php if ($can('/admin/config')): ?>
            <a class="btn btn-outline-secondary" href="<?= $e($url('/admin/config')) ?>"><i class="bi bi-sliders"></i> <?= $e($t('config.title')) ?></a>
        <?php endif; ?>
        <?php if ($can('/admin/translator')): ?>
            <a class="btn btn-outline-secondary" href="<?= $e($url('/admin/translator')) ?>"><i class="bi bi-translate"></i> <?= $e($t('translator.title')) ?></a>
        <?php endif; ?>
    </div>

    <h2 class="section-label h6"><?= $e($t('admin.how_access_works')) ?></h2>
    <ul class="text-body-secondary">
        <li><?= $t('admin.access_1') ?></li>
        <li><?= $t('admin.access_2') ?></li>
        <li><?= $t('admin.access_3') ?></li>
        <li><?= $t('admin.access_4') ?></li>
    </ul>
</main>
<footer class="py-4 text-center text-body-secondary small no-print">
    <?= $e($appTitle) ?> <span class="mx-3"></span> <i class="bi bi-tag"></i> <?= $e($t('admin.version', ['version' => $version])) ?>
</footer>