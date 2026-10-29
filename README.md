# Roue de la Fortune — backend et administration

Production-oriented PHP 8 / MariaDB application for a promotional prize wheel. It includes the Android REST API and a responsive French browser administration dashboard.

## Requirements

- PHP 8.0+ with PDO MySQL, Fileinfo, JSON, and session support
- MariaDB 10.4+ or MySQL 8+
- Apache with `mod_rewrite`; HTTPS in production
- Writable `storage/logs`, `storage/private/receipts`, and `public/uploads/gifts` directories

No Composer, Node.js, worker, Redis, or daemon is required.

## Installation

1. Create an empty MySQL/MariaDB database and user in Hostinger hPanel.
2. Import `database/schema.sql`, then `database/seed.sql` through phpMyAdmin.
3. Copy `config/config.php.example` to `config/config.php` and enter the production DB values, HTTPS `app.url`, timezone, and `app.env = production`.
4. Point the domain/subdomain document root to the `public/` directory. On Hostinger, a clean option is to upload the project outside `public_html`, then set the subdomain document root to `<project>/public`. If document-root selection is unavailable, put the contents of `public/` in `public_html` and keep `src`, `config`, `storage`, and `database` one level above it; update the three `require .../src/bootstrap.php` paths if that layout differs.
5. Ensure Apache honors `.htaccess`. Set directory permissions to `755` and writable data directories to `775` (use the least permissive values supported by the account).

   On macOS XAMPP, Apache normally runs as `daemon:daemon`. If uploads or application logging report `Permission denied`, run these commands from the project root:

   ```bash
   sudo chgrp -R daemon public/uploads storage
   sudo chmod -R 775 public/uploads storage
   ```

   Do not use `777`; the web-server group only needs write access to these two data directories.
6. Create the first administrator through SSH, so no default password or public installer exists:

   ```bash
   php scripts/create-admin.php "zakariae" admin@gmail.com "3858148Zakarie%" super_admin

   /Applications/XAMPP/xamppfiles/bin/php scripts/create-admin.php \
"zakariae" \
"admin@gmail.com" \
"3858148zakariaezakariae" \
"super_admin"
   ```

7. Open `/admin/login`, sign in, configure gifts and today’s stock, and verify `/api/wheel`.

Do not place `config/config.php` in source control. Delete or deny web access to `scripts/`, `database/`, and `storage/` if they must live below a public directory.

## URL map

- API: `/api/wheel`, `/api/locations`, `/api/locations/resolve?site=…`, `/api/check-phone`, `/api/receipts`, `/api/spin`
- Admin: `/admin`, `/admin/locations`, `/admin/gifts`, `/admin/stock`, `/admin/participants`, `/admin/winners`, `/admin/spins`, `/admin/devices`, `/admin/statistics`, `/admin/admins`, `/admin/settings`

See [API.md](API.md) for Android integration contracts and error handling.

## Exports globaux et stock global

La page **Participants** propose un export global protégé par session et CSRF. Le CSV UTF-8 contient une ligne par participation réelle, ordonnée par point de vente et date. Le format **Excel XML multi-feuilles** (`.xml`, et non `.xlsx`) est un classeur XML Spreadsheet 2003 sans dépendance externe : récapitulatif, toutes les participations, puis une feuille par point de vente. Les points de vente inactifs ou archivés restent inclus dans l’historique. Aucun chemin, jeton ou URL de ticket de caisse n’est exporté.

La page **Stock journalier** contient aussi **Stock global journalier**. L’aperçu obligatoire montre chaque allocation avant confirmation. **Définir** conserve les quantités déjà distribuées (`nouveau restant = nouvel initial − distribué`) et **Ajouter** augmente l’initial et le restant du même montant. Le mode prudent ne touche pas les lignes existantes; leur remplacement doit être choisi explicitement. Seuls les cadeaux et points de vente actifs sont ciblés, les jours passés sont bloqués dans l’outil global, et chaque point de vente garde sa propre ligne de stock.

En mode **Répartition exacte par lot**, une modification effective des probabilités, de l’activation d’un cadeau ou du stock du jour clôt automatiquement le lot actif des seuls points de vente concernés. Les positions consommées, gagnants et déductions de stock restent inchangés; le prochain tour crée le nouveau lot à zéro. Une sauvegarde identique ou une modification de stock future conserve le lot courant. La réinitialisation manuelle réservée au super-administrateur reste disponible dans **Configuration des gains**.

