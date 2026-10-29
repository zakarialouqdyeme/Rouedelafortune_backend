# API Roue de la Fortune

Base URL de production : `https://zackmesh.com/rouedelafortune/public/api`

Toutes les réponses utilisent l’enveloppe JSON `{"success":true,"data":{}}` ou `{"success":false,"error":{"code":"CODE","message":"…"}}`. Les requêtes JSON exigent `Content-Type: application/json`; seul l’envoi du ticket utilise `multipart/form-data`. Le serveur décide du point de vente, de l’éligibilité, du mode, des cadeaux et du stock.

## `GET /api/wheel`

Retourne le nom de campagne et les segments actifs. Les probabilités et stocks ne sont jamais exposés.

## `GET /api/locations`

Liste dynamique pour le sélecteur Android :

```json
{"success":true,"data":{"locations":[{"id":5,"name":"Marjane Fès Saïss","slug":"marjane-fes-saiss"}]}}
```

## `GET /api/locations/resolve?site=CODE`

Résout le code public d’un lien Web actif. La réponse ne contient aucun stock, réglage privé ou état futur d’un lot.

```json
{"success":true,"data":{"location":{"id":5,"name":"Marjane Fès Saïss","slug":"marjane-fes-saiss"}}}
```

Erreurs : `INVALID_LOCATION_LINK` (422), `LOCATION_NOT_FOUND` (404), `LOCATION_INACTIVE` (403). Un point de vente archivé n’est jamais listé et son code historique répond `LOCATION_NOT_FOUND`; le code reste réservé dans la base et n’est pas réattribué.

## `POST /api/check-phone`

Contrôle UX non définitif. Exemple : `{"phone":"06 12 34 56 78"}`. Réponse `eligible: false` avec `reason: PHONE_ALREADY_PLAYED` si une participation réservée ou terminée existe.

## `POST /api/receipts`

Téléverse le ticket avant le tour. Le corps `multipart/form-data` contient obligatoirement `receipt` (JPEG, PNG ou WebP réel, maximum 8 MiB), `phone`, et soit `site`, soit `location_id`. `device_uuid` est facultatif, mais doit être identique lors du tour s’il est fourni ici.

Web :

```bash
curl --request POST 'https://zackmesh.com/rouedelafortune/public/api/receipts' \
  --form 'phone=0612345678' \
  --form 'site=fs8Kd92mQ-example' \
  --form 'device_uuid=WEB-INSTALLATION-UUID' \
  --form 'receipt=@/chemin/vers/ticket.jpg;type=image/jpeg'
```

Android :

```bash
curl --request POST 'https://zackmesh.com/rouedelafortune/public/api/receipts' \
  --form 'phone=+212612345678' \
  --form 'location_id=5' \
  --form 'device_uuid=android-installation-uuid' \
  --form 'receipt=@/chemin/vers/ticket.webp;type=image/webp'
```

Réponse HTTP 201 :

```json
{
  "success": true,
  "data": {
    "receipt_id": "9a4b40d183abf4bea51c70e10f2ba112",
    "receipt_token": "S25tvOuq_KEnoJVNWA8aNrQDIqTdsDyxoLS2OX71b3A",
    "expires_at": "2026-10-22T15:30:00+01:00",
    "location_id": 5
  }
}
```

Le jeton expire 15 minutes après l’envoi par défaut. Il n’est utilisable qu’une fois et uniquement avec le même téléphone normalisé, le même point de vente et, lorsqu’il a été fourni, le même `device_uuid`. `receipt_id` sert d’identifiant opaque; ce n’est pas une URL d’image. Un échec transactionnel du tour laisse le jeton en attente et permet une nouvelle tentative tant qu’il n’a pas expiré. Les fichiers expirés sont supprimés lors des envois suivants, tandis que leurs métadonnées servent encore au contrôle de débit jusqu’à la réinitialisation.

## `POST /api/spin`

Web (le serveur dérive le point de vente du code) :

```json
{"full_name":"Ahmed Benali","phone":"0612345678","device_uuid":"WEB-INSTALLATION-UUID","site":"fs8Kd92mQ-example","receipt_token":"S25tvOuq_KEnoJVNWA8aNrQDIqTdsDyxoLS2OX71b3A"}
```

Android (UUID stable et identifiant issu de `/locations`) :

```json
{"full_name":"Ahmed Benali","phone":"+212612345678","device_uuid":"android-installation-uuid","location_id":5,"receipt_token":"S25tvOuq_KEnoJVNWA8aNrQDIqTdsDyxoLS2OX71b3A"}
```

Exemple cURL du tour :

```bash
curl --request POST 'https://zackmesh.com/rouedelafortune/public/api/spin' \
  --header 'Content-Type: application/json' \
  --data '{"full_name":"Ahmed Benali","phone":"0612345678","device_uuid":"WEB-INSTALLATION-UUID","site":"fs8Kd92mQ-example","receipt_token":"S25tvOuq_KEnoJVNWA8aNrQDIqTdsDyxoLS2OX71b3A"}'
```

Si `site` et `location_id` sont tous deux fournis, ils doivent désigner le même point de vente. `site` reste la source d’autorité.

Réponse gagnante :

