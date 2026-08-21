# Test Failures Recon (16 stable names)

**Date:** Friday, August 21, 2026
**Phase:** 1 — read-only recon
**Branch:** `dev` (dirty working tree; see Bisect)
**No code changes in this phase.**

---

## Stop gate (needs explicit approval before Phase 2)

1. **Group A is not suite-order isolation bleed.** On the current tree, all 8 named tests fail when run alone via `--filter`. Two separate causes: (a) uncommitted `catch (ValidationException)` in appointment save paths, which hides errors from Livewire’s test harness; (b) a committed stale Lebanon phone assertion that now contradicts `PhoneNumberRules` (7 digits are valid). Fix (a) is app-code (rethrow after toast, matching `CaseSessionPanel`) or a test-harness change — not a Pest teardown. Fix (b) is a test fixture update.
2. **Groups B and C are stale tests against intentional copy/markup rewrites already on `dev` HEAD.** Current pages still tell the same story / still render the insurance-phone field; the exact strings and ids the tests lock onto were rewritten. Recommendation: update the assertions. Do not restore the old marketing sentences or the `ins-phone` id unless Najdi wants that copy/id back.
3. **Group D `SessionPaymentQuickEntryTest` is not a closed-case payment guard gap.** The Add Payment button and payment modal are hidden on closed cases, and `saveSessionPayment()` is blocked by `assertCaseOpenForMutation()`. The test fails because Alpine source always contains `this.paymentModalOpen = true`. **Do not treat this as a priority finance/case-closure bug.**

---

## Step 0 — Consecutive full-suite runs

Command used (as specified):

```bash
docker compose exec app php artisan test
docker compose exec app php artisan test
```

| Run | Failed | Risky | Skipped | Passed | Duration |
| --- | ---: | ---: | ---: | ---: | ---: |
| 1 | 79 | 0 | 3 | 2841 | 444.83s |
| 2 | 221 | 2 | 3 | 2700 | 434.22s |

**The original 16 names were present in both runs.** They are stable as a set. Counts are not: run 2 added a large QueryException cluster (`SQLSTATE[42P01] relation "users" does not exist`).

### Local DB actually used

`phpunit.xml` still names `theralink_test` / `theralink`. `.env.testing` still names `therapist_testing` / `therapist`. `tests/Pest.php` **forces** `DB_HOST=postgres`, `DB_DATABASE=therapist_testing`, `DB_USERNAME=therapist` whenever `GITHUB_ACTIONS` is unset. `Tests\TestCase` aborts if the resolved pgsql database is not `therapist_testing`.

So a local `docker compose exec app php artisan test` talks to **`therapist_testing`**, not `theralink_test`. Guarding only `theralink_test` does not isolate this suite.

### Unstable extras (treat separately from the 16)

Run 1 started dropping into `QueryException` mid-file inside `AppointmentRepositoryTest` (`countForDate` onward) after earlier tests in that same file had passed. That is a schema disappearing under a live PHPUnit process, not a business-rule flake. No test in this repo calls `migrate:fresh` / `dropAllTables` / `DROP SCHEMA`. Most likely cause: another process hitting `therapist_testing` during the run (a Codex session was active in another terminal), or a leftover empty schema that `RefreshDatabase` then trusted via an intact `migrations` table.

Run 2’s 221 failures are that cascade plus the original 16. They are **not** an expansion of Group A–D names.

Dirty-tree extra (not in the original 16): untracked `tests/Feature/Filament/Physio/FormDraftPersistencePhase2Test.php` — “it renders accidental-close restore wiring…” looking for `this.newSessionDraftRestore($wire)` / `newSessionDraftAccidentalClose($wire)`.

---

## Bisect vs uncommitted local state

Working tree is **not** clean `dev`. Material uncommitted paths include appointment save/validation, `AppointmentFieldGuard`, settings/WhatsApp kill-switch, and form-draft JS.

| Cluster | On clean `dev` HEAD? | On current dirty tree? |
| --- | --- | --- |
| A — appointment/booking `assertHasErrors` (7 tests) | **No** — HEAD still lets `$this->validate()` throw | **Yes** — new `catch (ValidationException)` + `notifyError()` + `return` |
| A — Lebanon 7-digit phone (1 test) | **Yes** — `PhoneNumberRules` already allows 7 or 8 digits | **Yes** (same committed code) |
| B — public copy | **Yes** — expected sentences exist only in tests | **Yes** |
| C — Tabler CDN + `ins-phone` | **Yes** | **Yes** |
| D — `bulkMarkAsRead` HTML + `paymentModalOpen = true` | **Yes** | **Yes** |

