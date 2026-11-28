<?php
/**
 * @var \Closure $e
 * @var \Closure $url
 * @var \Closure $csrf
 * @var \Closure $can
 * @var \Closure $t
 * @var array{isNew: bool, id: string, permissions: list<string>, extra: string} $form
 * @var array<string, string> $errors
 * @var list<string> $known    every permission that exists
 * @var list<string> $custom   permissions of this role that are not known yet
 * @var list<string> $members  accounts that have the role
 * @var bool $isProtected
 */
use App\Auth\PermissionCatalog;

$isNew = $form['isNew'];
$groups = [
    'roles.views' => array_values(array_filter($known, PermissionCatalog::isView(...))),
    'common.actions' => array_values(array_filter($known, static fn (string $p): bool => !PermissionCatalog::isView($p))),
];
$invalid = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
?>
<main class="container py-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= $e($url('/admin')) ?>"><?= $e($t('admin.title')) ?></a></li>
            <li class="breadcrumb-item"><a href="<?= $e($url('/admin/roles')) ?>"><?= $e($t('roles.title')) ?></a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= $isNew ? $e($t('roles.new')) : $e($form['id']) ?></li>
        </ol>
    </nav>

    <h1 class="recipe-title h2 mb-4"><?= $isNew ? $e($t('roles.new')) : ($isProtected ? $e($form['id']) : $e($t('roles.edit_title'))) ?></h1>

    <div class="admin-form">
    <?php if (isset($errors['form'])): ?>
        <div class="alert alert-danger" role="alert"><?= $e($errors['form']) ?></div>
    <?php endif; ?>
    <?php if ($isProtected): ?>
        <div class="alert alert-info"><i class="bi bi-info-circle"></i> <?= $e($t('roles.protected_info')) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= $e($url('/admin/role/edit')) ?>" class="card card-body shadow-sm p-4" novalidate>
        <input type="hidden" name="_csrf" value="<?= $e($csrf()) ?>">
        <input type="hidden" name="mode" value="<?= $isNew ? 'new' : 'edit' ?>">

        <div class="mb-3" style="max-width: 320px">
            <label class="form-label" for="id"><?= $e($t('roles.id')) ?></label>
            <?php if ($isNew): ?>
                <input class="form-control<?= $invalid('id') ?>" id="id" name="id" value="<?= $e($form['id']) ?>" maxlength="32" autocapitalize="none" required autofocus>
                <div class="invalid-feedback"><?= $e($errors['id'] ?? '') ?></div>
                <div class="form-text"><?= $e($t('roles.id_hint')) ?></div>
            <?php else: ?>
                <input class="form-control" id="id" value="<?= $e($form['id']) ?>" disabled>
                <input type="hidden" name="id" value="<?= $e($form['id']) ?>">
            <?php endif; ?>
        </div>

        <h2 class="section-label h6"><?= $e($t('roles.permissions_label')) ?></h2>
        <?php if (isset($errors['permissions'])): ?><div class="text-danger small mb-2"><?= $e($errors['permissions']) ?></div><?php endif; ?>

        <?php foreach ($groups as $labelKey => $permissions): ?>
            <div class="mb-3">
                <div class="small fw-semibold text-body-secondary mb-1"><?= $e($t($labelKey)) ?></div>
                <div class="row g-1">
                    <?php foreach ($permissions as $permission): ?>
                        <?php $fieldId = 'perm-' . md5($permission); ?>
                        <div class="col-md-6">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="<?= $fieldId ?>" name="permissions[]" value="<?= $e($permission) ?>"
                                    <?= in_array($permission, $form['permissions'], true) || $isProtected ? 'checked' : '' ?><?= $isProtected ? ' disabled' : '' ?>>
                                <label class="form-check-label" for="<?= $fieldId ?>">
                                    <code class="perm <?= PermissionCatalog::isView($permission) ? 'perm-view' : ($permission === 'ALL' ? 'perm-all' : '') ?>"><?= $e($permission) ?></code>
                                    <span class="small text-body-secondary d-block"><?= $e($t('permission.' . $permission . '.description', [], PermissionCatalog::describe($permission))) ?></span>
                                </label>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <?php if (!$isProtected): ?>
            <?php if ($custom !== []): ?>
                <div class="mb-3">
                    <div class="small fw-semibold text-body-secondary mb-1"><?= $e($t('roles.not_listed')) ?></div>
                    <?php foreach ($custom as $permission): ?>
                        <?php $fieldId = 'perm-' . md5($permission); ?>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="<?= $fieldId ?>" name="permissions[]" value="<?= $e($permission) ?>" checked>
                            <label class="form-check-label" for="<?= $fieldId ?>"><code class="perm"><?= $e($permission) ?></code></label>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div class="mb-2">
                <label class="form-label" for="extra"><?= $e($t('roles.additional')) ?></label>
                <textarea class="form-control font-monospace" id="extra" name="extra" rows="2" placeholder="<?= $e($t('roles.additional_placeholder')) ?>"><?= $e($form['extra']) ?></textarea>
                <div class="form-text"><?= $t('roles.additional_hint') ?></div>
            </div>
        <?php endif; ?>

        <?php if (!$isNew): ?>
            <div class="small text-body-secondary mt-2">
                <?= $e($t('roles.accounts_with')) ?>
                <?php if ($members === []): ?><?= $e($t('roles.none')) ?><?php endif; ?>
                <?php foreach ($members as $member): ?>
                    <?php if ($can('/admin/account')): ?><a class="tag text-decoration-none" href="<?= $e($url('/admin/account?id=' . rawurlencode($member))) ?>"><?= $e($member) ?></a><?php else: ?><span class="tag"><?= $e($member) ?></span><?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="d-flex justify-content-between align-items-center mt-4 pt-3 border-top">
            <div>
                <?php if (!$isNew && !$isProtected && $can('role_delete')): ?>
                    <button class="btn btn-outline-danger" type="submit" form="deleteRole"><i class="bi bi-trash3"></i> <?= $e($t('roles.delete')) ?></button>
                <?php endif; ?>
            </div>
            <div class="d-flex gap-2">
                <a class="btn btn-link text-body-secondary" href="<?= $e($url('/admin/roles')) ?>"><?= $e($isProtected ? $t('common.back') : $t('common.cancel')) ?></a>
                <?php if (!$isProtected): ?>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-check-lg"></i> <?= $e($t('roles.save')) ?></button>
                <?php endif; ?>
            </div>
        </div>
    </form>

    <?php if (!$isNew && !$isProtected && $can('role_delete')): ?>
        <form id="deleteRole" method="post" action="<?= $e($url('/admin/role/delete')) ?>" data-confirm="<?= $e($t('roles.delete_confirm', ['id' => $form['id'], 'count' => count($members)])) ?>">
            <input type="hidden" name="_csrf" value="<?= $e($csrf()) ?>">
            <input type="hidden" name="id" value="<?= $e($form['id']) ?>">
        </form>
    <?php endif; ?>
    </div>
</main>