Dans un lot déjà actif, une position dont le cadeau est épuisé reste en attente : le moteur peut consommer la prochaine position figée encore disponible, sans modifier les cadeaux ni les quotas du lot. Si aucune position du lot courant n’est réalisable mais que d’autres cadeaux configurés ont du stock, l’ancien lot est vérifié, clôturé et audité avant la création d’un **lot de stock réduit**. Ce lot temporaire exclut les cadeaux épuisés, conserve les poids relatifs des quotas disponibles, limite ses positions au stock physique et enregistre sa répartition effective dans son instantané. Il ne modifie jamais les probabilités enregistrées. Quand aucun cadeau configuré n’a de stock, le tour est refusé sans consommer le ticket ni l’éligibilité du téléphone.

La page **Configuration des gains** distingue la **Répartition normale** de la **Répartition temporaire** et affiche l’avertissement **Mode stock réduit**. Une modification effective du stock du jour continue de clôturer automatiquement le lot temporaire; le prochain tour revient à la répartition normale dès que tous ses quotas sont de nouveau réalisables.

Un ancien lot dont les quotas persistés sont incohérents peut être clôturé manuellement si toutes les positions et leurs relations avec les tours, cadeaux, gagnants et points de vente sont vérifiables. Le super-administrateur doit saisir `CLOTURER LE LOT INCOHERENT`; le lot est marqué `cancelled` sans réécrire ses positions ni ses résultats. Les lots incomplets, les relations historiques ambiguës et les situations avec plusieurs lots actifs restent bloqués pour réparation contrôlée.

Lorsqu’une modification effective est enregistrée dans **Configuration des gains**, ces mêmes lots anciens récupérables peuvent être clôturés dans la transaction de sauvegarde après confirmation dans la fenêtre **Lot incohérent détecté**. Une sauvegarde identique ne les clôture pas. Pour une configuration globale, tous les points de vente héritiers concernés sont revalidés et traités atomiquement; la moindre ambiguïté annule toute la sauvegarde.

## Concurrency and business integrity

`participations.active_phone` is a stored generated column that is populated only for `reserved` and `completed` records. Its unique index makes simultaneous equivalent-phone reservations mutually exclusive while allowing a cancelled historical record to remain after an explicit admin reset.

The spin runs as one InnoDB transaction. Eligible daily stock rows are locked with `FOR UPDATE`, weighted selection uses `random_int()`, stock decrement has a positive-stock guard, and spin/winner/completion changes commit together. Any error rolls the whole transaction back. Spins also acquire the transaction-scoped `campaign_reset_lock` settings row. A campaign reset acquires the same row before deleting anything, so it waits for in-flight spins and later spins wait until the reset has committed or rolled back.

Cancelling a winner does not return inventory automatically, because the physical prize’s custody may be ambiguous. Adjust stock explicitly on the daily stock page if business staff confirms the item was returned.

## Mise à niveau d’une production existante (Hostinger)

1. Sauvegardez les fichiers et exportez la base depuis hPanel/phpMyAdmin. Activez une courte fenêtre de maintenance pour éviter un spin pendant la migration.
2. Téléversez le code en conservant `config/config.php`, `public/uploads/` et `storage/`.
3. Exécutez une seule fois, dans l’ordre, `database/migrations/2026_10_21_multi_location_prizes.sql`, `database/migrations/2026_10_22_configurable_gift_probabilities.sql`, `database/migrations/2026_10_22_safe_deletion.sql`, puis `database/migrations/2026_10_22_receipts.sql` dans phpMyAdmin. Ces scripts sont additifs : ils ne suppriment aucune donnée historique. Les deux derniers ajoutent la suppression sûre, le verrou transactionnel et les tickets privés. Ne relancez pas une migration déjà appliquée et n’importez jamais `database/schema.sql` sur une base existante.
4. Ouvrez **Configuration des gains**. Choisissez exactement un cadeau par défaut, puis activez autant de cadeaux spéciaux que nécessaire avec leurs fractions « X gagnants sur Y participations ». Chaque participation attribue un seul cadeau; un cadeau spécial remplace le cadeau par défaut. Vérifiez le total et la taille du lot exact avant d’enregistrer.
5. Dans **Paramètres**, choisissez le mode global. Une configuration dont le PPCM dépasse la limite reste utilisable en mode aléatoire mais ne peut pas activer la répartition garantie.
6. Ouvrez **Stock journalier** et renseignez chaque cadeau actif séparément pour chaque point de vente et chaque date. L’ancien stock global n’est jamais copié silencieusement vers les magasins.
7. Vérifiez les dix liens dans **Points de vente**, testez `/api/locations`, la résolution d’un lien, puis effectuez un spin de staging. Réactivez ensuite la campagne.