Group A was **not** labeled “pre-existing” from full-suite reproducibility alone. Appointment/booking failures bisect to **uncommitted** save-path changes. The phone assertion, and all of B–D, bisect to **committed HEAD**.

---

## Group A — Validation-not-firing cluster

**Symptom:** `Component has no errors. Failed asserting that false is true.` at `vendor/livewire/livewire/src/Features/SupportValidation/TestsValidation.php:40`.

**Isolation check (this recon):** all 8 failed when run with `--filter` on just those names (8 failed / 8 assertions / 3.83s). They do **not** pass as a file/filter island on the current tree. Suite-order correlation and `--order-by=random` are therefore not the mechanism.

Livewire’s `assertHasErrors()` does **not** read `$component->getErrorBag()`. It reads `store(...)->testing.validator` (set only when a `ValidationException` bubbles to Livewire’s testing hook) or `testing.errors` (copied from the error bag on dehydrate if non-empty). Livewire’s own `validate()` mutates the exception’s message bag and **rethrows**; it does not populate the component error bag first.

No `Livewire::rulesFor()`, shared static `$rules`, or singleton validator showed up on these paths. `PhoneNumberRules::validationRule()` is a fresh Closure each call.

### A1 — Appointments + profile booking (7 tests) — test-harness vs swallowed `ValidationException`

**Files:**

- Tests: `tests/Feature/Filament/Physio/AppointmentsPageTest.php`, `tests/Feature/Filament/Physio/PatientProfileBookingTest.php`
- App: `app/Filament/Physio/Pages/Appointments.php` (`saveAppointment()`), `app/Filament/Physio/Patients/Concerns/ManagesPatientAppointmentBooking.php` (`saveBooking()`)

**Uncommitted change (not on HEAD):**

```php
try {
    $this->validate($rules);
} catch (ValidationException $e) {
    $this->notifyError($e->validator->errors()->first() ?? 'Please check the form and try again.');
    return;
}
```

HEAD still calls `$this->validate(...)` without catching. Catching prevents Livewire from storing `testing.validator`. The method then returns normally, so the test sees an empty error bag even though validation *did* run.

This is **not** a real “validation rules stopped firing” product bug. Invalid input is rejected (toast + early return; create/update is not reached). It **is** a real mismatch with `assertHasErrors()`, introduced by the toast UX change.

Contrast: `CaseSessionPanel::saveSessionPayment()` notifies **and rethrows** (`throw $e`), which keeps `assertHasErrors()` working.

`notifyError()` in `app/Filament/Concerns/NotifiesWithFilament.php` only sends a Filament notification; it does not clear the error bag.

**Root cause:** uncommitted app-code change + Livewire test harness, **not** isolation bleed.

**Recommended fix approach:** In `saveAppointment()` / `saveBooking()`, after `notifyError()`, rethrow the `ValidationException` (same pattern as `CaseSessionPanel`). That keeps the toast and restores `assertHasErrors()`. Alternative: drop the catch (HEAD behavior) or change tests to `assertNotified()` — weaker, because it would not prove the field error bag.

Do not “fix” this with Pest `tearDown` / cache flush. `TestCase` already `Cache::flush()`s.

### A2 — Lebanon patient phone length (1 test) — stale fixture vs committed rule

**Files:**

- Test: `tests/Feature/Filament/Physio/PatientsListPageTest.php` — `it rejects an invalid lebanon patient phone length` (`+9618199992`, comment “7 local digits”)
- Rules: `app/Domains/Patients/Support/PhoneNumberRules.php` (on HEAD: 7 or 8 local digits are valid)
- Create path: `PatientsList::createPatientDirectly()` — `$this->validate()` is **not** caught; `PhoneNumberRules::optional()` applies

`+9618199992` is 7 subscriber digits after `+961`. Current `isValid()` returns true. Validation passes, patient create proceeds, `assertHasErrors(['addForm_phone'])` sees no errors.

This matches the dedicated suite in `tests/Unit/Domains/Patients/Support/PhoneNumberRulesTest.php` and `tests/Feature/Filament/LebanonPhoneLengthValidationTest.php` (“accepts lebanon numbers with 7 or 8 local digits”, including `+9613720545`). Commit `753b25fb` (“Allow Lebanese 03 numbers with a leading zero”) is the rule change; this one PatientsList example was not updated.

**Root cause:** stale test, on clean `dev`. Not isolation bleed. Not a regression of phone validation.

**Recommended fix approach:** Point this example at a truly invalid length (6 or 9 local digits), e.g. `+961372054` / `+961701112222`, matching `PhoneNumberRulesTest`. Do not tighten the rule back to 8-only unless product wants to undo 03/landline support.

---

## Group B — Stale content assertions

