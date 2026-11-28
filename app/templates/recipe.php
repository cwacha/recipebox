<?php
/**
 * @var \Closure $e
 * @var \Closure $url
 * @var \Closure $img
 * @var \Closure $minutes
 * @var \Closure $date
 * @var \Closure $can
 * @var \Closure $t
 * @var int      $servings
 * @var \App\Model\Recipe $recipe
 */
$src = $img($recipe->image);
?>
<div class="view-hero">
    <?php if ($src): ?>
        <img src="<?= $e($src) ?>" alt="<?= $e($recipe->title) ?>" onerror="this.remove()">
    <?php endif; ?>
    <div class="container caption">
        <?php if ($recipe->category !== ''): ?>
            <a class="card-category text-white-50 text-decoration-none" href="<?= $e($url('/?category=' . rawurlencode($recipe->category))) ?>"><?= $e($recipe->category) ?></a>
        <?php endif; ?>
        <h1 class="recipe-title"><?= $e($recipe->title) ?></h1>
    </div>
</div>

<main class="container py-4" id="recipe" data-id="<?= $e($recipe->id) ?>" data-title="<?= $e($recipe->title) ?>">
    <nav aria-label="breadcrumb" class="no-print">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= $e($url('/')) ?>"><?= $e($t('recipe.all_recipes')) ?></a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= $e($recipe->title) ?></li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start mb-3">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="meta-pill"><i class="bi bi-clock"></i> <?= $e($minutes($recipe->cookingTime)) ?></span>
            <span class="meta-pill"><i class="bi bi-people"></i> <?= $e($t('recipe.servings', ['count' => $servings])) ?></span>
            <span class="meta-pill"><i class="bi bi-list-ol"></i> <?= $e($t(count($recipe->steps) === 1 ? 'recipe.steps.one' : 'recipe.steps.many', ['count' => count($recipe->steps)])) ?></span>
        </div>
        <div class="d-flex gap-2 flex-wrap no-print">
            <button type="button" class="btn btn-outline-secondary d-none" id="btnWakeLock" aria-pressed="false" data-keep-on="<?= $e($t('recipe.keep_screen_on')) ?>" data-stays-on="<?= $e($t('recipe.screen_stays_on')) ?>"><i class="bi bi-lightbulb"></i> <?= $e($t('recipe.keep_screen_on')) ?></button>
            <button type="button" class="btn btn-outline-secondary" id="btnPrint"><i class="bi bi-printer"></i> <?= $e($t('recipe.print')) ?></button>
            <?php if ($can('recipe_export')): ?>
                <a class="btn btn-outline-secondary" href="<?= $e($url('/api/recipes/' . $recipe->slug . '/export')) ?>"><i class="bi bi-filetype-json"></i> <?= $e($t('recipe.json')) ?></a>
            <?php endif; ?>
            <?php if ($can('/recipes/edit')): ?>
                <a class="btn btn-primary d-none d-sm-inline-block" href="<?= $e($url('/recipes/' . $recipe->slug . '/edit')) ?>"><i class="bi bi-pencil"></i> <?= $e($t('common.edit')) ?></a>
            <?php endif; ?>
            <?php if ($can('recipe_delete')): ?>
                <button type="button" class="btn btn-outline-danger d-none d-sm-inline-block js-delete-recipe" id="btnDelete"><i class="bi bi-trash3"></i> <?= $e($t('common.delete')) ?></button>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($recipe->description !== ''): ?>
        <p class="lead"><?= $e($recipe->description) ?></p>
    <?php endif; ?>

    <div class="row g-4 mt-1">
        <div class="col-lg-4">
            <section class="ingredients-box">
                <h2 class="section-label h6"><?= $e($t('recipe.ingredients')) ?> <small class="text-body-secondary fw-normal"><?= $e($t('recipe.for_servings', ['count' => $servings])) ?></small></h2>
                <ul class="ingredient-list">
                    <?php foreach ($recipe->ingredients as $ingredient): ?>
                        <li><span class="qty"><?= $e($ingredient->quantity) ?></span><span><?= $e($ingredient->name) ?></span></li>
                    <?php endforeach; ?>
                </ul>
                <div class="small text-body-secondary mt-2 no-print"><?= $e($t('recipe.tap_to_tick')) ?></div>
            </section>
        </div>
        <div class="col-lg-8">
            <section>
                <h2 class="section-label h6"><?= $e($t('recipe.preparation')) ?></h2>
                <ol class="step-list">
                    <?php foreach ($recipe->steps as $step): ?>
                        <li><span class="step-text"><?= $e($step) ?></span></li>
                    <?php endforeach; ?>
                </ol>
            </section>
        </div>
    </div>

    <?php if ($recipe->tags !== []): ?>
        <div class="mt-3">
            <?php foreach ($recipe->tags as $tag): ?>
                <a class="tag text-decoration-none" href="<?= $e($url('/?q=' . rawurlencode($tag))) ?>">#<?= $e($tag) ?></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="small text-body-secondary mt-4">
        <?php if ($recipe->createdBy !== ''): ?>
            <div><?= $e($t('recipe.created_by', ['name' => $recipe->createdBy, 'date' => $date($recipe->createdAt)])) ?></div>
        <?php endif; ?>
        <?php if ($recipe->updatedBy !== ''): ?>
            <div><?= $e($t('recipe.updated_by', ['name' => $recipe->updatedBy, 'date' => $date($recipe->updatedAt)])) ?></div>
        <?php endif; ?>
        <?php if ($recipe->originUrl !== ''): ?>
            <div class="text-break">
                <?= $e($t('recipe.origin_url')) ?>:
                <a href="<?= $e($recipe->originUrl) ?>" target="_blank" rel="noopener noreferrer"><?= $e($recipe->originUrl) ?></a>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($can('/recipes/edit') || $can('recipe_delete')): ?>
        <div class="d-flex d-sm-none justify-content-end gap-2 mt-4 pt-3 border-top no-print">
            <?php if ($can('/recipes/edit')): ?>
                <a class="btn btn-primary" href="<?= $e($url('/recipes/' . $recipe->slug . '/edit')) ?>"><i class="bi bi-pencil"></i> <?= $e($t('common.edit')) ?></a>
            <?php endif; ?>
            <?php if ($can('recipe_delete')): ?>
                <button type="button" class="btn btn-outline-danger js-delete-recipe"><i class="bi bi-trash3"></i> <?= $e($t('common.delete')) ?></button>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</main>

<?php if ($can('recipe_delete')): ?>
<div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body text-center p-4">
                <div class="display-4 text-danger"><i class="bi bi-trash3"></i></div>
                <h2 class="h5 mt-2"><?= $e($t('recipe.delete.title')) ?></h2>
                <p class="text-body-secondary mb-4"><?= $e($t('recipe.delete.body', ['title' => $recipe->title])) ?></p>
                <button type="button" class="btn btn-outline-secondary me-2" data-bs-dismiss="modal"><?= $e($t('common.cancel')) ?></button>
                <button type="button" class="btn btn-danger" id="btnConfirmDelete"><?= $e($t('common.delete')) ?></button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
