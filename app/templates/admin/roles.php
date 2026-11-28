<?php
/**
 * @var \Closure $e
 * @var \Closure $url
 * @var \Closure $can
 * @var \Closure $t
 * @var array<string, list<string>> $roles   role ID => permissions
 * @var array<string, list<string>> $members role ID => account IDs
 */
?>
<main class="container py-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= $e($url('/admin')) ?>"><?= $e($t('admin.title')) ?></a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= $e($t('roles.title')) ?></li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="recipe-title h2 mb-0"><i class="bi bi-diagram-3"></i> <?= $e($t('roles.title')) ?></h1>
        <?php if ($can('/admin/role/edit')): ?>
            <a class="btn btn-primary" href="<?= $e($url('/admin/role/edit')) ?>"><i class="bi bi-plus-circle"></i> <?= $e($t('roles.new')) ?></a>
        <?php endif; ?>
    </div>
    <?= $this->render('admin/_nav', ['section' => 'roles']) ?>

    <div class="vstack gap-3">
        <?php foreach ($roles as $roleId => $permissions): ?>
            <?php $roleId = (string) $roleId; ?>
            <section class="card shadow-sm">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <h2 class="h5 mb-0"><code><?= $e($roleId) ?></code>
                                <?php if ($roleId === 'all'): ?><span class="badge text-bg-secondary align-middle" title="<?= $e($t('roles.built_in_title')) ?>"><?= $e($t('roles.built_in')) ?></span><?php endif; ?>
                            </h2>
                            <div class="small text-body-secondary">
                                <?= $e($t('roles.permissions', ['count' => count($permissions)])) ?> ·
                                <?php if ($members[$roleId] === []): ?>
                                    <?= $e($t('roles.no_accounts')) ?>
                                <?php else: ?>
                                    <?= $e($t('roles.accounts')) ?>
                                    <?php foreach ($members[$roleId] as $member): ?>
                                        <?php if ($can('/admin/account')): ?>
                                            <a href="<?= $e($url('/admin/account?id=' . rawurlencode($member))) ?>"><?= $e($member) ?></a>
                                        <?php else: ?><?= $e($member) ?><?php endif; ?>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($can('/admin/role/edit')): ?>
                            <a class="btn btn-sm btn-outline-secondary" href="<?= $e($url('/admin/role/edit?id=' . rawurlencode($roleId))) ?>"><i class="bi bi-<?= $roleId === 'all' ? 'eye' : 'pencil' ?>"></i> <?= $e($roleId === 'all' ? $t('common.view') : $t('common.edit')) ?></a>
                        <?php endif; ?>
                    </div>
                    <?= $this->render('admin/_permissions', ['permissions' => $permissions]) ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
</main>
