<?php
$spinTotal = (int) ($totals['spins'] ?? 0);
$winnerTotal = (int) ($totals['winners'] ?? 0);
$winRate = $spinTotal > 0 ? round(($winnerTotal / $spinTotal) * 100, 1) : 0;
$dailyMaximum = max([1, ...array_map(static fn(array $row): int => (int) $row['spins'], $byDay)]);
$cards = [
    ['Total participants', (int) $totals['participants']],
    ['Tours terminés', $spinTotal],
    ['Total gagnants', $winnerTotal],
    ['Résultats sans gain', (int) $totals['no_prize']],
    ['Taux de gain', $winRate . ' %'],
    ['Cadeaux récupérés', (int) $totals['collected']],
    ['Stock restant actuel', (int) $totals['remaining']],
];
?>
<form class="card filter-card" method="get"><div class="row g-2 align-items-end"><div class="col-lg-5"><label class="form-label">Probabilités et résultats par point de vente</label><select class="form-select" name="location_id"><option value="">Vue globale</option><?php foreach($locations as$location):?><option value="<?=$location['id']?>" <?=$statisticsLocationId===(int)$location['id']?'selected':''?>><?=e($location['name'])?></option><?php endforeach;?></select></div><div class="col-auto"><button class="btn btn-outline-secondary">Afficher</button></div></div></form>
<?php if($probabilityStats):?><?php $specialPercent=0.0;$specialQuota=0;foreach($probabilityStats as$probabilityRow)if($probabilityRow['campaign_role']==='bonus'){$specialPercent+=(float)$probabilityRow['configured_percent'];$specialQuota+=(int)$probabilityRow['quota'];}?><div class="small text-secondary mb-2">Mode effectif : <?=e($statisticsMode==='fixed_quota'?'Répartition garantie':'Probabilité aléatoire')?> · Chaque nouveau tour attribue un seul cadeau. Les totaux historiques peuvent inclure d’anciens tours à cadeaux multiples.</div><div class="table-responsive mb-4"><table class="table"><thead><tr><th>Cadeau</th><th>Rôle</th><th>Probabilité</th><th>Pourcentage configuré</th><th>Pourcentage observé</th><th>Attribué</th><th>Stock restant</th><th>Quota du lot</th></tr></thead><tbody><?php foreach($probabilityStats as$row):?><?php $isDefault=$row['campaign_role']==='guaranteed';$configuredPercent=$isDefault?max(0,100-$specialPercent):(float)$row['configured_percent'];$configuredFraction=$isDefault?'Probabilité restante':$row['configured_fraction'];$quota=$isDefault?max(0,(int)$row['quota']-$specialQuota):(int)$row['quota'];?><tr><td><?=e($row['name'])?></td><td><?=e($isDefault?'Cadeau par défaut':'Cadeau spécial')?></td><td><?=e($configuredFraction)?></td><td><?=e(number_format($configuredPercent,4,',',' '))?> %</td><td><?=e(number_format($row['observed_percent'],4,',',' '))?> %</td><td><?=(int)$row['awarded']?></td><td><?=(int)$row['remaining']?></td><td><?=$quota?></td></tr><?php endforeach;?></tbody></table><?php if($fixedProgress):?><div class="p-3 border-top">Lot fixe n°<?=(int)$fixedProgress['batch_number']?> : <?=(int)$fixedProgress['used_positions']?> / <?=(int)$fixedProgress['batch_length']?> positions consommées.</div><?php endif;?></div><?php endif;?>
<div class="row g-3 mb-4">
  <?php foreach ($cards as [$label, $value]): ?>
    <div class="col-6 col-lg-3"><div class="card metric-card h-100"><div class="card-body"><div class="metric-label"><?= e($label) ?></div><div class="metric-value"><?= e($value) ?></div></div></div></div>
  <?php endforeach; ?>
</div>

<div class="card mb-4">
  <div class="card-header bg-white py-3"><strong>Tours par jour</strong></div>
  <div class="card-body pb-5">
    <?php if ($byDay): ?>
      <div class="chart-bars">
        <?php foreach ($byDay as $row): ?>
          <div class="chart-bar" title="<?= (int) $row['spins'] ?> tours" style="height:<?= max(4, round(((int) $row['spins'] / $dailyMaximum) * 100)) ?>%"><span><?= e(date('d/m', strtotime($row['day']))) ?></span></div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="empty">Aucune donnée disponible pour le moment.</div>
    <?php endif; ?>
  </div>
</div>

<div class="row g-4">
  <div class="col-12"><div class="table-responsive"><table class="table"><thead><tr><th>Point de vente</th><th>Tours</th><th>Gagnants</th><th>Stock aujourd’hui</th></tr></thead><tbody><?php foreach($byLocation as$row):?><tr><td><?=e($row['name'])?></td><td><?=(int)$row['spins']?></td><td><?=(int)$row['winners']?></td><td><?=(int)$row['remaining']?></td></tr><?php endforeach;?></tbody></table></div></div>
  <div class="col-xl-6">
    <div class="table-responsive"><table class="table"><thead><tr><th>Jour</th><th>Tours</th><th>Gagnants</th></tr></thead><tbody>
      <?php foreach ($byDay as $row): ?><tr><td><?= e(date('d/m/Y', strtotime($row['day']))) ?></td><td><?= (int) $row['spins'] ?></td><td><?= (int) $row['winners'] ?></td></tr><?php endforeach; ?>
      <?php if (!$byDay): ?><tr><td colspan="3" class="empty">Aucune donnée disponible pour le moment.</td></tr><?php endif; ?>
    </tbody></table></div>
  </div>
  <div class="col-xl-6">
    <div class="table-responsive"><table class="table"><thead><tr><th>Cadeau</th><th>Gagnants</th><th>Récupérés</th></tr></thead><tbody>
      <?php foreach ($byGift as $row): ?><tr><td><?= e($row['name']) ?></td><td><?= (int) $row['won'] ?></td><td><?= (int) $row['collected'] ?></td></tr><?php endforeach; ?>
      <?php if (!$byGift): ?><tr><td colspan="3" class="empty">Aucune donnée disponible pour le moment.</td></tr><?php endif; ?>
    </tbody></table></div>
  </div>
  <div class="col-12">
    <div class="table-responsive"><table class="table"><thead><tr><th>Appareil</th><th>Tours</th><th>Gagnants</th></tr></thead><tbody>
      <?php foreach ($byDevice as $row): ?><tr><td><?= e($row['name']) ?></td><td><?= (int) $row['spins'] ?></td><td><?= (int) $row['winners'] ?></td></tr><?php endforeach; ?>
      <?php if (!$byDevice): ?><tr><td colspan="3" class="empty">Aucune donnée disponible pour le moment.</td></tr><?php endif; ?>
    </tbody></table></div>
  </div>
</div>