All three blades are **unmodified** in the working tree. Failures exist on `dev` HEAD: the expected strings live only in tests.

### About

- Test: `tests/Feature/Public/AboutPageTest.php` — `it presents the complete connected-care story...`
- View: `resources/views/public/about.blade.php`

| Assertion | In current About page? |
| --- | --- |
| `Care works better when everything stays connected.` | Yes (H1) |
| `Important care should not depend on scattered paper and disconnected tools.` | **No** |
| `The essentials of a practice, organized around continuous care.` | Yes (H2) |
| `Technology should strengthen the care relationship—not stand between it.` | Yes (H2) |
| physiotherapy-first / additional modules / `Want to learn more about TheraLink?` | Yes |

Scattered paper remains only as a different sentence: “Replace scattered paper files with structured, accessible patient information.” The locked sentence was removed in an About rewrite (`9b442085` / later content work). The rest of the connected-care story is still there.

**Root cause:** stale assertion. Not a missing-About-page regression.

**Recommended fix:** Replace that one `assertSee` with the current scattered-paper wording (or drop it if it is no longer brand-locked). Leave the other story asserts.

### Homepage

- Test: `tests/Feature/Public/HomepageTest.php`
- View: `resources/views/public/home.blade.php`

Expected: `Connecting therapists and patients through organized care.` and `The organized way to run your practice.`

Current hero:

- Eyebrow, two spans: `Connecting therapists and patients` + `Through organized care.` (capital T; not one sentence)
- H1: `More time for care.` / `Less time for admin.`
- CTA includes **Start free trial**

`assertSeeText` will not match the old single sentence (split + capitalization). `The organized way to run your practice.` is gone. The plans-omission test still checks `assertDontSee('A plan for the size of your practice.')` and `id="plans"` — that behavior is a separate, still-valid concern coupled to a stale hero assert, so it fails before those checks.

The positioning test also `assertDontSee('Start free trial')`, which would fail on current copy even after the eyebrow is updated.

Prior audits already recorded this drift (`docs/najdi/audits/homepage-redesign-recon.md`, `homepage-how-it-works-section-audit-2026-08-15.md`).

**Root cause:** stale tests after an intentional homepage rewrite. Not a “hero deleted by accident” regression.

**Recommended fix:** Update hero asserts to the current two-line eyebrow + H1. Split the plans-omission test so it does not depend on hero copy. Revisit `assertDontSee('Start free trial')` — that is now a real CTA, not something to forbid.

### Contact

- Test: `tests/Feature/Contact/ContactFormTest.php` — `it renders the contact page...` expects `Let’s talk about your practice.` (Unicode apostrophe in the test)
- View: `resources/views/public/contact.blade.php` H1 is **`How can we help?`**

No “talk about your practice” string remains in views. `homepage-redesign-recon.md` already marked this heading missing.

**Root cause:** stale test after an intentional contact heading rewrite.

**Recommended fix:** Assert `How can we help?` (and keep recipient / `aria-current` checks). Do not restore the old H1 unless brand asks for it.

---

## Group C — CDN / asset integrity

### Tabler icons-webfont on patients page

- Test: `tests/Feature/Security/CdnResourceIntegrityTest.php` — GET `/physio-dashboard/patients`, expect `config('cdn-resources.tabler_icons_webfont')` url + `integrity` + `crossorigin`
- Config still pinned: `config/cdn-resources.php` → jsDelivr `@tabler/icons-webfont@3.26.0`
- Partial still exists: `resources/views/filament/shared/tabler-icons-webfont.blade.php`
- **Nothing includes that partial.** Physio patients view (`resources/views/filament/physio/pages/patients.blade.php`) `@push`es only `patients.css`. No Tabler classes found under physio views.

Other CdnResourceIntegrity tests (hash of the CDN bytes, Chart.js self-host) are a different path and were not in the failing 16.

**Root cause:** stale test / orphaned partial. The patients page no longer loads that CDN asset, so the integrity attributes are absent because the `<link>` is absent — not because SRI was stripped from a still-loaded script.

**Recommended fix:** Point the render test at a page that still includes the partial, **or** delete/stop asserting Tabler on patients if Heroicons fully replaced it. Optionally remove the unused Blade partial. Restoring the CDN on patients is only needed if Tabler glyphs are still required there.

### Flag / insurance phone id

- Test: `tests/Feature/Components/FlagCdnAndNationalitySelectTest.php` — `it renders work phone, insurance phone, and nationality selects on physio profile`
- Still present: `id="so-work-phone"`, `id="pi-nationality"`, `phoneCountryInput`, `nationalitySelect`, flagcdn, `flag-searchable-select.js`
- Insurance tel. is **`id="pi-insurance-phone"`** in `resources/views/filament/physio/patients/_portal-identity-fields.blade.php` (label “Insurance tel.”). `id="ins-phone"` exists only in the test.

