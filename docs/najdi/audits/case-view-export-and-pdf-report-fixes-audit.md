# Case View/Export & PDF Report Fixes — Recon Audit

Read-only recon. No code changed. All paths absolute from repo root
`/home/user/myproject`.

---

## Bug 1 — Patient Portal "View case" 404s at `/patient-dashboard/view/case/{id}`

**Route registration** (exists, correctly registered):
`app/Providers/Filament/PatientPanelProvider.php:73-83`
```php
Route::get('/view/case/{injuryId}', function (string $injuryId) {
    $decodedInjuryId = EncryptedId::decode($injuryId);
    $result = app(IPatientReportViewService::class)
        ->getCaseReportForViewing($decodedInjuryId, (int) auth()->id());
    return response($result['pdf']->output(), 200, [...]);
})->name('report.case.view');
```
Panel id `patient`, panel path `patient-dashboard` (`PatientPanelProvider.php:35-36`). Filament's route registrar (`vendor/filament/filament/routes/web.php:15-30`) prefixes every panel route with `Route::name("{$panelId}.")` inside `Route::name('filament.')`, and `->prefix($panel->getPath())`. So the full registered name is **`filament.patient.report.case.view`** and the full URI is **`/patient-dashboard/view/case/{injuryId}`** — this matches the URL in the bug report exactly. The route is not missing.

**Caller (case-detail.blade.php):**
`resources/views/filament/patient/pages/case-detail.blade.php:71`
```blade
href="{{ route('filament.patient.report.case.view', $injury->id) }}"
```
Passes the **raw plain integer** `$injury->id` (e.g. `42`).

**Mismatch:** The route handler decodes the param via
`App\Core\Support\EncryptedId::decode()` (`app/Core/Support/EncryptedId.php:15-27`):
```php
public static function decode(string $encrypted): int
{
    try {
        $value = Crypt::decryptString($encrypted);
        if (! ctype_digit($value) || (int) $value <= 0) {
            abort(404);
        }
        return (int) $value;
    } catch (DecryptException) {
        abort(404);
    }
}
```
A plain string like `"42"` is not a valid `Crypt::encryptString()` payload, so `Crypt::decryptString()` throws `DecryptException`, which is caught and turned into `abort(404)`. The route itself resolves (URI pattern matches), but the handler self-aborts with 404 — indistinguishable from a routing 404 to the browser, matching the reported symptom exactly.

**Root cause:** `case-detail.blade.php:71` builds the "View" link with the plain `$injury->id` instead of `\App\Core\Support\EncryptedId::encode($injury->id)`. The route expects an encrypted id string (compare the correctly-encoded sibling calls at lines 132/206 for session view, which do use `EncryptedId::encode(...)`).

---

## Bug 2 — Patient Portal "Download case" 404s at `/patient-dashboard/exports/case/{id}`

**Route registration** (exists, correctly registered):
`app/Providers/Filament/PatientPanelProvider.php:97-98`
```php
Route::get('/exports/case/{injuryId}', [PatientExportController::class, 'caseReport'])
    ->name('exports.case');
```
Full name `filament.patient.exports.case`, full URI `/patient-dashboard/exports/case/{injuryId}` — matches the bug report's URL exactly.

**Handler:** `app/Http/Controllers/Exports/PatientExportController.php:25` (`caseReport()`), line 26:
```php
$injuryId = EncryptedId::decode($injuryId);
```
Same `EncryptedId::decode()` as bug 1 — aborts 404 on a non-decryptable value.

**Caller (case-detail.blade.php):**
`resources/views/filament/patient/pages/case-detail.blade.php:82`
```blade
href="{{ route('filament.patient.exports.case', $injury->id) }}"
```
Again passes the raw `$injury->id`, not `EncryptedId::encode($injury->id)`.

**Root cause:** Identical class of bug to bug 1 — `case-detail.blade.php:82` fails to encode the injury id before building the export link, so `PatientExportController::caseReport()` line 26 throws/aborts 404 via `EncryptedId::decode()`.

---

## Bug 3 — Case detail page: per-session row actions (View/Download/menu) don't fire

