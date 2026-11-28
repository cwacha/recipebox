<?php
/**
 * @var \Closure $e
 * @var \Closure $url
 * @var \Closure $can
 * @var \Closure $csrf
 * @var \Closure $t
 * @var array<string, mixed> $account
 * @var bool $isSelf
 */
$id = $account['id'];
?>
<main class="container py-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= $e($url('/admin')) ?>"><?= $e($t('admin.title')) ?></a></li>
            <?php if ($can('/admin/accounts')): ?><li class="breadcrumb-item"><a href="<?= $e($url('/admin/accounts')) ?>"><?= $e($t('accounts.title')) ?></a></li><?php endif; ?>
            <li class="breadcrumb-item active" aria-current="page"><?= $e($id) ?></li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="recipe-title h2 mb-1"><i class="bi bi-person-circle"></i> <?= $e($account['fullname'] !== '' ? $account['fullname'] : $id) ?></h1>
            <?php if ($isSelf): ?><span class="badge text-bg-primary"><?= $e($t('admin.account.this_is_you')) ?></span><?php endif; ?>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <?php if ($can('/admin/account/edit')): ?>
                <a class="btn btn-primary" href="<?= $e($url('/admin/account/edit?id=' . rawurlencode($id))) ?>"><i class="bi bi-pencil"></i> <?= $e($t('admin.account.edit')) ?></a>
            <?php endif; ?>
            <?php if ($can('/admin/account/password')): ?>
                <a class="btn btn-outline-secondary" href="<?= $e($url('/admin/account/password?id=' . rawurlencode($id))) ?>"><i class="bi bi-key"></i> <?= $e($t('admin.account.password')) ?></a>
            <?php endif; ?>
            <?php if ($can('account_delete') && !$isSelf): ?>
                <form method="post" action="<?= $e($url('/admin/account/delete')) ?>" data-confirm="<?= $e($t('admin.account.delete_confirm', ['id' => $id])) ?>">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf()) ?>">
                    <input type="hidden" name="id" value="<?= $e($id) ?>">
                    <button class="btn btn-outline-danger" type="submit"><i class="bi bi-trash3"></i> <?= $e($t('admin.account.delete')) ?></button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-5">
            <h2 class="section-label h6"><?= $e($t('admin.account.details')) ?></h2>
            <dl class="row mb-0">
                <dt class="col-sm-4"><?= $e($t('admin.account.account_id')) ?></dt><dd class="col-sm-8"><code><?= $e($id) ?></code></dd>
                <dt class="col-sm-4"><?= $e($t('admin.account.name')) ?></dt><dd class="col-sm-8"><?= $account['fullname'] !== '' ? $e($account['fullname']) : '<span class="text-body-secondary">–</span>' ?></dd>
                <dt class="col-sm-4"><?= $e($t('admin.account.email')) ?></dt><dd class="col-sm-8"><?= $account['email'] !== '' ? '<a href="mailto:' . $e($account['email']) . '">' . $e($account['email']) . '</a>' : '<span class="text-body-secondary">–</span>' ?></dd>
                <dt class="col-sm-4"><?= $e($t('admin.account.sign_in')) ?></dt>
                <dd class="col-sm-8">
                    <?php if ($account['can_sign_in']): ?>
                        <span class="badge text-bg-success"><?= $e($t('admin.account.enabled')) ?></span>
                    <?php else: ?>
                        <span class="badge text-bg-secondary"><?= $e($t('admin.account.disabled')) ?></span> <span class="small text-body-secondary"><?= $e($t('admin.account.no_password')) ?></span>
                    <?php endif; ?>
                </dd>
                <dt class="col-sm-4"><?= $e($t('admin.account.roles')) ?></dt>
                <dd class="col-sm-8">
                    <?php foreach ($account['roles'] as $role): ?>
                        <?php if ($can('/admin/role/edit')): ?>
                            <a class="tag text-decoration-none" href="<?= $e($url('/admin/role/edit?id=' . rawurlencode($role))) ?>"><?= $e($role) ?></a>
                        <?php else: ?>
                            <span class="tag"><?= $e($role) ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <?php if ($account['roles'] === []): ?><span class="text-body-secondary"><?= $e($t('admin.account.no_role_hint')) ?></span><?php endif; ?>
                </dd>
            </dl>
        </div>
        <div class="col-lg-7">
            <h2 class="section-label h6"><?= $e($t('admin.account.what_can_do')) ?> <small class="text-body-secondary fw-normal"><?= $e($t('admin.account.combined_roles')) ?></small></h2>
            <?php if ($account['permissions'] === []): ?>
                <p class="text-body-secondary"><?= $t('admin.account.nothing_beyond') ?></p>
            <?php else: ?>
                <?= $this->render('admin/_permissions', ['permissions' => $account['permissions']]) ?>
            <?php endif; ?>
        </div>
    </div>
</main>