```json
{
  "success": true,
  "data": {
    "spin_id": 125,
    "location_id": 5,
    "result": "winner",
    "distribution_mode": "fixed_quota",
    "gift": {"id": 8, "gift_id": 8, "name": "Tablier", "image_url": null},
    "awards": [
      {"gift_id": 8, "id": 8, "name": "Tablier", "image_url": null, "quantity": 1}
    ],
    "winner": {"reference_code": "WIN-20261021-ABC123"}
  }
}
```

`gift` est le segment à animer et correspond toujours à l’unique élément de `awards` pour un nouveau gain configuré. Le rôle interne `guaranteed` désigne le cadeau par défaut et le rôle `bonus` un cadeau spécial qui le remplace lorsqu’il est sélectionné. Chaque nouveau gain contient exactement une ligne `spin_awards` de quantité 1. Les noms, identifiants et fractions ne sont jamais codés en dur. Les anciens enregistrements à plusieurs cadeaux restent lisibles sans être modifiés.

## Modes

- `random_probability` : les fractions `X/Y` actives sont réduites, converties en plages entières disjointes sur leur PPCM, puis un unique `random_int(1, PPCM)` choisit un cadeau spécial ou le cadeau par défaut. Un cadeau spécial épuisé devient le cadeau par défaut sans modifier les autres plages.
- `fixed_quota` : le PPCM des dénominateurs simplifiés définit la longueur exacte du lot. Chaque position contient un seul résultat. Le quota de chaque cadeau spécial est `numérateur × longueur / dénominateur`, et le reliquat contient le cadeau par défaut. La permutation et chaque position sont persistées par point de vente. Un cadeau spécial requis mais épuisé renvoie `INVENTORY_UNAVAILABLE` sans consommer la position ni le téléphone. Un lot commencé conserve son instantané après toute modification de configuration.
- `legacy_weighted` : uniquement pour compatibilité tant que la nouvelle configuration n’est pas activée et pour l’historique.

`GET /api/wheel` accepte facultativement `site=CODE` ou `location_id=ID` afin de représenter les résultats actifs de la configuration effective du point de vente. Les fractions, stocks et positions futures ne sont pas exposés.

## Principales erreurs

| HTTP | Code | Signification |
|---:|---|---|
| 400 | `INVALID_JSON` | JSON invalide |
| 403 | `CAMPAIGN_INACTIVE` | Campagne inactive |
| 403 | `INVALID_DEVICE` | Appareil refusé |
| 403 | `LOCATION_INACTIVE` | Point de vente désactivé |
| 404 | `LOCATION_NOT_FOUND` | Code/identifiant inconnu |
| 409 | `PHONE_ALREADY_PLAYED` | Téléphone déjà utilisé globalement |
| 409 | `LOCATION_MISMATCH` | Code et identifiant incompatibles |
| 409 | `INVENTORY_UNAVAILABLE` | Stock requis indisponible |
| 410 | `RECEIPT_EXPIRED` | Jeton de ticket expiré; le fichier doit être renvoyé |
| 413 | `RECEIPT_TOO_LARGE` | Image supérieure à la limite de 8 MiB |
| 429 | `RECEIPT_RATE_LIMITED` | Trop d’envois pour le téléphone ou l’adresse réseau |
| 422 | `FIXED_BATCH_TOO_LARGE` | PPCM supérieur à la limite configurée |
| 415 | `UNSUPPORTED_MEDIA_TYPE` | JSON Content-Type absent |
| 422 | `VALIDATION_ERROR` | Nom ou téléphone invalide |
| 422 | `RECEIPT_REQUIRED` | `receipt_token` absent du tour |
| 422 | `RECEIPT_INVALID` | Jeton inconnu ou de format invalide |
| 422 | `RECEIPT_INVALID_IMAGE` | Envoi absent, corrompu ou autre qu’un JPEG/PNG/WebP réel |
| 403 | `RECEIPT_OWNER_MISMATCH` | Ticket lié à un autre téléphone |
| 409 | `RECEIPT_LOCATION_MISMATCH` | Ticket lié à un autre point de vente |
| 409 | `RECEIPT_DEVICE_MISMATCH` | Ticket lié à un autre appareil |
| 409 | `RECEIPT_ALREADY_USED` | Ticket déjà réclamé |
| 422 | `INVALID_LOCATION_LINK` | Format de code invalide |
| 422 | `LOCATION_REQUIRED` | Point de vente requis |
| 503 | `PRIZE_CONFIGURATION_INCOMPLETE` | Références cadeaux invalides |
| 503 | `CAMPAIGN_MAINTENANCE` | Réinitialisation/maintenance transactionnelle en cours |
| 503 | `FIXED_BATCH_STATE_CONFLICT` | État de lot actif ambigu ou incohérent; aucun cadeau n'est attribué avant vérification |
| 409 | `FIXED_BATCH_RESET_REQUIRED` | La configuration effective a changé; le lot du point de vente doit être réinitialisé manuellement |

Les formats `0612345678`, `+212612345678`, `00212612345678` et `212612345678` représentent la même identité. Ne relancez pas automatiquement un spin après une réponse réseau ambiguë : contrôlez le téléphone et faites vérifier le résultat par l’opérateur.

Les cadeaux archivés sont exclus de `/api/wheel` et ne peuvent plus être attribués. Une réinitialisation complète supprime l’historique d’éligibilité et les tickets, fichiers privés inclus : un téléphone utilisé avant cette action redevient éligible, mais un nouveau tour reste impossible tant que les stocks journaliers n’ont pas été reconfigurés.
