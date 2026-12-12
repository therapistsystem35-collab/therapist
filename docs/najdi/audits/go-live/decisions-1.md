# Decisions 1: what needs your answer (not performance)

Date 2026-11-30, budget figures updated 2026-12-01. Nothing here has been applied. Performance items are in `decisions-2.md`.

| # | Decision | Recommendation |
|---|---|---|
| D1 | The 6 failing architecture guards | Do steps A, B and C now; plan D and E |
| D2 | English left on Arabic pages: new wording | Approve the wording tables, then apply `i18n-patient-auth` with them |
| D3 | Arabic 404 | Keep English for go-live |
| D4 | Queue container | Recreate the queue service at a quiet moment |
| D5 | Redis AOF missing on this branch | Add it before go-live |
| D6 | Other items from `origin/main` | `.gitignore` lines only |
| D7 | Budget limits | Lower the JS entry limit; set CSS limits just above the new sizes |

## D1. Architecture guards (`guard-failures.md`)
- A: reword three comments in `homeClasses.ts`. No risk.
- B: point the Pagination guard map at `FooterPager.tsx` and `NumberedPager.tsx`. This is a test edit, so it needs your OK. It checks more than today.
- C: move four patient class-name files from `pages/` to `components/patient/`. Import paths only.
- D and E: move booking and patient presentational parts into `components/`, then kit controls. Public booking flow, needs a full 0 px proof.

## D2. Arabic wording
- Auth pages: 18 `account.auth_pages.*` strings are English. The patch `i18n-patient-auth.patch` covers only 6, using Arabic that already exists. Applied alone it leaves four screens half Arabic. Proposed wording for the rest: `i18n-patient.md`, P-A1 to P-A23.
- Patient: therapist type, tab title, notification titles and bodies: `i18n-patient.md`, P-H1, P-H2, P-N1.
- Physio: `i18n-physio.md`, P1 to P9.
- Several items are English because the server builds the text (notifications, greeting, validation messages). They need backend work, not only wording.
- Visual-only RTL fixes (a back chevron that does not mirror, two list joins): `i18n-patient.md` X1 to X3, `i18n-physio.md` R1, R2.

## D3. Arabic 404 (`recon-2.5-arabic-404.md`)
Today the standalone 404 is English in both languages, which matches production. The in-app 404 is already Arabic. Following the locale is about half a day and needs about 20 new Arabic strings and two test updates. Recommendation: keep English until after go-live.

## D4. Queue container (`recon-2.6-queue.md`)
`docker-compose.yml` now waits for the worker script before starting. It takes effect only when the container is recreated:
`docker compose -f docker-compose.yml -f docker-compose.local.yml up -d queue`. This restarts the workers. I did not run it.

## D5. Redis AOF (`recon-2.7-branch-sync.md`)
`origin/main` runs Redis with `--appendonly yes`; this branch does not. Delayed auto-close jobs live only in Redis, so a hard stop loses them. One line per compose file. Check the staging and production compose files too. Evidence is from the local `origin/main` (2026-11-16), which may be behind the remote.

## D6. Other main-only items
Optional `.gitignore` lines for `*.sql`, `*.sql.gz`, `*.dump`. Do not merge or cherry-pick `origin/main`. Blog translate and blog image actions: only if admins ask.

## D7. Budget (sizes of the finished tree)

| Line | Size now | Limit today | Proposed limit |
|---|---:|---:|---:|
| `mainEntryJsBytes` | 534,654 B | 860,000 | 560,000 |
| `portalCssBytes`, Physio sheet | 425,314 B | 150,000 | see below |
| Patient sheet | 302,822 B | 150,000 | see below |
| Admin sheet | 295,244 B | 150,000 | see below |
| `viteTotalBytes` | about 7,695,000 B | 6,500,000 | 8,000,000 |
| Site home CSS | 100.1 KB | 98.1 KB | look at the cause first |

- `portalCssBytes` is one number for all sheets. Option 1: 450,000 (covers Physio, loose for the others). Option 2 (recommended): a limit per sheet: Physio 450,000, Patient 320,000, Admin 310,000.
- Gzip today: Physio 61,230, Patient 45,523, Admin 42,970, entry 169,920.
- Raising a limit is your decision. No budget number was changed.
