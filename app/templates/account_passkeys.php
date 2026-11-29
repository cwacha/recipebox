<?php
/**
 * @var \Closure $e
 * @var \Closure $url
 * @var \Closure $csrf
 * @var \Closure $t
 * @var string $accountId
 * @var list<array{id: string, label: string, created: string, lastUsed: string, backedUp: bool}> $credentials
 * @var bool $passkeyEnabled
 */
?>
<main class="container py-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= $e($url('/')) ?>"><?= $e($t('recipe.all_recipes')) ?></a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= $e($t('auth.passkeys')) ?></li>
        </ol>
    </nav>

    <h1 class="recipe-title h2 mb-1"><?= $e($t('auth.passkeys')) ?></h1>
    <p class="text-body-secondary"><?= $e($t('account.label')) ?> <strong><?= $e($accountId) ?></strong></p>

    <?php if (!$passkeyEnabled): ?>
        <div class="alert alert-warning" role="alert"><?= $e($t('auth.passkey_unavailable')) ?></div>
    <?php else: ?>
        <p class="text-body-secondary"><?= $e($t('auth.passkeys_description')) ?></p>

        <div class="form-narrow mb-4">
            <div class="card card-body shadow-sm p-4">
                <h2 class="h5 mb-3"><?= $e($t('auth.passkey_add')) ?></h2>

                <div class="alert alert-warning d-none" id="passkeyUnsupported" role="alert"><?= $e($t('auth.passkey_unsupported')) ?></div>

                <div id="passkeyAddForm">
                    <label class="form-label" for="passkeyPassword"><?= $e($t('auth.current_password')) ?></label>
                    <input class="form-control mb-3" type="password" id="passkeyPassword" autocomplete="current-password">

                    <div class="d-flex justify-content-end">
                        <button class="btn btn-primary" type="button" id="btnAddPasskey"
                            data-account="<?= $e($accountId) ?>"
                            data-options-url="<?= $e($url('/account/passkeys/options')) ?>"
                            data-register-url="<?= $e($url('/account/passkeys/register')) ?>"
                            data-working="<?= $e($t('auth.passkey_working')) ?>"
                            data-failed="<?= $e($t('auth.passkey_failed')) ?>"
                            data-password-wrong="<?= $e($t('auth.current_password_wrong')) ?>">
                            <i class="bi bi-fingerprint"></i> <?= $e($t('auth.passkey_add')) ?>
                        </button>
                    </div>
                    <div class="form-text mt-2" id="passkeyAddStatus" role="status"></div>
                </div>
            </div>
        </div>

        <h2 class="h5"><?= $e($t('auth.passkey_registered')) ?></h2>
        <?php if ($credentials === []): ?>
            <p class="text-body-secondary"><?= $e($t('auth.passkey_none')) ?></p>
        <?php else: ?>
            <div class="list-group mb-4">
                <?php foreach ($credentials as $credential): ?>
                    <div class="list-group-item py-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                            <div>
                                <div class="fw-semibold">
                                    <?= $e($credential['label']) ?>
                                    <?php if ($credential['backedUp']): ?>
                                        <span class="badge text-bg-info"><?= $e($t('auth.passkey_synced')) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="small text-body-secondary">
                                    <?= $e($t('auth.passkey_created_at')) ?> <?= $e($credential['created']) ?>
                                    <?php if ($credential['lastUsed'] !== ''): ?>
                                        · <?= $e($t('auth.passkey_last_used')) ?> <?= $e($credential['lastUsed']) ?>
                                    <?php else: ?>
                                        · <?= $e($t('auth.passkey_never')) ?>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <form method="post" action="<?= $e($url('/account/passkeys/delete')) ?>" data-confirm="<?= $e($t('auth.passkey_delete_confirm')) ?>">
                                <input type="hidden" name="_csrf" value="<?= $e($csrf()) ?>">
                                <input type="hidden" name="credential_id" value="<?= $e($credential['id']) ?>">
                                <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash"></i> <?= $e($t('auth.passkey_delete')) ?></button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <a class="btn btn-link text-body-secondary px-0" href="<?= $e($url('/')) ?>"><?= $e($t('common.cancel')) ?></a>
</main>
