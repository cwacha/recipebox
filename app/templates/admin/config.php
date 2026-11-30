<?php
/**
 * The configuration form is generated from defaults/config.php. ConfigSchema decides which control
 * each setting uses; settings without an entry there are rendered from the type of their default.
 *
 * @var \Closure $e
 * @var \Closure $url
 * @var \Closure $csrf
 * @var \Closure $can
 * @var \Closure $t
 * @var array<string, string> $languageChoices
 * @var array<string, mixed>  $values   defaults with the local configuration applied
 * @var array<string, mixed>  $defaults the shipped defaults
 * @var array<string, string> $errors
 * @var list<array{prefix: string, label: string, icon: string, keys: list<string>}> $groups
 */
$formatDefault = static function (mixed $value) use ($t): string {
    return match (true) {
        $value === null => $t('config.automatic'),
        is_bool($value) => $value ? 'true' : 'false',
        is_array($value) => (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        default => (string) $value === '' ? $t('config.empty') : (string) $value,
    };
};
$short = static fn (string $text, int $limit = 160): string => strlen($text) > $limit ? substr($text, 0, $limit - 1) . '…' : $text;

$changedCount = 0;
foreach ($defaults as $key => $default) {
    if (($values[$key] ?? null) !== $default) {
        $changedCount++;
    }
}
$canEdit = $can('config_edit');
?>
<main class="container py-4 config-page">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= $e($url('/admin')) ?>"><?= $e($t('admin.title')) ?></a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= $e($t('config.title')) ?></li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="recipe-title h2 mb-0"><i class="bi bi-sliders"></i> <?= $e($t('config.title')) ?></h1>
        <?php if ($changedCount > 0): ?>
            <span class="badge text-bg-warning align-self-center"><?= $e($t('config.changed', ['count' => $changedCount])) ?></span>
        <?php endif; ?>
    </div>
    <?= $this->render('admin/_nav', ['section' => 'config']) ?>

    <div class="admin-form">
    <?php if (isset($errors['form'])): ?>
        <div class="alert alert-danger" role="alert"><?= $e($errors['form']) ?></div>
    <?php endif; ?>

    <div class="alert alert-info d-flex gap-3 align-items-start" role="alert">
        <i class="bi bi-info-circle-fill fs-5"></i>
        <div><?= $t('config.intro') ?></div>
    </div>

    <?php if (!$canEdit): ?>
        <div class="alert alert-secondary" role="alert">
            <i class="bi bi-eye"></i> <?= $e($t('config.read_only')) ?>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= $e($url('/admin/config')) ?>" class="vstack gap-4" autocomplete="off" novalidate>
        <input type="hidden" name="_csrf" value="<?= $e($csrf()) ?>">

        <fieldset class="vstack gap-4 border-0 p-0 m-0"<?= $canEdit ? '' : ' disabled' ?>>
        <?php foreach ($groups as $group): ?>
            <section class="card shadow-sm">
                <div class="card-header bg-transparent fw-semibold">
                    <i class="bi <?= $e($group['icon']) ?>"></i> <?= $e($t('config.group.' . ($group['prefix'] === '' ? 'general' : trim($group['prefix'], '_')), [], $group['label'])) ?>
                </div>
                <div class="card-body vstack gap-3">
                    <?php foreach ($group['keys'] as $key): ?>
                        <?php
                        $key = (string) $key;
                        $default = $defaults[$key] ?? null;
                        $value = $values[$key] ?? $default;
                        $meta = \App\Config\ConfigSchema::describe($key, $default, $key === 'language' ? $languageChoices : []);
                        $changed = $value !== $default;
                        $id = 'config-' . preg_replace('/[^a-z0-9_-]/i', '-', $key);
                        $invalid = isset($errors[$key]) ? ' is-invalid' : '';
                        $defaultText = match (true) {
                            $meta['type'] === 'password' => '',
                            $meta['type'] === 'textarea' => $t('config.shipped_text'),
                            default => $short($formatDefault($default)),
                        };
                        ?>
                        <div class="config-field<?= $changed ? ' is-changed' : '' ?>" data-config-field>
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <label class="form-label mb-0" for="<?= $e($id) ?>">
                                    <?= $e($t('config.setting.' . $key . '.label', [], $meta['label'])) ?>
                                    <code class="config-key ms-2"><?= $e($key) ?></code>
                                </label>
                                <?php if ($changed): ?>
                                    <span class="badge text-bg-warning config-changed-badge"><?= $e($t('config.changed_badge')) ?></span>
                                <?php endif; ?>
                            </div>

                            <?php $description = $t('config.setting.' . $key . '.description', [], $meta['description']); ?>
                            <?php if ($description !== ''): ?>
                                <div class="form-text mt-0 mb-2"><?= $e($description) ?></div>
                            <?php endif; ?>

                            <?php if ($meta['type'] === 'onoff'): ?>
                                <input type="hidden" name="config[<?= $e($key) ?>]" value="0">
                                <div class="form-check form-switch">
                                    <input class="form-check-input<?= $invalid ?>" type="checkbox" role="switch" id="<?= $e($id) ?>" name="config[<?= $e($key) ?>]" value="1"<?= $value ? ' checked' : '' ?>>
                                    <label class="form-check-label" for="<?= $e($id) ?>"><?= $e($value ? $t('config.on') : $t('config.off')) ?></label>
                                </div>
                            <?php elseif ($meta['type'] === 'multichoice'): ?>
                                <select class="form-select<?= $invalid ?>" id="<?= $e($id) ?>" name="config[<?= $e($key) ?>]">
                                    <?php foreach ($meta['choices'] as $choice): ?>
                                        <option value="<?= $e($choice['key']) ?>"<?= $value === $choice['value'] ? ' selected' : '' ?>><?= $e($t('config.choice.' . $key . '.' . $choice['key'], [], $choice['label'])) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php elseif ($meta['type'] === 'textarea'): ?>
                                <textarea class="form-control font-monospace<?= $invalid ?>" id="<?= $e($id) ?>" name="config[<?= $e($key) ?>]" rows="<?= $key === 'llm_prompt' ? 8 : 4 ?>"<?= $meta['placeholder'] !== '' ? ' placeholder="' . $e($meta['placeholder']) . '"' : '' ?>><?= $e((string) $value) ?></textarea>
                            <?php elseif ($meta['type'] === 'int'): ?>
                                <input class="form-control<?= $invalid ?>" type="number" step="1" id="<?= $e($id) ?>" name="config[<?= $e($key) ?>]" value="<?= $e((string) $value) ?>"<?= $meta['placeholder'] !== '' ? ' placeholder="' . $e($meta['placeholder']) . '"' : '' ?><?= $meta['min'] !== null ? ' min="' . $meta['min'] . '"' : '' ?><?= $meta['max'] !== null ? ' max="' . $meta['max'] . '"' : '' ?>>
                            <?php elseif ($meta['type'] === 'password'): ?>
                                <input class="form-control font-monospace<?= $invalid ?>" type="password" autocomplete="new-password" id="<?= $e($id) ?>" name="config[<?= $e($key) ?>]" value="" placeholder="<?= $e($value === '' ? $t('config.no_value') : $t('config.value_stored')) ?>">
                                <input type="hidden" name="config[<?= $e($key) ?>__clear]" value="0">
                                <?php if ($value !== ''): ?>
                                    <div class="form-check mt-2">
                                        <input class="form-check-input" type="checkbox" id="<?= $e($id) ?>-clear" name="config[<?= $e($key) ?>__clear]" value="1">
                                        <label class="form-check-label" for="<?= $e($id) ?>-clear"><?= $e($t('config.remove_stored')) ?></label>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php if ($meta['nullable']): ?>
                                    <input type="hidden" name="config[<?= $e($key) ?>__null]" value="0">
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="<?= $e($id) ?>-automatic" name="config[<?= $e($key) ?>__null]" value="1" data-config-null<?= $value === null ? ' checked' : '' ?>>
                                        <label class="form-check-label" for="<?= $e($id) ?>-automatic"><?= $e($t('config.automatic')) ?></label>
                                    </div>
                                <?php endif; ?>
                                <input class="form-control<?= $invalid ?>" type="text" id="<?= $e($id) ?>" name="config[<?= $e($key) ?>]" value="<?= $e($value === null ? '' : (string) $value) ?>"<?= $meta['placeholder'] !== '' ? ' placeholder="' . $e($meta['placeholder']) . '"' : '' ?><?= $meta['nullable'] ? ' data-config-text' . ($value === null ? ' disabled' : '') : '' ?>>
                            <?php endif; ?>

                            <?php if (isset($errors[$key])): ?>
                                <div class="invalid-feedback d-block"><?= $e($errors[$key]) ?></div>
                            <?php endif; ?>
                            <?php if ($changed && $defaultText !== ''): ?>
                                <div class="form-text config-default"><?= $e($t('config.default')) ?> <code><?= $e($defaultText) ?></code></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
        </fieldset>

        <div class="config-savebar">
            <div class="container">
                <div class="admin-form d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span class="text-body-secondary small">
                        <?= $e($changedCount === 0 ? $t('config.everything_default') : $t($changedCount === 1 ? 'config.summary.one' : 'config.summary.many', ['count' => $changedCount])) ?>
                    </span>
                    <div class="d-flex gap-2">
                        <a class="btn btn-link text-body-secondary" href="<?= $e($url('/admin')) ?>"><?= $e($t('common.cancel')) ?></a>
                        <?php if ($canEdit): ?>
                            <button class="btn btn-primary" type="submit"><i class="bi bi-check-lg"></i> <?= $e($t('config.save')) ?></button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </form>
    </div>
</main>
