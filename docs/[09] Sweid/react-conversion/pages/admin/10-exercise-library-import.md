# A10 — Exercise library import

Page at `/admin-dashboard/exercise-library-import`. While `REACT_PREVIEW` is on, that URL redirects to `/next/admin-dashboard/exercise-library-import`.

- `GET /api/admin/exercise-library-import` — queue progress, wipe choices, and the delete-by-name list. The client polls while a batch is active.
- `POST /api/admin/exercise-library-import` — import all, or a source-id range. A backwards range is rejected.
- `POST /api/admin/exercise-library-import/backfill` — attach missing covers.
- `GET /api/admin/exercise-library-import/wipe-preview` and `POST .../wipe` — count, then queue a wipe. Session-linked rows stay.
- `DELETE /api/admin/exercise-library-import/exercises` — delete one exercise by its `EncryptedId`.
