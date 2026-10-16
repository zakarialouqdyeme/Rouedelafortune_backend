# API Roue de la Fortune

Base URL: `https://votre-domaine.example/api`

All responses are UTF-8 JSON. Requests with a body must send `Content-Type: application/json`. The server is authoritative for eligibility, prize selection, stock, and winner creation.

## Response envelope

Success:

```json
{"success": true, "data": {}}
```

Error:

```json
{"success": false, "error": {"code": "ERROR_CODE", "message": "Message lisible"}}
```

## `GET /api/wheel`

Returns visible, active wheel segments. Probability and stock are never exposed.

```json
{
  "success": true,
  "data": {
    "campaign_name": "Roue de la Fortune",
    "gifts": [
      {"id": 1, "name": "T-Shirt", "image_url": "https://example.com/uploads/gifts/a1.webp", "display_order": 1}
    ]
  }
}
```

## `POST /api/check-phone`

This endpoint improves UX only. Always treat `/spin` as the final eligibility decision.

Request:

```json
{"phone": "06 12 34 56 78"}
```

Eligible (`200`):

```json
{"success": true, "data": {"eligible": true}}
```

Already used (`200`):

```json
{"success": true, "data": {"eligible": false, "reason": "PHONE_ALREADY_PLAYED"}}
```

Invalid phone (`422`):

```json
{"success": false, "error": {"code": "VALIDATION_ERROR", "message": "Numéro de téléphone marocain invalide.", "details": {"phone": "Numéro de téléphone marocain invalide."}}}
```

## `POST /api/spin`

Request:

```json
{
  "full_name": "Ahmed Benali",
  "phone": "+212612345678",
  "device_uuid": "android-installation-uuid"
}
```

Winner (`201`):

```json
{
  "success": true,
  "data": {
    "spin_id": 125,
    "result": "winner",
    "gift": {"id": 2, "name": "Mug", "image_url": null},
    "winner": {"reference_code": "WIN-20261015-A8F42C"}
  }
}
```

No prize (`201`):

```json
{
  "success": true,
  "data": {
    "spin_id": 126,
    "result": "no_prize",
    "gift": {"id": 4, "name": "Merci pour votre participation", "image_url": null},
    "winner": null
  }
}
```

The returned `gift.id` identifies the wheel segment the Android client should animate to. The client must not choose or submit a prize.

## Error codes

| HTTP | Code | Meaning |
|---:|---|---|
| 400 | `INVALID_JSON` | Malformed JSON or non-object body |
| 404 | `NOT_FOUND` | Unknown endpoint |
| 409 | `PHONE_ALREADY_PLAYED` | Active/reserved/completed participation exists |
| 403 | `CAMPAIGN_INACTIVE` | Campaign disabled by an admin |
| 409 | `NO_AVAILABLE_GIFTS` | No positive-weight eligible segment exists |
| 403 | `INVALID_DEVICE` | Device required, unknown, or disabled |
| 415 | `UNSUPPORTED_MEDIA_TYPE` | JSON content type missing |
| 422 | `VALIDATION_ERROR` | Invalid name or Moroccan mobile number |
| 500 | `SERVER_ERROR` | Safe generic internal error |

Phone inputs `0612345678`, `+212612345678`, `00212612345678`, and `212612345678` normalize to the same value and therefore share one participation allowance.

## Integration notes

- Use a stable installation UUID for `device_uuid`; do not use an advertising identifier.
- Disable the spin button after submission, but still handle `409 PHONE_ALREADY_PLAYED` because duplicate protection is server-side.
- Apply sensible connect/read timeouts. Do not automatically retry a spin after an ambiguous network failure; call `check-phone` and ask the operator/user to verify the outcome.
- Serve the API only over HTTPS in production.
