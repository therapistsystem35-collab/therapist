# Recon: Patient Portal Report Logo + URL ID Encryption

**Date:** 2026-07-21  
**Scope:** Phase 1 read-only audit. No code changes made.  
**Screenshot context:** `/patient-dashboard/view/session/1` — blurry logo + raw integer session ID.

---

## 1. Logo audit

### 1.1 Asset inventory (`public/Images/`)

| File | Exists | Dimensions | Size | MD5 |
|------|--------|------------|------|-----|
| `Logo-dashboards.png` | ✅ | **3509 × 2481 px** (RGBA) | 72,562 B | `d83792bf…` |
| `Logo.png` | ✅ | **3509 × 2481 px** (RGBA) | 96,686 B | `2c73b716…` |

Both files share pixel dimensions but are **different image content** (different hashes, different compression).  
`Logo-dashboards.png` is the canonical asset used by all three Filament panel brand logos and public/auth UI.  
`Logo.png` is what all clinical PDF export blades reference today.

**Conclusion on blur:** Source resolution is **not** the problem — both PNGs are ~39× larger than the 90 px CSS display width (more than enough for print/DPI). The likely causes are:

1. **Wrong asset** — PDFs use `Logo.png` while the rest of the product (including the patient panel chrome in the screenshot) uses `Logo-dashboards.png`. The task requires consolidating on `Logo-dashboards.png`.
2. **Different visual content** — `Logo.png` may contain finer detail (wordmark, gradients) that DomPDF rasterizes poorly at small display sizes even from a large source.
3. **DomPDF rendering** — patient/case PDF blades use `public_path()` file reference with CSS `width: 90px; height: auto;`. DomPDF `dpi` is **96** (`config/dompdf.php:217`). No explicit `width`/`height` HTML attributes on `<img>`. Analytics/income PDFs use a **base64 data-URI** path via `ExportLogoHelper` instead (different code path, same underlying `Logo.png` file today).

### 1.2 Every PDF/export logo reference

#### Patient-portal reports (in scope for task)

| File | Lines | CSS display width | Image path | Embed method |
|------|-------|-------------------|------------|--------------|
| `resources/views/exports/patient-session-report.blade.php` | 53, 119–120 | 90 px | `public_path('Images/Logo.png')` | `file_exists` guard + `<img src="{{ public_path(...) }}">` |
| `resources/views/exports/patient-case-report.blade.php` | 36, 104–105 | 90 px | `public_path('Images/Logo.png')` | same |

Rendered by:
- `App\Domains\PatientPortal\Actions\RenderPatientSessionReportAction` → `exports.patient-session-report`
- `App\Domains\PatientPortal\Actions\RenderPatientCaseReportAction` → `exports.patient-case-report`

No logo logic in the Actions themselves — entirely blade-owned.

#### Therapist-side case export (related — same `Logo.png` pattern)

| File | Lines | CSS display width | Image path | Embed method |
|------|-------|-------------------|------------|--------------|
| `resources/views/exports/case-report.blade.php` | 51, 124–125 | 90 px | `public_path('Images/Logo.png')` | `file_exists` guard + `<img src="{{ public_path(...) }}">` |

Rendered by:
- `App\Domains\Patients\Actions\ExportCaseReportAction` → `exports.case-report`
- Route: `GET /physio-dashboard/exports/case-report?patient_id=…&case_id=…` (encrypted query params)
- Modal wiring: `resources/views/filament/physio/patients/cases/detail.blade.php:746–753` → `export-modal` partial with `$encryptedPatientId` / `$encryptedCaseId`

#### Other export blades using `Logo.png` (out of patient-portal screenshot scope, but same wrong path)

| File | Lines | CSS width | Path | Embed |
|------|-------|-----------|------|-------|
| `resources/views/exports/patient-record.blade.php` | 41, 127–128 | 90 px | `Logo.png` | `public_path()` — comment at line 3 explicitly says logo MUST use `public_path()`, not `asset()` |
| `resources/views/exports/analytics-report.blade.php` | 16, 59–60 | 80 px | via `$logoDataUri` | base64 data URI |
| `resources/views/exports/income-statement-report.blade.php` | 16, 61–62 | 80 px | via `$logoDataUri` | base64 data URI |

