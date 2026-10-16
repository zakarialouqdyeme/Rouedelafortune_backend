<?php
use App\Auth\Csrf;
$existingImageUrl = public_asset_url($gift['image_path'] ?? null);
?>
<?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endforeach; ?>
<form method="post" enctype="multipart/form-data" class="card">
  <div class="card-body p-4">
    <?= Csrf::field() ?>
    <?php if (!empty($gift['id'])): ?><input type="hidden" name="id" value="<?= (int) $gift['id'] ?>"><?php endif; ?>
    <div class="row g-4">
      <div class="col-lg-8">
        <div class="mb-3"><label class="form-label">Nom</label><input class="form-control" name="name" maxlength="160" required value="<?= e($gift['name'] ?? '') ?>"></div>
        <div class="mb-3"><label class="form-label">Description</label><textarea class="form-control" rows="4" name="description"><?= e($gift['description'] ?? '') ?></textarea></div>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label">Poids / probabilité relative</label><input class="form-control" type="number" min="1" name="probability_weight" required value="<?= e($gift['probability_weight'] ?? 1) ?>"></div>
          <div class="col-md-6"><label class="form-label">Ordre d’affichage</label><input class="form-control" type="number" name="display_order" value="<?= e($gift['display_order'] ?? 0) ?>"></div>
        </div>
        <div class="form-check mt-4"><input class="form-check-input" type="checkbox" name="is_no_prize" id="is_no_prize" <?= !empty($gift['is_no_prize']) ? 'checked' : '' ?>><label class="form-check-label" for="is_no_prize">Résultat sans gain (aucun stock requis)</label></div>
        <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="active" id="active" <?= !isset($gift['active']) || !empty($gift['active']) ? 'checked' : '' ?>><label class="form-check-label" for="active">Actif</label></div>
      </div>
      <div class="col-lg-4">
        <label class="form-label">Image</label>
        <div data-image-empty class="empty border rounded mb-3 <?= $existingImageUrl ? 'd-none' : '' ?>" style="aspect-ratio:1;display:grid;place-items:center">Aucune image</div>
        <img data-image-preview class="w-100 rounded border mb-3 <?= $existingImageUrl ? '' : 'd-none' ?>" style="aspect-ratio:1;object-fit:cover;background:#f3f4f6" src="<?= e($existingImageUrl ?? '') ?>" alt="Aperçu du cadeau" onerror="this.classList.add('d-none');document.querySelector('[data-image-empty]')?.classList.remove('d-none')">
        <input data-image-input class="form-control" type="file" name="image" accept="image/jpeg,image/png,image/webp">
        <div class="form-text">JPEG, PNG ou WebP · 5 Mo maximum. L’image actuelle est conservée si aucun fichier n’est choisi.</div>
      </div>
    </div>
  </div>
  <div class="card-footer bg-white p-4 d-flex justify-content-end gap-2"><a class="btn btn-outline-secondary" href="<?= e(url('/admin/gifts')) ?>">Annuler</a><button class="btn btn-primary">Enregistrer</button></div>
</form>
