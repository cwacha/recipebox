<?php
/**
 * @var \Closure $e
 * @var \Closure $url
 * @var \Closure $csrf
 * @var \Closure $t
 * @var string   $accountId
 * @var array<string, string> $errors
 */
?>
<main class="container py-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= $e($url('/')) ?>"><?= $e($t('recipe.all_recipes')) ?></a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= $e($t('auth.change_password_title')) ?></li>
        </ol>
    </nav>

    <h1 class="recipe-title h2 mb-1"><?= $e($t('auth.change_password_title')) ?></h1>
    <p class="text-body-secondary"><?= $e($t('auth.account')) ?> <strong><?= $e($accountId) ?></strong></p>

    <div class="form-narrow">
    <form method="post" action="<?= $e($url('/account/password')) ?>" class="card card-body shadow-sm p-4" autocomplete="off">
        <input type="hidden" name="_csrf" value="<?= $e($csrf()) ?>">

        <?php foreach ([['current_password', 'auth.current_password', 'current-password'], ['new_password', 'auth.new_password', 'new-password'], ['confirm_password', 'auth.repeat_password', 'new-password']] as [$field, $labelKey, $auto]): ?>
            <label class="form-label" for="<?= $field ?>"><?= $e($t($labelKey)) ?></label>
            <input class="form-control mb-1<?= isset($errors[$field]) ? ' is-invalid' : '' ?>" type="password" id="<?= $field ?>" name="<?= $field ?>" autocomplete="<?= $auto ?>" required>
            <div class="invalid-feedback mb-2"><?= $e($errors[$field] ?? '') ?></div>
            <div class="mb-2"></div>
        <?php endforeach; ?>

        <div class="form-text mb-3"><?= $e($t('auth.password_hint', ['count' => 8])) ?></div>
        <div class="d-flex justify-content-end gap-2">
            <a class="btn btn-link text-body-secondary" href="<?= $e($url('/')) ?>"><?= $e($t('common.cancel')) ?></a>
            <button class="btn btn-primary" type="submit"><i class="bi bi-check-lg"></i> <?= $e($t('auth.change_password_title')) ?></button>
        </div>
    </form>
    </div>
</main>