#### PHP helpers / actions owning logo resolution

| File | Lines | Current path | Pattern |
|------|-------|--------------|---------|
| `app/Core/Export/ExportLogoHelper.php` | 11, 23–34 | `public_path('Images/Logo.png')` | Reads file → `data:image/png;base64,…` via `logoDataUri()` / `pdfHeader()` |
| `app/Domains/Finance/Actions/ExportIncomeStatementAction.php` | 33–38 | `public_path('Images/Logo.png')` | Inline duplicate of base64 logic (does not use `ExportLogoHelper`) |

#### Non-PDF references (already correct — `Logo-dashboards.png`)

- `app/Providers/Filament/{Admin,Physio,Patient}PanelProvider.php` — `brandLogo(asset('Images/Logo-dashboards.png')…)`
- Auth blades, public nav, homepage, sidebar brands — all `asset('Images/Logo-dashboards.png')`

### 1.3 Recommended Phase 2A approach (for gate review)

1. **Single canonical path:** `public_path('Images/Logo-dashboards.png')` everywhere PDFs need a logo.
2. **Centralize:** Update `ExportLogoHelper::logoDataUri()` to point at `Logo-dashboards.png`; consider migrating patient/case/physio-case blades to use the helper (or a shared partial) so embed method is consistent — task allows blade `<img>` but DDD prefers helper-owned resolution.
3. **Do not rely on path swap alone if blur persists:** At 3509 px source → 90 px display, resolution is already sufficient. If blur remains after asset swap, next levers are explicit `<img width="…" height="…">` for DomPDF and/or base64 embed (proven pattern in analytics PDF).
4. **No new directory needed** — `public/Images/` exists with exact casing `Logo-dashboards.png`.
5. **Do not delete `Logo.png` in this task** unless explicitly requested — other exports still reference it today.

---

## 2. URL ID encryption audit

### 2.1 Existing encryption infrastructure

**`App\Core\Support\EncryptedId`** (`app/Core/Support/EncryptedId.php`)

- `encode(int $id): string` — `Crypt::encryptString((string) $id)`
- `decode(string $encrypted): int` — decrypt; `abort(404)` on failure or non-positive integer
- Sample encoded length for `id=1`: **200 chars** (URL-safe in test env, no encoding needed for path segment)

**`@eid` Blade directive** (`app/Providers/AppServiceProvider.php:231–233`)

```php
Blade::directive('eid', fn ($expression) =>
    "<?php echo rawurlencode(\App\Core\Support\EncryptedId::encode($expression)); ?>");
```

**`DecryptsRouteIds` trait** (`app/Core/Support/Traits/DecryptsRouteIds.php`)

- `decryptPatientId()` — query param `patient_id`
- `decryptCaseId()` — query param `case_id`
- `decryptSessionId()` — query param `session_id`
- `encryptedPatientIdFromRequest(int $patientId): string` — preserves encrypted string from request for re-linking

**Reference pattern — Physio panel (encrypted query params, not path segments)**

| Page | Slug | Mount | Encrypted public props |
|------|------|-------|------------------------|
| `PatientCaseDetail` | `patients/case` | `decryptPatientId()` + `decryptCaseId()` then ownership | `$encryptedPatientId`, `$encryptedCaseId` (strings) + `#[Locked] int $patientId`, `$caseId` |
| `PatientSessionDetail` | `patients/session` | + `decryptSessionId()` + session-belongs-to-case | + `$encryptedSessionId`, `#[Locked] int $sessionId` |

Links use `@eid` in blade, e.g.  
`resources/views/filament/physio/patients/cases/detail.blade.php:321`  
`/patients/session?patient_id=@eid($patient->id)&case_id=@eid($case->id)&session_id=@eid($session->id)`

**Reference pattern — Admin panel**

| Page | Slug | Mount |
|------|------|-------|
| `PatientDetail` | `patient-detail` | Query param `?patient=<encrypted>` — `EncryptedId::decode()` in mount; `#[Locked] string $encryptedPatientId` |

