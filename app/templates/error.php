<?php
/**
 * @var \Closure $e
 * @var \Closure $url
 * @var \Closure $t
 * @var int      $status
 * @var string   $message
 */
?>
<main class="container py-5 text-center">
    <div class="display-1">🍽️</div>
    <h1 class="recipe-title mt-3"><?= $e(match ($status) { 401 => $t('error.401.title'), 403 => $t('error.403.title'), 404 => $t('error.404.title'), default => $t('error.default.title') }) ?></h1>
    <p class="text-body-secondary"><?= $e($message) ?></p>
    <?php if ($status === 401 || $status === 403): ?>
        <a class="btn btn-primary" href="<?= $e($url('/login')) ?>"><i class="bi bi-box-arrow-in-right"></i> <?= $e($t('common.sign_in')) ?></a>
    <?php endif; ?>
    <a class="btn btn-outline-secondary" href="<?= $e($url('/')) ?>"><i class="bi bi-arrow-left"></i> <?= $e($t('error.back')) ?></a>
</main>
