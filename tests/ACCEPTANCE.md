# Staging acceptance checklist

Use a disposable staging database. Keep production mode enabled when checking error disclosure.

1. Import schema/seed, create an admin, log in, reject a wrong password, and verify unauthenticated `/admin` redirects to login.
2. Confirm all state-changing admin forms reject a missing/changed `_csrf` value with HTTP 419.
3. Create/edit/deactivate a gift. Upload JPEG/PNG/WebP and reject a renamed PHP/text file.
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
20. Configure base/apron/trivet stock independently for two stores. A spin must only decrement the selected store.
21. In random mode, verify deterministic boundary unit tests (1–5 apron, 6–15 trivet, 16–100 base); an unavailable bonus becomes base-only.
22. In fixed mode, inspect a disposable batch after 20 successful spins: exactly 17 base-only, 1 apron and 2 trivet. Switch away mid-batch and back; progress must resume.
23. Exhaust a fixed-mode required bonus. Verify `INVENTORY_UNAVAILABLE`, no batch-position consumption and no phone reservation; replenish and retry.
24. Verify every successful configured spin has a base `spin_awards` row and bonus spins have two rows. Collecting a winner marks all awards collected.
25. Verify participants, winners, spins, statistics and CSV by location; inspect CSV cells beginning with `=`, `+`, `-` or `@` for apostrophe protection.