**Component:** `App\Filament\Patient\Pages\CaseDetail` (`app/Filament/Patient/Pages/CaseDetail.php`), a Filament `Page` (itself a Livewire component), backed by view `resources/views/filament/patient/pages/case-detail.blade.php`. This is the same page that renders the Session History table (no separate Livewire sub-component — the table markup lives directly in this Blade file).

Each session row has three icon actions. Markup exists in two places (desktop `<table>` at lines 116-165, mobile `<div class="cd-session-cards">` duplicate at lines 170-241) with identical logic:

1. **View (eye icon)** — `case-detail.blade.php:132` (desktop) / `:206` (mobile):
   ```blade
   href="{{ route('filament.patient.report.session.view', \App\Core\Support\EncryptedId::encode((int) $session->id)) }}"
   ```
   Correctly encodes the session id. Structurally sound — matches the route's expectation (`PatientPanelProvider.php:85-95`, which also decodes via `EncryptedId::decode()`).

2. **Download icon** — `case-detail.blade.php:143` (desktop) / `:218` (mobile):
   ```blade
   href="{{ route('filament.patient.exports.session', $session->id) }}"
   ```
   **Passes the raw, unencoded `$session->id`** — same missing-`EncryptedId::encode()` defect as bugs 1 and 2. This hits `PatientExportController::sessionReport()` (`app/Http/Controllers/Exports/PatientExportController.php:65`, `EncryptedId::decode($sessionId)` at line 66), which aborts 404. This is a confirmed, code-level root cause for the Download action not working.

3. **Third icon (visually a hamburger/menu glyph — 3 horizontal lines; functionally "View exercises")** — `case-detail.blade.php:151-161` (desktop) / `:227-237` (mobile):
   ```blade
   <button type="button" class="cd-download-icon-btn" ... x-on:click="openExercisesModal({{ (int) $session->id }})">
   ```
   This is a pure Alpine.js handler (no network request) bound to `x-data` declared on the ancestor `<div class="cd-page" x-data="{...}">` (`case-detail.blade.php:18-36`), which defines `openExercisesModal(sessionId)`. Structurally the directive, function, and modal component (`resources/views/components/form-modal.blade.php`, included at `case-detail.blade.php:247-428` as `<x-form-modal>`) are all present and wired correctly. **No code-level defect was found for this third action** — CSP is in report-only mode by default (`config/csp.php:20`, `env('CSP_REPORT_ONLY', true)`) and explicitly whitelists `'unsafe-eval'` for Alpine (`app/Http/Middleware/ApplyContentSecurityPolicy.php:96`), so it should not block Alpine expression evaluation. This action could not be confirmed broken by static reading alone; recommend runtime/browser verification before assuming it shares the same root cause as the Download icon.

**Cosmetic note (not a functional-block finding):** `.cd-cell-action { width: 112px; }` (`public/css/filament/Patient/Pages/case-detail.css:170-172`) is narrower than the 3×44px icon buttons + gaps (~140px) in `.cd-action-group`/`.cd-download-icon-btn` (`case-detail.css:175-196`), causing visual overflow in the fixed-width cell. This does not itself explain "no action fires" (no `overflow:hidden`/`pointer-events:none` present) but is worth noting as a secondary layout issue in the same table.

**Root cause:** The Download action fails for the same reason as bugs 1/2 — `case-detail.blade.php:143` and `:218` pass the raw `$session->id` to `route('filament.patient.exports.session', ...)` instead of `EncryptedId::encode((int) $session->id)`, so `EncryptedId::decode()` in `PatientExportController::sessionReport()` aborts 404. The View action is correctly encoded and structurally sound. The third ("menu"/view-exercises) action has no identifiable static defect — needs runtime confirmation.

---

## Bug 4 — PDF report prints admin's email instead of the treating therapist's

