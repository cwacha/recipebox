<?php
/**
 * @var \Closure $e
 * @var \Closure $url
 * @var \Closure $t
 * @var string $accountId
 * @var string $next
 */
?>
<main class="container py-5">
    <div class="auth-narrow">
        <div class="card card-body shadow-sm p-4">
            <div class="text-center mb-3">
                <div class="display-6"><i class="bi bi-fingerprint"></i></div>
                <h1 class="recipe-title h2 mt-2"><?= $e($t('auth.passkey_setup_title')) ?></h1>
            </div>

            <p class="text-body-secondary"><?= $e($t('auth.passkey_setup_intro')) ?></p>

            <div class="alert alert-warning d-none" id="passkeySetupUnsupported" role="alert"><?= $e($t('auth.passkey_unsupported')) ?></div>

            <div id="passkeySetup" data-account="<?= $e($accountId) ?>" data-next="<?= $e($next) ?>" data-next-url="<?= $e($url($next)) ?>" hidden>
                <div class="d-grid gap-2">
                    <button class="btn btn-primary btn-lg" type="button" id="btnSetupPasskey"
                        data-options-url="<?= $e($url('/account/passkeys/options')) ?>"
                        data-register-url="<?= $e($url('/account/passkeys/register')) ?>"
                        data-working="<?= $e($t('auth.passkey_working')) ?>"
                        data-failed="<?= $e($t('auth.passkey_failed')) ?>">
                        <i class="bi bi-fingerprint"></i> <?= $e($t('auth.passkey_setup_button')) ?>
                    </button>
                    <button class="btn btn-link text-body-secondary" type="button" id="btnDismissPasskeySetup"><?= $e($t('auth.passkey_setup_dismiss')) ?></button>
                </div>
                <div class="form-text text-center mt-2" id="passkeySetupStatus" role="status"></div>
            </div>
        </div>
    </div>
</main>