**Architecture doc gap (confirmed)**

`docs/[04] Main/TheraLink-Patient-Account-and-Portal-Architecture.md:1545` explicitly states:  
> `EncryptedId::decode()` is not used in the patient panel — N/A.

`docs/[04] Main/TheraLink-DB-Reference.md:305–309` requires encryption for all patient/case/session IDs in URLs.

### 2.2 Patient panel — raw integer ID surfaces

#### Filament pages (path-parameter slugs)

| Class | Slug | Mount signature | Ownership checks (after find) | Public ID props |
|-------|------|-----------------|------------------------------|-----------------|
| `TherapistDetail` | `therapist/{patientId}` | `mount(int $patientId)` | `userOwnsPatient(auth, patientId)` + `reports_access_status === Approved` | `#[Locked] int $patientId` |
| `CaseDetail` | `case/{injuryId}` | `mount(int $injuryId)` | resolve `Patient` via injury → `userOwnsPatient` + `Approved` | `#[Locked] int $injuryId`, `#[Locked] int $patientId` |

**Note:** Task mentions `CaseDetail::downloadSessionReport(int $sessionId)` — **this method does not exist** in the codebase. Session view/download is handled via named GET routes in blade links (below), not a Livewire action. Architecture doc §1535 references it but implementation was never added or was removed.

#### Authenticated GET routes (`PatientPanelProvider::authenticatedRoutes()`)

| Route | Handler | Param type | Constraint | Ownership |
|-------|---------|------------|------------|-----------|
| `GET /view/case/{injuryId}` | Closure → `IPatientReportViewService::getCaseReportForViewing` | `int $injuryId` | `->where('injuryId', '[0-9]+')` | Service: injury → patient → `userOwnsPatient` + Approved + closed + `hasReport()` |
| `GET /view/session/{sessionId}` | Closure → `getSessionReportForViewing` | `int $sessionId` | `->where('sessionId', '[0-9]+')` | Service: session → injury → patient → `userOwnsPatient` + Approved |
| `GET /exports/case/{injuryId}` | `PatientExportController::caseReport` | `int $injuryId` | `[0-9]+` | Controller: same ownership chain + closed + `hasReport()` |
| `GET /exports/session/{sessionId}` | `PatientExportController::sessionReport` | `int $sessionId` | `[0-9]+` | Controller: session → injury → patient → ownership |

Route names: `filament.patient.report.case.view`, `filament.patient.report.session.view`, `filament.patient.exports.case`, `filament.patient.exports.session`.

#### Link-generation sites (must switch to encoded IDs)

| File | Lines | Current pattern |
|------|-------|-----------------|
| `resources/views/filament/patient/pages/reports.blade.php` | 215, 223 | `TherapistDetail::getUrl(['patientId' => $relationship->id])` |
| `resources/views/filament/patient/pages/therapist-detail.blade.php` | 116 | `CaseDetail::getUrl(['injuryId' => $injury->id])` |
| `resources/views/filament/patient/pages/case-detail.blade.php` | 23 | `TherapistDetail::getUrl(['patientId' => $patient->id])` |
| `resources/views/filament/patient/pages/case-detail.blade.php` | 59, 70 | `route('filament.patient.report.case.view', $injury->id)`, `route('…exports.case', $injury->id)` |
| `resources/views/filament/patient/pages/case-detail.blade.php` | 120, 131 | `route('filament.patient.report.session.view', $session->id)`, `route('…exports.session', $session->id)` |

**Not URL-exposed (Livewire wire:click — raw int OK for internal calls, out of URL encryption scope):**

- `Reports.php`: `approveAccess(int $patientId)`, `declineAccess(int $patientId)`, `dismissCareTeamNotice(int $patientId)` — wired in `reports.blade.php:238–247` with `$relationship->id`
- `Profile.php`: `selectPatient(int $patientId)` — internal state, not a route param

### 2.3 Decryption ≠ authorization (existing checks to preserve)

