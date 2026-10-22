# Roue de la Fortune — backend et administration

Production-oriented PHP 8 / MariaDB application for a promotional prize wheel. It includes the Android REST API and a responsive French browser administration dashboard.

## Requirements

- PHP 8.0+ with PDO MySQL, Fileinfo, JSON, and session support
- MariaDB 10.4+ or MySQL 8+
- Apache with `mod_rewrite`; HTTPS in production
- A writable `storage/logs` and `public/uploads/gifts` directory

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

- API: `/api/wheel`, `/api/locations`, `/api/locations/resolve?site=…`, `/api/check-phone`, `/api/spin`
- Admin: `/admin`, `/admin/locations`, `/admin/gifts`, `/admin/stock`, `/admin/participants`, `/admin/winners`, `/admin/spins`, `/admin/devices`, `/admin/statistics`, `/admin/admins`, `/admin/settings`

See [API.md](API.md) for Android integration contracts and error handling.

## Concurrency and business integrity

`participations.active_phone` is a stored generated column that is populated only for `reserved` and `completed` records. Its unique index makes simultaneous equivalent-phone reservations mutually exclusive while allowing a cancelled historical record to remain after an explicit admin reset.

The spin runs as one InnoDB transaction. Eligible daily stock rows are locked with `FOR UPDATE`, weighted selection uses `random_int()`, stock decrement has a positive-stock guard, and spin/winner/completion changes commit together. Any error rolls the whole transaction back.

Cancelling a winner does not return inventory automatically, because the physical prize’s custody may be ambiguous. Adjust stock explicitly on the daily stock page if business staff confirms the item was returned.

## Mise à niveau d’une production existante (Hostinger)

1. Sauvegardez les fichiers et exportez la base depuis hPanel/phpMyAdmin. Activez une courte fenêtre de maintenance pour éviter un spin pendant la migration.
2. Téléversez le code en conservant `config/config.php`, `public/uploads/` et `storage/`.
3. Exécutez une seule fois `database/migrations/2026_10_21_multi_location_prizes.sql`, puis `database/migrations/2026_10_22_configurable_gift_probabilities.sql` dans phpMyAdmin. Ces scripts sont additifs : ils ne suppriment aucune donnée historique. Le second migre les sélections de l’ancienne configuration et fige les lots déjà créés.
4. Ouvrez **Configuration des gains**. Choisissez exactement un cadeau par défaut, puis activez autant de cadeaux spéciaux que nécessaire avec leurs fractions « X gagnants sur Y participations ». Chaque participation attribue un seul cadeau; un cadeau spécial remplace le cadeau par défaut. Vérifiez le total et la taille du lot exact avant d’enregistrer.
5. Dans **Paramètres**, choisissez le mode global. Une configuration dont le PPCM dépasse la limite reste utilisable en mode aléatoire mais ne peut pas activer la répartition garantie.
6. Ouvrez **Stock journalier** et renseignez chaque cadeau actif séparément pour chaque point de vente et chaque date. L’ancien stock global n’est jamais copié silencieusement vers les magasins.
7. Vérifiez les dix liens dans **Points de vente**, testez `/api/locations`, la résolution d’un lien, puis effectuez un spin de staging. Réactivez ensuite la campagne.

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
```

For final staging acceptance, follow `tests/ACCEPTANCE.md`, including two concurrent `/api/spin` requests against a real InnoDB database.
