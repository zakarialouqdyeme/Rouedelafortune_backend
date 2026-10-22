<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

header('Content-Type: text/html; charset=utf-8');
?><!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Roue de la Fortune</title><meta name="robots" content="noindex"></head><body><main style="font-family:system-ui;max-width:680px;margin:15vh auto;padding:24px;text-align:center"><h1>Roue de la Fortune</h1><p>Le service est opérationnel.</p><a href="<?= e(url('/admin')) ?>">Accéder à l’administration</a></main></body></html>
