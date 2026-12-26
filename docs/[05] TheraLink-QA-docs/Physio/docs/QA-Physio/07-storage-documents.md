# Physio Panel — Page 7: Storage & Documents

Per-therapist R2 quota, document upload/download for patients (`patient_document`) and cases (`injury_documents`), SHA-256 dedup, 20MB limit, signed 5-minute download URLs.

## 🔒 Security

- Signed download URL expiry — confirm a generated link genuinely stops working after 5 minutes, not just visually disabled client-side; test by holding a URL past expiry and re-requesting it directly.
- Confirm a therapist cannot access another therapist's document by guessing/editing a document ID or R2 path segment (`patients/{therapistId}/{patientId}/{uuid}.ext`) even if the UUID portion is correctly unguessable — the therapistId/patientId segments themselves must still be ownership-checked server-side, not trusted from the URL.
- Upload rate limiting (20/min per therapist) — confirm this actually throttles a scripted rapid-upload attempt rather than only being a documented intention with no enforcement.
- Confirm uploaded document filenames are sanitized before use in any path construction — a filename containing `../` or null bytes shouldn't be able to influence the R2 path beyond the intended UUID-based naming.
- SHA-256 dedup — confirm this doesn't create a security issue where one therapist's upload of a common file (e.g. a standard consent form) could somehow be linked/exposed to a different therapist's record via a shared hash — confirm dedup storage, if it exists, is still access-controlled per record, not per raw file content.

## 🎨 UI

- Upload boundary at exactly 20MB — confirm the exact-limit file succeeds and a 1-byte-over file fails with a clear message consistent across the upload control, PHP ini, and validator layers (documented as already consistent — regression-check, don't assume forever).
- Disallowed file type — confirm a clear, specific error ("File type not allowed — accepted types: ...") rather than a generic upload failure.
- Storage widget on Settings — confirm the visual warning/full badges (80/95/100%) update promptly after an upload/delete and match the actual computed usage, not a stale cached percentage.
- Document list per patient/case — confirm file size is shown in human-readable form (`formatted_file_size`) consistently, and file type icons are correct (PDF vs image vs other).
- Upload progress indicator — confirm a large file (near the 20MB boundary) shows some progress feedback rather than the UI appearing frozen during upload.

## ⚡ Performance

- Two uploads pushing past quota simultaneously (TOCTOU) — as a therapist near their storage limit, trigger two uploads at nearly the same instant, each individually under the limit but combined over it; this is the open `UploadGuard` TOCTOU backlog item (Task 29) — confirm and document actual current behavior, don't assume it's safe.
- SHA-256 hashing cost on large files — confirm hashing a near-20MB file doesn't introduce a noticeable delay that makes the upload feel stuck, especially on a slower connection (relevant for Lebanese ISP conditions).
- Storage widget's `therapist:{id}:storage_used_bytes` (60s TTL) — confirm this doesn't require a full re-scan of every document on every cache miss; should be an incrementally-maintained running total, not a full recount from scratch each time.
- `ReconcileStorageUsage` — confirm this scheduled command's per-therapist cost scales reasonably as document counts grow, and doesn't risk running long enough to overlap with the next scheduled invocation.

## 🔀 Logic Flow

- Upload the exact same file twice (SHA-256 dedup) — confirm and document the intended behavior: shared storage object with two DB references, or a duplicate row referencing the same hash; whichever it is, verify no double storage cost and no broken second reference if the first is later deleted.
- Delete a document that's the *only* remaining reference to a deduplicated R2 object — confirm the underlying R2 object is only actually removed when the last referencing row is deleted, not on the first delete of a shared-hash file (which would break any other record still referencing that same content).
- Threshold notifications (80/95/100%) — confirm a therapist crossing 80%, dropping back below via deletions, then crossing 80% again gets a fresh notification each time, not a permanently-suppressed one-time alert.
- Confirm `UploadGuard`'s quota check happens *before* the file is actually streamed to R2, not after — an upload that's rejected for exceeding quota shouldn't still consume R2 storage/bandwidth for a file that gets discarded.
- Storage limit lowered by Admin (from the Admin Storage page) below a therapist's current actual usage — confirm this therapist can no longer upload *new* documents but retains full access to already-stored ones (view/download unaffected).
