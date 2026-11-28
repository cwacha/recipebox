<?php
/**
 * @var \Closure $e
 * @var \Closure $url
 * @var \Closure $csrf
 * @var \Closure $t
 * @var array<string, mixed> $account
 * @var bool $isSelf
 * @var array<string, string> $errors
 */
$id = $account['id'];
$invalid = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
?>
<main class="container py-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= $e($url('/admin')) ?>"><?= $e($t('admin.title')) ?></a></li>
            <li class="breadcrumb-item"><a href="<?= $e($url('/admin/accounts')) ?>"><?= $e($t('accounts.title')) ?></a></li>
            <li class="breadcrumb-item"><a href="<?= $e($url('/admin/account?id=' . rawurlencode($id))) ?>"><?= $e($id) ?></a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= $e($t('admin.account.password')) ?></li>
        </ol>
    </nav>

    <h1 class="recipe-title h2 mb-1"><?= $e($t('admin.password.title')) ?></h1>
    <p class="text-body-secondary"><?= $e($t('admin.password.account')) ?> <strong><?= $e($id) ?></strong><?= $isSelf ? ' ' . $e($t('admin.password.you')) : '' ?></p>

    <?php if (isset($errors['form'])): ?>
        <div class="alert alert-danger" role="alert"><?= $e($errors['form']) ?></div>
    <?php endif; ?>

    <div class="admin-form">
    <form method="post" action="<?= $e($url('/admin/account/password')) ?>" class="card card-body shadow-sm p-4" autocomplete="off">
        <input type="hidden" name="_csrf" value="<?= $e($csrf()) ?>">
        <input type="hidden" name="id" value="<?= $e($id) ?>">

        <label class="form-label" for="new_password"><?= $e($t('admin.password.new')) ?></label>
        <input class="form-control<?= $invalid('new_password') ?>" type="password" id="new_password" name="new_password" autocomplete="new-password" autofocus>
        <div class="invalid-feedback"><?= $e($errors['new_password'] ?? '') ?></div>

        <label class="form-label mt-3" for="confirm_password"><?= $e($t('admin.password.repeat')) ?></label>
        <input class="form-control<?= $invalid('confirm_password') ?>" type="password" id="confirm_password" name="confirm_password" autocomplete="new-password">
        <div class="invalid-feedback"><?= $e($errors['confirm_password'] ?? '') ?></div>

        <div class="form-text mt-2"><?= $e($t('admin.password.hint', ['count' => 8])) ?></div>

        <?php if (!$isSelf): ?>
            <hr>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="disable" name="disable" value="1">
                <label class="form-check-label" for="disable"><?= $e($t('admin.password.disable')) ?></label>
            </div>
        <?php endif; ?>

        <div class="d-flex justify-content-end gap-2 mt-4">
            <a class="btn btn-link text-body-secondary" href="<?= $e($url('/admin/account?id=' . rawurlencode($id))) ?>"><?= $e($t('common.cancel')) ?></a>
            <button class="btn btn-primary" type="submit"><i class="bi bi-check-lg"></i> <?= $e($t('admin.password.save')) ?></button>
        </div>
    </form>
    </div>
</main>
