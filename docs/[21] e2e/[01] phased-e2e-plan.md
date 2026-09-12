# Phased E2E integration plan

**Goal:** add real-browser coverage for TheraLink’s current UI, **group by group**, without regressing Pest Feature/Unit or changing product behavior.

**Constraint:** Laravel 12, PHP 8.2+, Pest 4, Filament v4, Livewire 3, custom Blade (patient/physio/admin). Feature tests already hit Livewire HTTP; E2E is for Alpine + CSS + click-paths those tests never see.

**Out of scope for this plan:** rewriting Feature tests, introducing Dusk/Cypress, testing LogBull/Whish live, asserting PDF binary layout.

---

## 0. Why a separate suite

Today:

- `./vendor/bin/pest` → Unit + Feature only (`phpunit.xml`)
- CI `.github/workflows/tests.yml` runs that command after `npm run build`
- `tests/Pest.php` forces `SESSION_DRIVER=array` (correct for HTTP tests, **wrong** for a browser cookie session)
- `pestphp/pest-plugin-browser` is already pulled transitively via Pest 4; it is **not** a direct `require-dev` and there is **no** `tests/Browser`

If we dump browser tests into `tests/Feature`, CI will need Chromium on every PR, Feature will get slower/flakier, and session config will collide. Isolation is the whole point of phasing.

---

## 1. Safety rules (every phase)

1. **Feature/Unit stay the merge gate.** After every E2E phase: `./vendor/bin/pest` (no Browser) must stay green.
2. **Previous Browser groups stay green.** Phase N includes `--group=e2e-phase-0,...,e2e-phase-(N-1)`.
3. **No product features in E2E PRs.** Only `data-testid` / `aria-label` when selectors are otherwise impossible.
4. **No global Pest env change** that Feature depends on (`SESSION_DRIVER`, Turnstile keys, `WHISH_ENABLED`).
5. **RefreshDatabase** for Browser tests, same DB as Feature (`therapist_testing` locally, `theralink_test` on CI). Do not point E2E at the demo Docker DB (`therapist`) — that would destroy local data and hide factory bugs.
6. **Do not run Browser inside the existing `Run Tests` CI step** until Phase 10. Until then: local `composer test:e2e` and an optional `workflow_dispatch` job.

If a phase needs a Filament/Livewire behavior change to “make the test pass”, that is a product bug — fix with a Feature test first, then assert in the browser.

---

## 2. Target architecture (Phase 0 delivers this)

```
tests/Browser/
  PestBrowserTestCase.php          # optional; or pest()->extend in Pest.php scoped to Browser
  Auth/
    LoginRedirectsTest.php
  Public/
    HomeAndContactTest.php
  Patient/
    CaseSessionPaymentBadgeTest.php
  Physio/
    ...
  Admin/
    ...
  Support/
    AuthBrowser.php
    ...

composer.json
  test        → existing artisan test (Unit+Feature only)
  test:e2e    → pest --testsuite=Browser

phpunit.xml
  + <testsuite name="Browser"><directory>tests/Browser</directory></testsuite>

.gitHub/workflows/e2e.yml          # Phase 0: manual; Phase 10: on PR after Feature job
```

**Install (Phase 0 only):**

```bash
composer require pestphp/pest-plugin-browser --dev
php artisan pest:install-browser   # or vendor binary equivalent for Pest 4
npx playwright install chromium    # CI: use official browser cache action
```

Pest Browser uses Playwright. Node is already in CI (`node-version: 22`). PHP job must install Chromium **in the e2e workflow only**.

---

## 3. Phase catalog

Implement **one phase per PR** (or stacked PRs). Each phase lists: files to add, journeys, exit criteria, regression command.

### Phase 0 — Scaffold (no product risk) ✅

**Deliver**

- Direct `pest-plugin-browser` dependency
- `tests/Browser` + `phpunit.xml` Browser suite
- `pest()->extend(...)->in('Browser')` **without** changing Feature extend
- Browser session: `SESSION_DRIVER=cookie` or `file` **only in that extend callback / TestCase**
- `tests/Browser/Support/AuthBrowser.php` (login via `/login` UI)
- `composer test:e2e`
- One smoke: visit `/login`, see email/password fields
- Pest groups: `e2e`, `e2e-phase-0`
- `.github/workflows/e2e.yml` with `workflow_dispatch` (not on every PR yet)
- Docs: mark Phase 0 done in this folder’s README status line

**Do not**

- Touch Filament pages
- Change `tests.yml` Feature job
- Seed full demo in CI

**Exit**

- `./vendor/bin/pest` green (same as before)
- `composer test:e2e` green locally
- Login smoke ~< 30s

---

### Phase 1 — Auth and panel routing ✅

**Journeys**

- Admin / physio / patient login → dashboard shell (sidebar or page header unique to that panel)
- Cross-panel URL as the wrong role → bounce to login or own panel (assert URL + heading, not JSON)
- Invalid credentials → login card error (copy already used in Feature)
- Optional: forgot-password page renders

**Factories:** `User` + role enum + therapist profile / patient row as Feature helpers already do. Reuse `tests/Unit/Domains/Support/helpers.php` only if they stay HTTP-safe.

**Exit:** groups `e2e-phase-0,e2e-phase-1` + full Feature.

---

### Phase 2 — Public site ✅

**Journeys:** `/home` (or public landing), contact success UI, activation expired page.

**Watch:** Turnstile widget in the real browser. Testing keys in Pest.php must be enough; if the widget blocks, use the official dummy site key already configured — do not disable Turnstile in `AppServiceProvider` for everyone.

**Exit:** Feature Public/Contact/Auth still green.

