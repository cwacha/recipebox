<?php
/**
 * @var \Closure $e
 * @var \Closure $url
 * @var \Closure $can
 * @var \Closure $t
 * @var string   $section overview|accounts|roles|config|translator
 */
$tabs = [
    'overview' => ['/admin', '/admin', 'admin.overview', 'bi-speedometer2'],
    'accounts' => ['/admin/accounts', '/admin/accounts', 'accounts.title', 'bi-people'],
    'roles' => ['/admin/roles', '/admin/roles', 'roles.title', 'bi-diagram-3'],
    'config' => ['/admin/config', '/admin/config', 'config.title', 'bi-sliders'],
    'translator' => ['/admin/translator', '/admin/translator', 'translator.title', 'bi-translate'],
];
?>
<ul class="nav nav-tabs admin-tabs mb-4 no-print">
    <?php foreach ($tabs as $key => [$permission, $path, $labelKey, $icon]): ?>
        <?php if ($can($permission)): ?>
            <li class="nav-item">
                <a class="nav-link<?= $section === $key ? ' active' : '' ?>" href="<?= $e($url($path)) ?>"><i class="bi <?= $icon ?>"></i> <?= $e($t($labelKey)) ?></a>
            </li>
        <?php endif; ?>
    <?php endforeach; ?>
</ul>