**Patient-portal reports are clean on this point.** Both `RenderPatientCaseReportAction::execute()` (`app/Domains/PatientPortal/Actions/RenderPatientCaseReportAction.php:42`) and `RenderPatientSessionReportAction::execute()` (`app/Domains/PatientPortal/Actions/RenderPatientSessionReportAction.php:41`) pass `'therapist' => $injury->therapist` / `$injury?->therapist` — the correct Eloquent `BelongsTo` relation (`Injury::therapist()`, `app/Domains/Injuries/Models/Injury.php:71-74`, `belongsTo(User::class, 'therapist_id')`) — down to the Blade views. **Neither `resources/views/exports/patient-case-report.blade.php` nor `resources/views/exports/patient-session-report.blade.php` currently renders any email address at all** (footer only shows therapist name + license, e.g. `patient-case-report.blade.php:230-236`, `patient-session-report.blade.php:222-228`). So the "admin email" defect is not in these two templates as they stand today — there's simply no email field yet (see bug 6).

**The one template that does show an email today** is the physio-side case report:
`resources/views/exports/case-report.blade.php:8-9`
```php
$auth = auth()->user();
$generatedBy = trim(($auth?->first_name ?? '').' '.($auth?->last_name ?? '')) ?: ($auth?->email ?? '—');
```
rendered in the header at `case-report.blade.php:151`: `<div>By: {!! $pdfText($generatedBy) !!}</div>`.

