<?php
use App\Auth\Csrf;
use App\Auth\Session;
$user = Session::user();
$pageTitle = $title ?? 'Administration';
$current = trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
$items = [
    'admin' => ['Tableau de bord', 'bi-grid'],
    'admin/participants' => ['Participants', 'bi-people'],
    'admin/winners' => ['Gagnants', 'bi-trophy'],
    'admin/spins' => ['Historique des tours', 'bi-clock-history'],
    'admin/statistics' => ['Statistiques', 'bi-bar-chart'],
];
if (Session::hasRole(['super_admin', 'admin'])) {
    $items = array_merge(
        array_slice($items, 0, 1, true),
        ['admin/locations' => ['Points de vente', 'bi-geo-alt'], 'admin/gifts' => ['Cadeaux', 'bi-gift'], 'admin/probabilities' => ['Configuration des gains', 'bi-percent'], 'admin/stock' => ['Stock journalier', 'bi-box-seam']],
        array_slice($items, 1, null, true),
        ['admin/devices' => ['Appareils', 'bi-tablet'], 'admin/settings' => ['Paramètres', 'bi-gear']]
    );
}
if (Session::isSuperAdmin()) $items['admin/admins'] = ['Administrateurs', 'bi-shield-lock'];
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title><?= e($pageTitle) ?> · Roue Admin</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= e(url('/assets/css/admin.css')) ?>" rel="stylesheet">
</head>
<body>
<div class="app-shell">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="<?= e(url('/admin')) ?>"><span class="brand-mark">R</span><span>Roue Admin</span></a>
    <nav class="nav flex-column">
      <?php foreach ($items as $path => [$label, $icon]): ?>
        <?php $active = $current === $path || ($path !== 'admin' && str_starts_with($current, $path)); ?>
        <a class="nav-link <?= $active ? 'active' : '' ?>" href="<?= e(url('/' . $path)) ?>"><i class="bi <?= e($icon) ?>"></i><span><?= e($label) ?></span></a>
      <?php endforeach; ?>
      <form action="<?= e(url('/admin/logout')) ?>" method="post" class="mt-auto">
        <?= Csrf::field() ?>
        <button class="nav-link border-0 bg-transparent w-100 text-start" type="submit"><i class="bi bi-box-arrow-left"></i><span>Déconnexion</span></button>
      </form>
    </nav>
  </aside>
  <main class="main-content">
    <header class="topbar">
      <button class="btn menu-button" id="menuButton" aria-label="Menu"><i class="bi bi-list"></i></button>
      <div><div class="small text-secondary">Connecté en tant que</div><strong><?= e($user['name'] ?? '') ?></strong></div>
    </header>
    <div class="page-container">
      <div class="d-flex align-items-center justify-content-between gap-3 mb-4"><div><h1><?= e($pageTitle) ?></h1><?php if (!empty($subtitle)): ?><p class="text-secondary mb-0"><?= e($subtitle) ?></p><?php endif; ?></div><?= $pageAction ?? '' ?></div>
      <?php if ($message = flash('success')): ?><div class="alert alert-success alert-dismissible fade show"><?= e($message) ?><button class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
      <?php if ($message = flash('error')): ?><div class="alert alert-danger alert-dismissible fade show"><?= e($message) ?><button class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
      <?= $content ?>
    </div>
  </main>
</div>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('/assets/js/admin.js')) ?>"></script>
</body>
</html>
