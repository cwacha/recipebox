<?php

/**
 * @var \Closure $e
 * @var \Closure $url
 * @var \Closure $img
 * @var \Closure $t
 * @var int      $servings
 * @var \App\Model\Recipe|null $recipe
 * @var list<string> $categories
 */
$ingredients = $recipe && $recipe->ingredients !== [] ? $recipe->ingredients : [null, null, null];
$steps = $recipe && $recipe->steps !== [] ? $recipe->steps : ['', ''];
$preview = $img($recipe?->image);
$cancel = $recipe ? $url('/recipes/' . $recipe->slug) : $url('/');
?>
<main class="container py-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= $e($url('/')) ?>"><?= $e($t('recipe.all_recipes')) ?></a></li>
            <?php if ($recipe): ?>
                <li class="breadcrumb-item"><a href="<?= $e($url('/recipes/' . $recipe->slug)) ?>"><?= $e($recipe->title) ?></a></li>
            <?php endif; ?>
            <li class="breadcrumb-item active" aria-current="page"><?= $e($recipe ? $t('common.edit') : $t('recipe.new_recipe')) ?></li>
        </ol>
    </nav>

    <h1 class="h2 recipe-title mb-4"><?= $e($recipe ? $t('recipe.title_edit') : $t('recipe.new_recipe')) ?></h1>

    <form id="editForm" novalidate data-id="<?= $e($recipe?->id) ?>" data-cancel="<?= $e($cancel) ?>">
        <div class="alert alert-danger d-none" id="editError"></div>
        <div class="row g-3">
            <div class="col-lg-8">
                <label class="form-label" for="f-title"><?= $e($t('recipe.title')) ?></label>
                <input class="form-control" id="f-title" name="title" maxlength="150" required value="<?= $e($recipe?->title) ?>" autofocus>
                <div class="invalid-feedback"></div>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label" for="f-time"><?= $e($t('recipe.minutes')) ?></label>
                <input class="form-control" type="number" min="1" max="10080" id="f-time" name="cooking_time" required value="<?= $e($recipe ? (string) $recipe->cookingTime : '') ?>">
                <div class="invalid-feedback"></div>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label" for="f-category"><?= $e($t('recipe.category')) ?></label>
                <input class="form-control" id="f-category" name="category" list="categoryList" maxlength="50" value="<?= $e($recipe?->category) ?>">
                <div class="invalid-feedback"></div>
                <datalist id="categoryList">
                    <?php foreach ($categories as $c): ?><option value="<?= $e($c) ?>"><?php endforeach; ?>
                </datalist>
            </div>
            <div class="col-12">
                <label class="form-label" for="f-description"><?= $e($t('recipe.description')) ?></label>
                <textarea class="form-control" id="f-description" name="description" rows="5" maxlength="5000"><?= $e($recipe?->description) ?></textarea>
                <div class="invalid-feedback"></div>
            </div>
            <div class="col-12">
                <label class="form-label" for="f-origin"><?= $e($t('recipe.origin_url')) ?></label>
                <input class="form-control" type="url" id="f-origin" name="origin_url" maxlength="2000" placeholder="<?= $e($t('recipe.origin_url_placeholder')) ?>" value="<?= $e($recipe?->originUrl) ?>">
                <div class="invalid-feedback"></div>
                <div class="form-text"><?= $e($t('recipe.origin_url_hint')) ?></div>
            </div>
            <div class="col-lg-8">
                <label class="form-label" for="f-image"><?= $e($t('recipe.picture')) ?></label>
                <div class="input-group">
                    <input class="form-control" id="f-image" name="image" maxlength="2048" placeholder="<?= $e($t('recipe.picture_placeholder')) ?>" value="<?= $e($recipe?->image) ?>">
                    <label class="btn btn-outline-secondary mb-0" for="f-file"><i class="bi bi-image"></i> <?= $e($t('recipe.upload')) ?></label>
                    <input type="file" id="f-file" accept="image/jpeg,image/png,image/webp,image/gif" hidden>
                </div>
                <div class="invalid-feedback d-block" id="f-image-error"></div>
                <div class="form-text"><?= $e($t('recipe.picture_hint')) ?></div>
            </div>
            <div class="col-lg-4">
                <label class="form-label" for="f-tags"><?= $e($t('recipe.tags')) ?></label>
                <input class="form-control" id="f-tags" name="tags" maxlength="2000" placeholder="<?= $e($t('recipe.tags_placeholder')) ?>" value="<?= $e($recipe ? implode(', ', $recipe->tags) : '') ?>">
                <div class="invalid-feedback"></div>
            </div>
            <div class="col-12" id="imagePreviewWrap" <?= $preview ? '' : ' hidden' ?>>
                <img id="imagePreview" class="img-preview" alt="<?= $e($t('recipe.preview')) ?>" src="<?= $e($preview) ?>">
            </div>

            <div class="col-lg-5">
                <h2 class="h6 section-label"><?= $e($t('recipe.ingredients_for_people', ['count' => $servings])) ?></h2>
                <div id="ingredientRows" class="vstack gap-2">
                    <?php foreach ($ingredients as $ingredient): ?>
                        <div class="row-item">
                            <input class="form-control qty-input ing-qty" placeholder="<?= $e($t('recipe.amount')) ?>" maxlength="40" value="<?= $e($ingredient?->quantity) ?>">
                            <input class="form-control ing-name" placeholder="<?= $e($t('recipe.ingredient')) ?>" maxlength="150" value="<?= $e($ingredient?->name) ?>">
                            <button type="button" class="btn btn-outline-secondary btn-sm row-drag" title="<?= $e($t('recipe.drag_to_reorder')) ?>" aria-label="<?= $e($t('recipe.drag_to_reorder')) ?>"><i class="bi bi-list"></i></button>
                            <button type="button" class="btn btn-outline-secondary btn-sm btn-remove" title="<?= $e($t('recipe.remove')) ?>" aria-label="<?= $e($t('recipe.remove')) ?>"><i class="bi bi-x-lg"></i></button>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="invalid-feedback d-block" id="f-ingredients-error"></div>
                <button type="button" class="btn btn-sm btn-outline-primary mt-2" id="addIngredient"><i class="bi bi-plus"></i> <?= $e($t('recipe.add_ingredient')) ?></button>
            </div>
            <div class="col-lg-7">
                <h2 class="h6 section-label"><?= $e($t('recipe.steps')) ?></h2>
                <div id="stepRows" class="vstack gap-2">
                    <?php foreach ($steps as $step): ?>
                        <div class="row-item">
                            <span class="num"></span>
                            <textarea class="form-control step-text-input" rows="5" maxlength="2000" placeholder="<?= $e($t('recipe.step_placeholder')) ?>"><?= $e($step) ?></textarea>
                            <button type="button" class="btn btn-outline-secondary btn-sm row-drag" title="<?= $e($t('recipe.drag_to_reorder')) ?>" aria-label="<?= $e($t('recipe.drag_to_reorder')) ?>"><i class="bi bi-list"></i></button>
                            <button type="button" class="btn btn-outline-secondary btn-sm btn-remove" title="<?= $e($t('recipe.remove')) ?>" aria-label="<?= $e($t('recipe.remove')) ?>"><i class="bi bi-x-lg"></i></button>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="invalid-feedback d-block" id="f-steps-error"></div>
                <button type="button" class="btn btn-sm btn-outline-primary mt-2 step-add" id="addStep"><i class="bi bi-plus"></i> <?= $e($t('recipe.add_step')) ?></button>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                <a class="btn btn-link text-body-secondary" href="<?= $e($cancel) ?>"><?= $e($t('common.cancel')) ?></a>
                <button type="submit" class="btn btn-primary" id="btnSave"><i class="bi bi-check-lg"></i> <?= $e($t('recipe.save')) ?></button>
            </div>
    </form>
</main>