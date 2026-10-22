<?php
$exportFilters = $_GET;
unset($exportFilters['page']);
$exportUrl = url('/admin/winners/export') . ($exportFilters ? '?' . http_build_query($exportFilters) : '');
$pageAction = '<a class="btn btn-primary" href="' . e($exportUrl) . '"><i class="bi bi-download me-1"></i>Exporter CSV</a>';
?>
<form class="card filter-card" method="get">
  <div class="row g-2">
    <div class="col-lg-3"><input class="form-control" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Référence, nom, téléphone, cadeau"></div>
    <div class="col-lg-3"><select class="form-select" name="location_id"><option value="">Tous points de vente</option><?php foreach($locations as$location):?><option value="<?=$location['id']?>" <?=($_GET['location_id']??'')==$location['id']?'selected':''?>><?=e($location['name'])?></option><?php endforeach;?></select></div>
    <div class="col-sm-6 col-lg-2"><input class="form-control" type="date" name="date_from" value="<?= e($_GET['date_from'] ?? $_GET['date'] ?? '') ?>" aria-label="Date de début"></div>
    <div class="col-sm-6 col-lg-2"><input class="form-control" type="date" name="date_to" value="<?= e($_GET['date_to'] ?? $_GET['date'] ?? '') ?>" aria-label="Date de fin"></div>
    <div class="col-sm-6 col-lg-2"><select class="form-select" name="gift_id"><option value="">Tous cadeaux</option><?php foreach ($gifts as $gift): ?><option value="<?= $gift['id'] ?>" <?= (string) ($_GET['gift_id'] ?? $_GET['gift'] ?? '') === (string) $gift['id'] ? 'selected' : '' ?>><?= e($gift['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-sm-6 col-lg-2"><select class="form-select" name="status"><option value="">Tous statuts</option><?php foreach (['won'=>'Gagné','confirmed'=>'Confirmé','collected'=>'Récupéré','cancelled'=>'Annulé'] as $value => $label): ?><option value="<?= $value ?>" <?= ($_GET['status'] ?? '') === $value ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></div>
    <div class="col-12 text-end"><button class="btn btn-outline-secondary">Filtrer</button></div>
  </div>
</form>

<div class="small text-secondary mb-2"><?= number_format($total, 0, ',', ' ') ?> gagnant<?= $total === 1 ? '' : 's' ?> correspondant aux filtres</div>
<div class="table-responsive"><table class="table"><thead><tr><th>Référence</th><th>Participant</th><th>Point de vente</th><th>Cadeaux</th><th>Ticket de caisse</th><th>Mode</th><th>Gagné le</th><th>Statut</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr><td><code><?= e($row['reference_code']) ?></code></td><td><?= e($row['full_name']) ?><div class="small text-secondary"><?=e($row['phone_normalized'])?></div></td><td><?= e($row['location_name']) ?></td><td><?= e($row['awards']) ?></td><td><?php if($row['receipt_id']):?><button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#winnerReceipt<?=$row['id']?>">Voir le ticket</button><?php else:?><span class="text-secondary">Non disponible</span><?php endif;?></td><td><?=e($row['distribution_mode']?:'legacy_weighted')?></td><td><?= e(date('d/m/Y H:i', strtotime($row['won_at']))) ?></td><td><span class="badge <?= $row['status'] === 'collected' ? 'badge-soft-success' : ($row['status'] === 'cancelled' ? 'badge-soft-danger' : 'badge-soft-warning') ?>"><?= e($row['status']) ?></span></td><td><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('/admin/winner?id=' . $row['id'])) ?>">Voir</a></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="9" class="empty">Aucun gagnant trouvé.</td></tr><?php endif; ?>
</tbody></table></div>
<?php foreach($rows as$row):if($row['receipt_id']):$receiptUrl=url('/admin/receipts/image?id='.$row['receipt_id']);?><div class="modal fade" id="winnerReceipt<?=$row['id']?>" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-centered"><div class="modal-content"><div class="modal-header"><div><h2 class="modal-title fs-5">Ticket de caisse</h2><div class="small text-secondary"><?=e($row['full_name'])?> · <?=e($row['location_name'])?> · <?=e($row['awards'])?></div></div><button class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div><div class="modal-body text-center overflow-auto"><img class="img-fluid" style="max-height:75vh" src="<?=e($receiptUrl)?>" alt="Ticket de caisse de <?=e($row['full_name'])?>"><div class="mt-3"><a class="btn btn-sm btn-outline-secondary" href="<?=e($receiptUrl)?>" target="_blank" rel="noopener">Ouvrir en taille réelle</a></div></div></div></div></div><?php endif;endforeach;?>
<?php require BASE_PATH . '/src/Views/admin/pagination.php'; ?>