**Data flow:** `App\Domains\Patients\Actions\ExportCaseReportAction::execute()` (`app/Domains/Patients/Actions/ExportCaseReportAction.php:28-47`) does **not** pass any `generatedBy`/`therapist` value to the view at all — the Blade template reaches directly into `auth()->user()` itself (session-current user), rather than pulling from `$case->therapist` (the Injury's own treating-therapist relation, available on the `$case` variable already passed in at line 40). This is the "wrong Eloquent relationship" pattern flagged in the task brief: the identity shown is whoever is currently authenticated and hit the export route (`PhysioExportController::caseReport()`, `app/Http/Controllers/Exports/PhysioExportController.php:122-152`), not necessarily the case's actual treating therapist.

Note: in the current authorization chain, `authorizePatientOwnership($patientId)` (`PhysioExportController.php:130`) restricts this route to therapists who own the patient, so in practice `auth()->user()` and the treating therapist usually coincide today — but the template is still architecturally wrong (session-user instead of relationship), which is the exact class of bug described.

**Secondary/tangential finding (same family, different template):** `app/Domains/Exports/Actions/GenerateTherapistExportAction.php:47`:
```php
$generatedBy = $request->requestedByUser?->fullName() ?: 'Admin';
```
Falls back to the literal string `'Admin'` (not an email) if the requesting user has no name set. Feeds `RenderTherapistExportCaseReportAction::execute()` (`app/Domains/Exports/Actions/RenderTherapistExportCaseReportAction.php:23-31`) → `resources/views/exports/therapist-export-case-report.blade.php:138` (`<div>By: @arabicText($generatedBy)</div>`). Flagged for awareness only — not the primary match for the reported symptom, since it displays a name/'Admin' string, not an email.

**Root cause:** `exports/case-report.blade.php:8-9` sources the "generated by" identity (and its email fallback) from `auth()->user()` (the current session user) instead of the case's own treating-therapist relationship (`$case->therapist`), which is available but unused in that Action/view.

---

## Bug 5 — PDF report logo is too small

**Shared asset source:** `app/Core/Export/ExportLogoHelper.php`:
```php
public const DISPLAY_WIDTH = 90;   // line 12
public const DISPLAY_HEIGHT = 64;  // line 15
```
Used in the shared partial `resources/views/exports/partials/logo.blade.php:3-9`:
```blade
<img src="{{ $logoDataUri }}" class="logo" alt="TheraLink"
     width="{{ \App\Core\Export\ExportLogoHelper::DISPLAY_WIDTH }}"
     height="{{ \App\Core\Export\ExportLogoHelper::DISPLAY_HEIGHT }}">
```

**But the visual size is also independently re-asserted by a duplicated `.logo` CSS rule inside every consuming template's own `<style>` block** (not shared/centralized — each file repeats it):

| Template | `.logo` CSS width | Line |
|---|---|---|
| `exports/patient-case-report.blade.php` | `90px` | 36 |
| `exports/patient-session-report.blade.php` | `90px` | 53 |
| `exports/case-report.blade.php` | `90px` | 79 |
| `exports/therapist-export-case-report.blade.php` | `90px` | 70 |
| `exports/patient-record.blade.php` | `90px` | 64 |
| `exports/analytics-report.blade.php` | `80px` | 16 |
| `exports/income-statement-report.blade.php` | `80px` | 16 |

Since CSS in dompdf overrides the `width`/`height` HTML attributes, both the shared constants **and** each template's local duplicated `.logo` rule govern final size — a full fix must touch both the `ExportLogoHelper` constants/partial and each of the 7 per-template CSS rules (they are not centralized into one stylesheet or partial).

**Root cause:** Logo is rendered at a small fixed size (90×64px via `ExportLogoHelper::DISPLAY_WIDTH/HEIGHT`, reinforced by a duplicated `90px`/`80px` `.logo` CSS rule repeated in each of 7 templates) — there is no single point of control, so "too small" is enforced redundantly in multiple places.

---

## Bug 6 — Therapist's email must also appear in the footer of every PDF report

**Are the session report and case report on a shared layout?** Only partially.

- **Shared:** the logo, via `@include('exports.partials.logo')` — used identically by `patient-case-report.blade.php:104`, `patient-session-report.blade.php:119`, `case-report.blade.php:144`, and 4 other templates (see bug 5 table). Fixing `resources/views/exports/partials/logo.blade.php` + `ExportLogoHelper` constants is a single-point change for the image itself.
- **Not shared:** header layout, `<style>` CSS block, and footer markup are all **duplicated per-file**, not extracted into a common partial/layout. Each of `patient-case-report.blade.php` (footer at lines 226-238), `patient-session-report.blade.php` (footer at lines 218-230), and `case-report.blade.php` (footer at lines 299-304) defines its own independent `<table class="footer">`. None of the three currently prints an email address in the footer (case-report's footer is just "TheraLink · Confidential..." / "Generated {date}"; the two patient-portal footers show therapist name + license only, no email).

**Consequence for the fix:** because there is no shared footer partial, adding the treating therapist's email to the footer must be done independently in each of these templates (at minimum `patient-case-report.blade.php`, `patient-session-report.blade.php`, and — if in scope — `case-report.blade.php`). There is no single shared footer/base-layout file that would let one edit cover all reports simultaneously; only the logo partial offers that leverage.

**Data availability:** `$therapist` (an `App\Domains\Users\Models\User` via `Injury::therapist()`) is already passed into both patient-portal report views (`RenderPatientCaseReportAction.php:42`, `RenderPatientSessionReportAction.php:41`), so `$therapist->email` is available to the footer without any new query — this is purely a template change, not a data-flow change, for those two. `case-report.blade.php` would need `$case->therapist` similarly threaded through (it isn't currently loaded/passed by `ExportCaseReportAction::execute()`, `app/Domains/Patients/Actions/ExportCaseReportAction.php:28-47`).

**Root cause:** No footer email field exists in any of the three report templates today, and no shared footer partial exists to add it once — each template's footer table is independently authored and must be edited separately.

---

## Shared template impact (awareness only)

The shared logo partial `resources/views/exports/partials/logo.blade.php` (backed by `ExportLogoHelper::DISPLAY_WIDTH`/`DISPLAY_HEIGHT`) is also `@include`d by these report types beyond the session/case reports — a fix to the shared partial/constants will incidentally resize the logo on all of them too (their local duplicated `.logo` CSS rule would still need separate updates, per the bug 5 table):

- `resources/views/exports/analytics-report.blade.php` (Physio Analytics PDF export)
- `resources/views/exports/income-statement-report.blade.php` (Income Statement export)
- `resources/views/exports/patient-record.blade.php` (Patient Record export — also the one other template that shows an email today, `$user?->email` at line 203, but that's the *patient's* email in a patient-identity context, not the therapist-email defect described in bug 4)
- `resources/views/exports/therapist-export-case-report.blade.php` (bulk therapist case export, used by queued job `GenerateTherapistExportAction`)

None of these were analyzed in depth per the task's scope — flagged only so the logo-partial fix isn't applied without awareness of its blast radius.