| Entry point | Checks after ID resolution |
|-------------|---------------------------|
| `TherapistDetail::mount` | `Patient::find` → `userOwnsPatient(auth, patient.id)` → `reports_access_status === Approved` |
| `CaseDetail::mount` | `Injury::find` → resolve `Patient` by `user_id + therapist_id` → `userOwnsPatient` → `Approved` |
| `PatientReportViewService` | injury/session find → patient resolve → `userOwnsPatient` → `Approved` → (case only) closed + `hasReport()` |
| `PatientExportController` | identical to service |

After encryption: decode first (`abort(404)` built into `decode()`), then run the same ownership chain unchanged.

### 2.4 Persisted URL risk (activation links, email, WhatsApp)

**Searched:** `app/Domains/PatientPortal/**`, `app/Domains/Notifications/**`, `app/Mail/**`, `app/**/*.php` for `patient-dashboard/case`, `patient-dashboard/therapist`, `patient-dashboard/view`, `patient-dashboard/exports`.

**Finding:** No code persists patient-portal case/session/therapist URLs in notifications, emails, or outbound messages. Patient portal entry uses:

- Login redirect → `/patient-dashboard` (no entity ID)
- Activation links → token-based (`account_activation_tokens`), not entity IDs

**Risk of breaking stored links:** **Low / none expected** for this change. Encrypted URLs will not match old integer URLs — acceptable per task (no persisted links found).

### 2.5 Recommended Phase 2B approach (for gate review)

**Design choice required at implementation:**

Physio/admin use **query-param encryption** on fixed slugs; patient panel currently uses **path-param integers**. Two viable alignments:

| Option | Example URL | Pros | Cons |
|--------|-------------|------|------|
| A — Encrypt path segments | `/patient-dashboard/case/{encrypted}` | Minimal URL shape change | Must remove `[0-9]+` constraints; 200-char segments; Filament `getUrl(['injuryId' => EncryptedId::encode(…)])` |
| B — Query params (physio parity) | `/patient-dashboard/case?injury_id=@eid($id)` | Matches physio/admin; `@eid` works in blade | Slug changes; Filament page registration changes |

Either way:
1. Decode at top of `mount()` / route handler / controller method.
2. Keep `#[Locked] int` for decoded IDs internally (matches physio convention).
3. Add `string $encrypted…Id` props where re-linking is needed (physio pattern).
4. Update **4 route definitions** in `PatientPanelProvider` — remove `[0-9]+` constraints, accept encrypted string param.
5. Update **~8 test files** that hit raw integer URLs (see §3.2).

---

## 3. Test baseline

**Environment:** Docker `myproject-app-1`, **PHP 8.4.22**, `docker compose -f docker-compose.yml -f docker-compose.local.yml exec app php artisan test`

**Two consecutive full-suite runs (2026-07-21):**

| Run | Passed | Skipped | Failed | Assertions | Duration |
|-----|--------|---------|--------|------------|----------|
| 1 | **2141** | **3** | **28** | 12570 | 228.62s |
| 2 | **2141** | **3** | **28** | 12570 | ~262s |

Counts are identical across both runs. Failures are **pre-existing** (unrelated to this task — no code was changed).

### 3.1 All 28 failing tests (run 2)

1. `Tests\Unit\Core\Filament\PanelNavigationSearchIndexBuilderTest`
2. `Tests\Unit\Domains\Appointments\Services\AppointmentServiceTest`
3. `Tests\Unit\Domains\PatientPortal\PortalAccessBadgeTest`
4. `Tests\Unit\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTOTest`
5. `Tests\Unit\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTOTest`
6. `Tests\Feature\DashboardTest` — physio dashboard refreshed
7. `Tests\Feature\Domains\Batch3ValidationFixesTest`
8. `Tests\Feature\Filament\Admin\AnalyticsPageTest`
9. `Tests\Feature\Filament\Admin\NotificationDetailModalTest`
10. `Tests\Feature\Filament\Physio\AnalysisIn…` (MethodNotFoundException)
11. `Tests\Feature\Filament\Physio\AppointmentsPageTest` (×2 reschedule tests)
12. `Tests\Feature\Filament\Physio\ClosedCase…` (×2 MethodNotFoundException)
13. `Tests\Feature\Filament\Physio\ExercisesPageTest`
14. `Tests\Feature\Filament\Shared\PanelPageSearchTest`
15. `Tests\Feature\Public\HomepageTest` (×5)
16. `Tests\Feature\Public\PoliciesPageTest` (×4)
17. `Tests\Feature\Security\CdnResourceIntegrityTest`
18. `Tests\Feature\Security\CspAndAssetUrlFixesTest` (×2)