---

### Phase 3 — Patient portal (includes current case-detail payment UI) ✅

Highest value vs current work: therapists → my cases → case details → session **Paid / Not paid** badges (desktop table + mobile card).

**Setup in test**

1. Patient user owns `Patient` with `reports_access_status = Approved`
2. Injury + workout session on a known date
3. Income `Transaction` in system category `Session Fees` with description `Session fee — {fullName} — {Y-m-d}` (same as `RecordSessionPaymentAction`)
4. Second session date **without** transaction → **Not paid** (red badge)

**Assert**

- Table column `Payment`
- Badge text Paid / Not paid
- Mobile card header badge (viewport 375)

**Do not** assert dollar amounts unless the patient UI shows them (it currently does not).

**Exit:** patient Feature folder green (`tests/Feature/Filament/Patient`).

---

### Phase 4 — Physio clinical core ✅

**Journeys (smoke, not every field):**

- Patients list: search updates results
- Open patient → cases → case → session panel
- Record session payment UI → badge Paid (physio `psd-payment-badge`)
- Closed case: write controls absent

**Flake watch:** Pattern A filters (`wire:model.live`). Wait for a row text, not a spinner guess.

**Exit:** `tests/Feature/Filament/Physio/PatientsListPageTest.php` and session payment Feature still green.

---

### Phase 5 — Appointments (isolate; expect flakes) ✅

**Journeys:** calendar paints; open one appointment; Paid/Not paid on day sessions if visible.

**Defer:** drag/resize, WhatsApp reminder side effects.

If Pest Browser cannot sync FullCalendar in two attempts, **stop and keep Feature as source of truth**; do not pollute helpers with `sleep(5)`.

**Exit:** `AppointmentsPageTest` Feature green; E2E calendar smoke < 5% flake on 10 local reruns before merge.

---

### Phase 6 — Physio exercises, templates, finance, analysis ✅

One smoke file per page group. Click into details; do not fill every form.

Income statement: do not hit Whish. Analysis: period pills only (Pattern C — both custom dates need Apply; don’t Livewire-spam dates).

---

### Phase 7 — Admin people and library ✅

Dashboard, therapists, patients, exercises, templates, subscription plans. Open one record each.

Therapist hard-delete: E2E only the **blocked** path (guard message). Happy-path `forceDelete` stays Feature/unit (too destructive / lock-heavy for a browser).

---

### Phase 8 — Admin ops ✅

Billing table, settings (no real backup), notifications modal, system activity modal, contact inbox.

Skip LogBull embedded UI and live payment providers.

---

### Phase 9 — Cross-panel contracts ✅

These are the tests that Feature HTTP suites split across folders:

1. Physio payment recorded → patient case detail Paid
2. Reports access Approved → patient sees cases; Pending/Denied does not
3. Encrypted case URL tampering → 404 page, not 500
4. Subscription expired physio chrome (factory-set dates, not Whish webhook)

---

### Phase 10 — CI always-on + hardening ✅

- `tests.yml` `e2e` job runs on PR/push **after** Feature (`needs: ci`); `e2e.yml` stays `workflow_dispatch` for manual full reruns
- Cache Playwright browsers
- Split shards later if > 10 min: `e2e-auth`, `e2e-patient`, `e2e-physio`, `e2e-admin`
- Optional: 375px smoke on login + patient case detail only
- Screenshot assertions stay off unless a visual bug is the ticket

**Default `pest` still Unit+Feature only** so developers without Chromium are not blocked.

---

## 4. Suggested PR sequence

| PR | Phase | Risk to existing tests |
|----|-------|------------------------|
| 1 | 0 scaffold | Low if phpunit/Pest scoped correctly |
| 2 | 1 auth | Low |
| 3 | 2 public | Low |
| 4 | 3 patient + payment badges | Low; may add `data-testid` on badges only if needed |
| 5 | 4 physio clinical | Medium (Livewire lists) |
| 6 | 5 appointments | High flake — smallest PR |
| 7 | 6 physio secondary pages | Medium |
| 8 | 7–8 admin | Medium (wide pages) |
| 9 | 9 cross-panel | Medium (data setup) |
| 10 | 10 CI | Process only |

Never combine Phase 5 with anything else.

---

## 5. Regression checklist (paste into every E2E PR)

```text
[ ] ./vendor/bin/pest                     # Unit + Feature, no Browser
[ ] composer test:e2e -- --group=e2e-phase-0  # plus all landed phase groups
[ ] No SESSION_DRIVER / Turnstile / Whish changes in tests/Pest.php Feature path
[ ] No new business logic in Filament Pages
[ ] No seed of production-like secrets
[ ] New tests tagged e2e + e2e-phase-N
```

---

## 6. Current-logic notes (do not fight these in E2E)

- Roles are `UserRole` enum + panel middleware, **not** spatie/shield.
- Patient case sessions: custom Blade table in `CaseDetail`, not a Filament table.
- Session “paid” is **description-linked finance**, keyed by therapist + patient full name + `Y-m-d`, shared across sessions that day.
- Patient IDs in URLs are `EncryptedId`, not integer ids.
- Login is Fortify `/login` with Turnstile; Filament panel `->login(false)`.
- Demo passwords are `password` (seeders). E2E factories should still set explicit hashes.

---

## 7. Definition of done (whole program)

- `tests/Browser` covers auth, public smoke, patient case payment, physio patient/session smoke, admin list smoke, one cross-panel payment + reports-access journey
- Feature CI unchanged and green
- E2E on CI as a **second** job
- This folder’s README status line lists landed phases
- Appointments E2E either stable or explicitly deferred with Feature cited
