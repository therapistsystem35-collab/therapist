# E2E conventions

Apply these on every phase so later groups do not fight earlier ones.

## What E2E is for

User-visible journeys in a real browser:

- Login → correct panel
- Click through lists, modals, tabs, Alpine state
- Badges, empty states, disabled actions, toast copy
- Cross-page state (create in physio, see in patient/admin)

## What E2E is not for

Leave these in Pest Feature / Unit (already large and green enough to regress):

- Repository queries, DTO validation, Actions, Policies
- Encrypted IDs, Turnstile token verification internals
- Queue jobs, mail fakes, log payload shape
- N+1 counts, cache keys

If a bug is “wrong SQL / wrong policy”, write a Feature test. If it is “badge never shows / modal never opens”, write E2E.

## Tooling

| Layer | Tool | Why |
|-------|------|-----|
| Browser | **Pest 4 Browser** (`pestphp/pest-plugin-browser`) | Same runner/factories as today; Playwright under the hood |
| Optional later | Raw Playwright Node | Only if FullCalendar flake cannot be tamed in Pest Browser |

Do **not** add Laravel Dusk. Do **not** put Cypress next to Pest unless Pest Browser is proven insufficient.

## Suite isolation (mandatory)

| Suite | Path | Default `pest` / CI `tests.yml` |
|-------|------|----------------------------------|
| Unit | `tests/Unit` | Yes (unchanged) |
| Feature | `tests/Feature` | Yes (unchanged) |
| Browser | `tests/Browser` | **No** until a dedicated `test:e2e` / CI job exists |

`phpunit.xml` must **add** a `Browser` testsuite. Do not move or rename Unit/Feature directories.

`tests/Pest.php` must **not** change `SESSION_DRIVER=array` for Feature tests. Browser tests set cookie-capable session themselves (file/cookie) in their own `pest()->extend(...)->in('Browser')` block.

## Data

Prefer **factories inside the test** (same as Feature), not a shared dirty demo DB.

Reuse known demo identities only as constants, matching seeders:

- Admin: `admin@example.com` / `password` → `/admin-dashboard`
- Physio: `physio@example.com` / `password` → `/physio-dashboard`
- Patient: `patient1@example.com` / `password` → `/patient-dashboard`

Turnstile: keep testing keys already forced in `tests/Pest.php` (`1x00000000000000000000AA`).

Whish / retired observability / real R2 / real WhatsApp: stay disabled or faked. E2E must not hit paid APIs.

## Selectors

Priority:

1. Accessible name / role (`getByRole('button', { name: 'Save' })`)
2. Visible text the product already owns (`Paid`, `Not paid`)
3. Stable `data-testid` **only** when 1–2 are brittle (FullCalendar, icon-only buttons, live tables)

`data-testid` rules:

- Prefix: `tl-` (`tl-session-payment-badge`, `tl-login-submit`)
- Add in Blade, never in domain PHP
- Do not restyle components to make tests easier
- Do not use Filament internal class hashes (`.fi-ta-row` is OK as a last resort; generated IDs are not)

## Page objects

One helper class per area under `tests/Browser/Support/`:

- `AuthBrowser.php` — session auth (`openAs`) or UI login (`loginToDashboard`)
- `PatientCaseDetailBrowser.php` — therapists → cases → session table
- `PhysioPatientsBrowser.php`

Helpers click and assert. They must not call domain Actions.

## Auth setup

- Prefer `AuthBrowser::openAs` / `openDashboard` (in-process `actingAs`) for journey setup.
- Keep `AuthBrowser::loginToDashboard` (real `/login` UI) only for auth-routing coverage.
- Factory data in the test; do not create patients/cases through the UI unless that UI is the behavior under test.

## Waiting

Filament/Livewire: wait for network idle **and** a known heading/badge, not `sleep()`.

Alpine modals: assert `x-show` content visible, then interact.

FullCalendar: wait for `.fc-event` or empty-state copy after `wire` refresh; `waitForEvent('networkidle')` after calendar navigation is OK.

## Flake policy

A new phase must not merge if:

- Feature suite regresses
- Any previous Browser group is newly red
- A test needs `waitForTimeout` > 2s as the only sync mechanism

## UI changes while adding E2E

Allowed: `data-testid`, `aria-label` on icon buttons that already have `title`.

Not allowed in an E2E PR: redesign, copy changes, new features, “while we’re here” refactors.

If a selector cannot be added without a product change, stop and use text/role instead.