### 3.2 Patient-portal tests that will require updates in Phase 2B (currently passing)

These assert raw integer IDs in URLs and will break once encryption lands:

| Test file | Raw URL patterns used |
|-----------|----------------------|
| `tests/Feature/Filament/Patient/PatientCaseReportDownloadTest.php` | `/patient-dashboard/exports/case/{id}`, `/patient-dashboard/case/{id}`, Livewire `['injuryId' => $case->id]` |
| `tests/Feature/Filament/Patient/PatientSessionReportDownloadTest.php` | `/patient-dashboard/exports/session/{id}` |
| `tests/Feature/Filament/Patient/PatientReportViewTest.php` | `route('filament.patient.report.*.view', $id)`, `/view/case/99999`, `/view/session/99999` |
| `tests/Feature/Filament/Patient/PatientDashboardTest.php` | `Livewire::test(TherapistDetail::class, ['patientId' => $patient->id])` |
| `tests/Feature/Exports/DirectExportTest.php` | `/patient-dashboard/exports/case/1`, `/exports/session/1`, `$case->id` |
| `tests/Feature/Security/PreventSensitiveResponseCachingTest.php` | may include patient export routes |
| `tests/Feature/Security/SecurityHeadersTest.php` | case report route with `$case->id` |

Logo-only Phase 2A may additionally touch PDF content assertions in `PatientSessionReportDownloadTest` if logo HTML changes (unlikely — tests assert clinical content, not logo path).

---

## 4. Phase 2 file touch list (preview)

### 2A — Logo

| File | Change |
|------|--------|
| `resources/views/exports/patient-session-report.blade.php` | `Logo.png` → `Logo-dashboards.png` |
| `resources/views/exports/patient-case-report.blade.php` | same |
| `resources/views/exports/case-report.blade.php` | same (therapist-side case export) |
| `app/Core/Export/ExportLogoHelper.php` | same (analytics/income path) |
| `app/Domains/Finance/Actions/ExportIncomeStatementAction.php` | same (or delegate to helper) |
| Optionally `resources/views/exports/patient-record.blade.php` | same path for consistency |

### 2B — URL encryption

| File | Change |
|------|--------|
| `app/Filament/Patient/Pages/TherapistDetail.php` | decode encrypted path param |
| `app/Filament/Patient/Pages/CaseDetail.php` | decode encrypted path param |
| `app/Providers/Filament/PatientPanelProvider.php` | 4 routes — encrypted params, drop `[0-9]+` |
| `app/Http/Controllers/Exports/PatientExportController.php` | decode params |
| `app/Domains/PatientPortal/Services/PatientReportViewService.php` | no signature change (still `int`) — decode happens in route/controller |
| `resources/views/filament/patient/pages/{reports,therapist-detail,case-detail}.blade.php` | encode in links |
| Tests listed in §3.2 | use `EncryptedId::encode()` in URLs |

---

## 5. Open questions for gate approval

1. **URL shape:** Path-segment encryption (keep current URL structure) vs query-param encryption (physio parity)? No strong codebase default for patient panel today.
2. **Logo scope:** Patient + therapist case reports only, or also `patient-record.blade.php` + `ExportLogoHelper` (analytics/income) in the same PR?
3. **Architecture doc drift:** Update `TheraLink-Patient-Account-and-Portal-Architecture.md` §1545 ("EncryptedId N/A") when 2B ships?

---

**Status: Phase 1 complete. Awaiting explicit go-ahead before any file edits.**
