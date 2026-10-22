# Staging acceptance checklist

Use a disposable staging database. Keep production mode enabled when checking error disclosure.

1. Import schema/seed, create an admin, log in, reject a wrong password, and verify unauthenticated `/admin` redirects to login.
2. Confirm all state-changing admin forms reject a missing/changed `_csrf` value with HTTP 419.
3. Create/edit/deactivate a gift. Confirm the form exposes only name, description, image, display order and active status; legacy `probability_weight`/`is_no_prize` values must remain unchanged after edits. Upload JPEG/PNG/WebP and reject a renamed PHP/text file.
4. Set today’s stock to 30, simulate/distribute 10, then change initial to 40: remaining must become 30. Reducing below 10 must fail.
5. Verify the phone formats documented in `API.md` normalize to one identity; invalid 05/08/short/long numbers return 422.
6. Spin once and confirm participant, completed participation, spin, stock decrement, and winner (if physical) agree. A second equivalent phone returns 409.
7. Send two concurrent spin requests for one new phone (for example with two background `curl` processes). Exactly one must return 201 and one 409.
8. Give a physical gift stock 1 and make it the only positive-weight eligible outcome in an isolated test campaign. Send two different phones concurrently. At most one winner receives it and remaining stock stays 0.
9. Make the no-prize segment the only eligible segment and verify no winner row and no stock decrement.
10. Reset a participation: the old participation becomes `cancelled`, its spin remains, and a new spin for the phone is accepted.
11. Confirm and collect a winner; `collected_at` is set. A second collect action must not change it.
12. Enable device validation. Unknown and disabled UUIDs must return `INVALID_DEVICE`; an active registered device succeeds.
13. Disable campaign and verify `CAMPAIGN_INACTIVE`.
14. Exercise search, filters, and pagination on participants, winners, and spins; reconcile dashboard/statistics totals with SQL counts.
15. Trigger a staging exception and verify the API returns `SERVER_ERROR` without stack/file/credential details while `storage/logs` receives diagnostics.
16. Confirm the ten seeded locations, add one, rename it without changing its link code, then regenerate the link and verify the old code returns `LOCATION_NOT_FOUND`.
17. Change the Web base URL and confirm all displayed/exported links update without changing their codes. Reject credentials, queries, fragments, non-HTTP schemes, and HTTP in production.
18. Disable a location and confirm link resolution and spins reject it while historical rows remain visible.
19. Submit a mismatched `site` and `location_id`; expect `LOCATION_MISMATCH`. Verify Android `location_id` and stable device UUID still work.
20. Configure one default gift and several arbitrary special gifts independently for two stores. A spin must only decrement the selected gift at the selected store.
21. In random mode, verify exact disjoint boundaries for 1/20, 1/30, 2/50 and 1/500; an unavailable selected special gift becomes the default gift without changing other ranges.
22. In fixed mode, verify 1/20 + 1/30 creates 60 single-gift positions (3, 2 and 55 default), while 1/10 + 1/20 creates 20 positions (2, 1 and 17 default). Switch away mid-batch and back; progress must resume.
23. Exhaust a fixed-mode required special gift. Verify `INVENTORY_UNAVAILABLE`, no batch-position consumption and no phone reservation; replenish and retry.
24. Verify every successful configured spin has exactly one quantity-one `spin_awards` row matching `spins.gift_id`; historical multiple-award spins remain unchanged.
25. Verify participants, winners, spins, statistics and CSV by location; inspect CSV cells beginning with `=`, `+`, `-` or `@` for apostrophe protection.
26. Reject an active bonus total above 100%; accept a total of exactly 100% and a zero numerator.
27. Reject fixed activation when the simplified-denominator PPCM exceeds the configured maximum, while keeping random mode available.
28. Change a ratio while a fixed batch is incomplete. Confirm its stored version/snapshot and remaining positions are unchanged; the next batch must use the new version.
29. As admin/staff, confirm the campaign danger zone is hidden and direct `POST /admin/settings/reset` is rejected. Confirm `GET` returns 405 and missing/invalid CSRF returns 419.
30. As super admin, open the reset modal and reconcile its real counts. Reject a wrong password and any phrase other than exact `EFFACER TOUT`.
31. On a disposable database, reset the campaign. Confirm participants, participations, spins, winners, awards, fixed batches/positions and daily stock are empty while admins, devices, gifts/images, locations/codes, settings, probabilities and audit logs remain.
32. Confirm an old phone is eligible after reset, winners CSV contains its header only, empty pages/statistics render, and new spins fail safely until stock is configured.
33. Hold a spin transaction open while submitting reset, then reverse the order. Confirm the shared reset lock serializes both operations and never leaves partial rows or negative stock. Inject a reset failure and verify every deletion rolls back.
34. For gifts, reject active deletion; permanently delete an inactive dependency-free gift; archive an inactive historical gift; and block a gift referenced by an unfinished active fixed batch. Confirm archived names/images remain in historical reports/CSV but disappear from wheel, probabilities and stock selectors.
35. For locations, reject active deletion; permanently delete an inactive dependency-free location; archive an inactive historical location. Confirm its old code no longer lists/resolves/spins, remains non-reusable, and its name remains in historical reports/CSV.
