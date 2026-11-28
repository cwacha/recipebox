<?php
/**
 * @var \Closure $e
 * @var \Closure $url
 * @var \Closure $can
 * @var \Closure $t
 * @var array<string, array<string, mixed>> $accounts
 */
?>
<main class="container py-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= $e($url('/admin')) ?>"><?= $e($t('admin.title')) ?></a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= $e($t('accounts.title')) ?></li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="recipe-title h2 mb-0"><i class="bi bi-people"></i> <?= $e($t('accounts.title')) ?></h1>
        <?php if ($can('/admin/account/edit')): ?>
            <a class="btn btn-primary" href="<?= $e($url('/admin/account/edit')) ?>"><i class="bi bi-person-plus"></i> <?= $e($t('admin.new_account')) ?></a>
        <?php endif; ?>
    </div>
    <?= $this->render('admin/_nav', ['section' => 'accounts']) ?>

    <div class="table-responsive">
        <table class="table table-hover align-middle admin-table">
            <thead>
                <tr><th><?= $e($t('accounts.account')) ?></th><th><?= $e($t('accounts.name')) ?></th><th><?= $e($t('accounts.email')) ?></th><th><?= $e($t('accounts.roles')) ?></th><th><?= $e($t('accounts.sign_in')) ?></th><th class="text-end"><?= $e($t('accounts.actions')) ?></th></tr>
            </thead>
            <tbody>
                <?php foreach ($accounts as $id => $account): ?>
                    <tr>
                        <td>
                            <?php if ($can('/admin/account')): ?>
                                <a class="fw-semibold" href="<?= $e($url('/admin/account?id=' . rawurlencode((string) $id))) ?>"><?= $e((string) $id) ?></a>
                            <?php else: ?>
                                <span class="fw-semibold"><?= $e((string) $id) ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?= $e($account['fullname']) ?></td>
                        <td><?= $e($account['email']) ?></td>
                        <td>
                            <?php foreach ($account['roles'] as $role): ?><span class="tag"><?= $e($role) ?></span><?php endforeach; ?>
                            <?php if ($account['roles'] === []): ?><span class="text-body-secondary small"><?= $e($t('accounts.no_role')) ?></span><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($account['can_sign_in']): ?>
                                <span class="badge text-bg-success"><?= $e($t('accounts.enabled')) ?></span>
                            <?php else: ?>
                                <span class="badge text-bg-secondary" title="<?= $e($t('accounts.disabled_title')) ?>"><?= $e($t('accounts.disabled')) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <?php if ($can('/admin/account')): ?>
                                <a class="btn btn-sm btn-outline-secondary" href="<?= $e($url('/admin/account?id=' . rawurlencode((string) $id))) ?>" title="<?= $e($t('accounts.details')) ?>"><i class="bi bi-eye"></i></a>
                            <?php endif; ?>
                            <?php if ($can('/admin/account/edit')): ?>
                                <a class="btn btn-sm btn-outline-secondary" href="<?= $e($url('/admin/account/edit?id=' . rawurlencode((string) $id))) ?>" title="<?= $e($t('accounts.edit')) ?>"><i class="bi bi-pencil"></i></a>
                            <?php endif; ?>
                            <?php if ($can('/admin/account/password')): ?>
                                <a class="btn btn-sm btn-outline-secondary" href="<?= $e($url('/admin/account/password?id=' . rawurlencode((string) $id))) ?>" title="<?= $e($t('accounts.password')) ?>"><i class="bi bi-key"></i></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>
