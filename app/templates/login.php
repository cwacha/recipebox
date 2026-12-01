<?php
/**
 * @var \Closure $e
 * @var \Closure $url
 * @var \Closure $csrf
 * @var \Closure $t
 * @var string   $next
 * @var string   $username
 * @var ?string  $error
 * @var bool     $guestsAllowed
 * @var bool     $passkeyEnabled
 * @var ?array   $passkeyConditionalOptions
 */
$hasPasskeyConditionalOptions = $passkeyConditionalOptions !== null;
?>
<main class="container py-5"><div class="auth-narrow">
    <div class="text-center mb-4">
        <div class="display-4">🍳</div>
        <h1 class="recipe-title h2"><?= $e($t('common.sign_in')) ?></h1>
    </div>

    <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert"><?= $e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= $e($url('/login')) ?>" class="card card-body shadow-sm p-4">
        <input type="hidden" name="_csrf" value="<?= $e($csrf()) ?>">
        <input type="hidden" name="next" value="<?= $e($next) ?>">
        <input type="hidden" name="passkey_setup_supported" id="passkeySetupSupported" value="">

        <label class="form-label" for="username"><?= $e($t('account.label')) ?></label>
        <input class="form-control mb-3" id="username" name="username" value="<?= $e($username) ?>" autocomplete="<?= $hasPasskeyConditionalOptions ? 'username webauthn' : 'username' ?>" autocapitalize="none" required<?= $hasPasskeyConditionalOptions ? '' : ' autofocus' ?>>

        <label class="form-label" for="password"><?= $e($t('account.password')) ?></label>
        <input class="form-control mb-3" type="password" id="password" name="password" autocomplete="current-password" required>

        <div class="form-check mb-4">
            <input class="form-check-input" type="checkbox" id="remember" name="remember" value="1">
            <label class="form-check-label" for="remember"><?= $e($t('auth.remember')) ?></label>
        </div>

        <button class="btn btn-primary btn-lg" type="submit"><i class="bi bi-box-arrow-in-right"></i> <?= $e($t('common.sign_in')) ?></button>

        <?php if ($passkeyEnabled): ?>
            <div class="mt-3" id="passkeyLogin" data-conditional="<?= $hasPasskeyConditionalOptions ? '1' : '0' ?>" hidden>
                <button type="button" class="btn btn-outline-primary w-100" id="btnPasskeyLogin"
                    data-options-url="<?= $e($url('/login/passkey/options')) ?>"
                    data-login-url="<?= $e($url('/login/passkey')) ?>"
                    data-next="<?= $e($next) ?>"
                    data-working="<?= $e($t('auth.passkey_working')) ?>"
                    data-failed="<?= $e($t('auth.passkey_failed')) ?>">
                    <i class="bi bi-fingerprint"></i> <?= $e($t('auth.passkey_sign_in')) ?>
                </button>
                <div class="form-text text-center mt-2" id="passkeyLoginStatus" role="status"></div>
            </div>
        <?php endif; ?>
    </form>

    <?php if ($passkeyConditionalOptions !== null): ?>
        <script type="application/json" id="passkeyLoginOptions"><?= json_encode($passkeyConditionalOptions, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <?php endif; ?>

    <?php if ($guestsAllowed): ?>
        <p class="text-center mt-3"><a href="<?= $e($url('/')) ?>"><?= $e($t('auth.continue_guest')) ?></a> <span class="text-body-secondary small"><?= $e($t('auth.read_only')) ?></span></p>
    <?php endif; ?>
</div></main>