**Root cause:** stale selector after an id prefix rename. **Not** a missing insurance-phone field.

**Recommended fix:** Assert `id="pi-insurance-phone"`.

---

## Group D — Component-specific behavior

### `NotificationDetailModalTest` (Admin)

- Failing test: `tests/Feature/Filament/Admin/NotificationDetailModalTest.php` — `it renders gmail-style inbox row markup` → `assertSeeHtml('wire:click="bulkMarkAsRead"')`
- Method still exists: `app/Filament/Shared/Pages/BaseNotificationsPage.php` `bulkMarkAsRead()`
- Button still exists: `resources/views/filament/shared/pages/partials/notifications-controls.blade.php`
- Rendered only when `$hasSelection` is true (`resources/views/filament/shared/pages/notifications.blade.php`: `$hasSelection = count($selectedIds) > 0`)
- The failing test never `set('selectedIds', ...)` (a neighboring test does, for Cancel vs Clear)

Physio `tests/Feature/Filament/Physio/NotificationDetailModalTest.php` was not in the 16.

**Root cause:** stale HTML assert. Bulk mark-as-read was moved behind selection, not removed.

**Recommended fix:** Select at least one id before asserting the button, and/or add a `->call('bulkMarkAsRead')` behavior test. Do not put the button back in the empty-selection toolbar unless UX wants that.

### `SessionPaymentQuickEntryTest` — closed case Add Payment

- Test: `tests/Feature/Filament/Physio/SessionPaymentQuickEntryTest.php` — `it hides Add Payment on a closed case`
- Component: `app/Filament/Physio/Patients/Livewire/CaseSessionPanel.php`
- View: `resources/views/filament/physio/patients/livewire/case-session-panel.blade.php`
- Guard: `app/Filament/Physio/Patients/Concerns/GuardsClosedPhysioCase.php`

**UI guard (present):** `$isCaseClosed = ($case?->status ?? '') === 'closed'`. `@unless ($isCaseClosed)` wraps the Add Payment / Edit Session / Delete Session buttons, the payment modal include, and the edit-session modal.

**Server guard (present):** `saveSessionPayment()` starts with `if (! $this->assertCaseOpenForMutation()) { return; }`, which toasts `This case is closed. Reopen the case to make changes.` and does not call `RecordSessionPaymentAction`.

**Why the test fails:** `assertDontSeeHtml('paymentModalOpen = true')` matches Alpine inside the always-rendered `@script`:

```js
openPaymentModal() {
    this.paymentSubmitting = false;
    this.paymentModalOpen = true;
    ...
}
```

That function is emitted whenever a session exists, including closed cases. The closed-case HTML dump from run 1 shows this exact assignment in `wire:effects` scripts. The Add Payment **button** is not in that closed-case toolbar.

The same test then `call('saveSessionPayment')` + `assertNotified()` + `Transaction::...->count() === 0`. Those later asserts did not run because `assertDontSeeHtml` failed first. The server path is still guarded in code.

**Root cause:** stale HTML selector. **Confirmed: not a real closed-case payment-recording gap.**

**Severity:** do **not** prioritize this ahead of B/C as a finance/audit incident. Closed-case payment entry is blocked in UI and in the Livewire write path.

**Recommended fix:** Assert absence of the button label / `openPaymentModal()` click target (e.g. `assertDontSee('Add Payment')` plus the existing `saveSessionPayment` + zero-transaction checks). Optionally still assert the modal partial is not included. Do not remove `openPaymentModal()` from the shared Alpine object solely to satisfy the substring.

---

## What this recon is not

- Not a past-date appointment or name-capitalization investigation. Those paths were not treated as in-scope fixes.
- Not a recommendation to restore old marketing copy, `ins-phone`, or a always-visible bulk-mark-as-read control without a product decision.
- Not a claim that the 79 → 221 count jump is Group A flake; that jump is schema/`users` missing under `therapist_testing`.

---

## Suggested Phase 2 order (after approval)

1. Group D session-payment **test selector only** (cheap, clears a scary-looking finance failure).
2. Group A1 rethrow-after-toast on appointment/booking saves (uncommitted tree; keep toast UX).
3. Group A2 phone fixture (6/9 digits).
4. Groups B and C assertion updates to current copy/ids/CDN wiring.
5. Group D admin notifications test: select rows before asserting `bulkMarkAsRead`.
6. Separately: align `phpunit.xml` / `.env.testing` / `Pest.php` DB names, and stop concurrent jobs on `therapist_testing` during full-suite runs.