### Tickets de caisse sur Hostinger

Créez `storage/private/receipts` hors du document root lorsque l’hébergement le permet. Le répertoire doit être accessible en écriture par PHP (`770` ou `775` selon le groupe du compte) et les fichiers sont créés en `660`. Si le projet entier se trouve sous `public_html`, conservez le `.htaccess` fourni dans `storage/private` et vérifiez qu’une requête HTTP directe vers ce répertoire renvoie 403/404.

Dans la configuration PHP Hostinger, fixez `upload_max_filesize` à au moins `8M` et `post_max_size` à une valeur supérieure, par exemple `10M`. La limite applicative reste `app.receipt_upload_max_bytes = 8388608`; le jeton dure 900 secondes par défaut. Les tickets expirés en attente sont nettoyés progressivement lors des nouveaux envois et tous les tickets sont supprimés lors de la réinitialisation complète. Planifiez en plus une durée de conservation conforme aux obligations du client et effectuez toute purge hors campagne avec sauvegarde préalable de la base et des fichiers.

### Réinitialisation et suppression sûre

Dans **Paramètres → Zone dangereuse**, seul un `super_admin` peut effacer les données opérationnelles. L’action exige son mot de passe actuel, le texte exact `EFFACER TOUT`, un jeton CSRF et une requête POST. Elle supprime transactionnellement `receipts`, `spin_awards`, `fixed_batch_positions`, `fixed_batches`, `winners`, `spins`, `participations`, `participants` et `gift_daily_stock`; les fichiers des tickets ne sont retirés qu’après le commit. Elle conserve les administrateurs, journaux d’audit, appareils, cadeaux et images, points de vente et codes, règles de probabilité et paramètres globaux. Après l’opération, configurez de nouveau le stock de chaque cadeau pour chaque point de vente avant d’accepter de nouveaux tours; aucun stock physique n’est recréé automatiquement.

Un cadeau ou point de vente doit d’abord être désactivé. Sans dépendance historique il est supprimé définitivement (ainsi que sa configuration devenue orpheline). Avec un historique il reçoit `deleted_at` et disparaît des sélecteurs et API futurs, tandis que son nom et son image/code restent disponibles aux jointures des rapports et CSV historiques. Un cadeau encore requis par une position non consommée d’un lot actif ne peut pas être supprimé. Une image de cadeau gérée par l’application n’est retirée du disque qu’après validation de la transaction et uniquement si aucun autre cadeau ne la référence.

Avant tout déploiement Hostinger et avant toute réinitialisation réelle, exportez une sauvegarde complète dans hPanel/phpMyAdmin. Le déploiement et les migrations ne déclenchent jamais automatiquement la réinitialisation.

Les liens ont toujours la forme `web_frontend_base_url + ?site= + rawurlencode(web_link_code)`, par exemple `https://zackmesh.com/rouedelafortune_app_web/?site=CODE`. Modifier l’URL de base ne modifie ni le magasin ni son code.

## Security notes

- Passwords use `password_hash()` / `password_verify()`.
- Browser mutations require CSRF tokens; login regenerates the session ID; sessions have HttpOnly/SameSite cookies and inactivity expiry.
- PDO native prepared statements are used throughout.
- Uploaded files are MIME-inspected, image-decoded, randomly named, size-limited, and stored below an execution-denied `.htaccess`.
- Production hides stack traces; technical errors go to `storage/logs` without passwords or raw session IDs.
- Keep HTTPS forced at the Hostinger/domain level and enable regular database backups.

## Verification

Run syntax and unit smoke checks locally:

```bash
find src public scripts tests -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/run.php
php tests/campaign-maintenance-integration.php
php tests/single-gift-integration.php
php tests/fixed-quota-integrity-integration.php
php tests/manual-fixed-batch-reset-integration.php
php tests/receipt-integration.php
php tests/global-admin-integration.php
```

Les tests d’intégration créent puis suppriment des bases jetables préfixées `rafiaa_codex_`; ils nécessitent que MariaDB soit démarré et que l’utilisateur configuré dispose de `CREATE DATABASE`. Ils ne ciblent jamais automatiquement la base de campagne configurée. For final staging acceptance, follow `tests/ACCEPTANCE.md`, including two concurrent `/api/spin` requests against a real InnoDB database.
