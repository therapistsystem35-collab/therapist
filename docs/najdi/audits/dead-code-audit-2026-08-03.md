# System-Wide Dead Code Audit — 2026-08-03

Phase 1 read-only recon. No code changes, no deletions, no branch, no commits.

## Scope & method

- Scanned `app/**` (954 PHP files), `resources/views/**` (390 Blade files), `routes/**`, `config/**` (orphan keys only).
- Excluded: `vendor/`, `node_modules/`, `storage/`, `bootstrap/cache/`, `public/build/`, `database/migrations/**` (except informational drift notes).
- Primary technique: zero-reference grep across `app/`, `resources/views/`, `routes/`, `tests/`, `database/seeders/`, `config/`, plus manual second-pass against the caution list (ServiceProvider bindings, interface contracts, Livewire/Filament magic wiring, queued jobs, event listeners, route-only references, feature gates, intentional typo columns).
- No PHPStan/Psalm in project; used ad-hoc PHP scan scripts for class-level zero-ref candidates, then manually verified each.
- Console commands registered via Laravel auto-discovery were **not** flagged as dead solely for lacking string references.

## Scale summary

| Category | Count | Approx. lines |
|----------|------:|--------------:|
| **Table 1 — Confirmed dead** | 7 artifacts | ~350 |
| **Table 2 — Needs manual confirmation** | 24 artifacts | ~1,450 |
| **Table 3 — Unreachable UI / dead scaffold** | 3 surfaces (+ starter bundle) | ~1,400 |
| **Table 4 — Commented-out code blocks (≥5 lines)** | 0 | 0 |
| **Informational — live legacy kept intentionally** | 1 block (`Appointments.php`) | ~320 |
| **Informational — migration/table drift** | 1 note | — |

**Rough total removable if all Table 1 + scaffold bundle approved:** ~1,750 lines across ~15 files/artifacts.

---

## Table 1 — Confirmed dead code (high confidence)

| File | Type | Lines | Why confirmed dead |
|------|------|------:|--------------------|
| `app/Providers/ExerciseServiceProvider.php` | class (ServiceProvider) | 27 | Duplicate of bindings already in `AppServiceProvider.php:217–224`. **Not** listed in `bootstrap/providers.php`. Zero callers; removing it cannot break DI. |
| `app/Domains/Exercises/Actions/UploadExerciseDocumentAction.php` | class (Action) | 21 | Superseded by `UploadExerciseDocumentFileAction` (used from Admin/Physio `ExerciseDetails` and Physio `Exercises`). Zero `app()`/DI references. Calls `$service->upload()` but `IExerciseDocumentService` no longer defines `upload()` — structurally broken if ever invoked. |
| `app/Domains/Exercises/DTO/UploadExerciseDocumentData.php` | class (DTO) | 20 | Only referenced by dead `UploadExerciseDocumentAction`. |
| `app/Domains/Exercises/Exceptions/ExerciseDocumentFileNotFoundException.php` | class (Exception) | 11 | Never thrown, never caught, never imported outside its own file. |
| `app/Filament/Concerns/InteractsWithNotificationInbox.php` | trait | 247 | Zero `use InteractsWithNotificationInbox` in codebase. Superseded by `BaseNotificationsPage` + `filament.shared.pages.notifications` (used by Admin/Physio/Patient `Notifications` pages). Checked Blade for `wire:click` action names — none reference this trait's methods. |
| `resources/views/components/external-script.blade.php` | Blade component | 27 | Zero `<x-external-script>` / `@include` references. Sibling `external-stylesheet` **is** used (`tabler-icons-webfont.blade.php`). `config/cdn-resources.php` exists but this component is never mounted. |
| `resources/views/components/admin/page-shell.blade.php` | Blade component | 28 | Placeholder shell ("Content coming soon"). Zero `<x-admin.page-shell>` references anywhere. |

**Table 1 subtotal:** 7 artifacts, ~381 lines, 5 PHP classes + 1 trait + 2 Blade components.

---

## Table 2 — Needs manual confirmation

| File | Type | Lines | Why it looks unused | What's uncertain / how to confirm |
|------|------|------:|---------------------|-----------------------------------|
| `app/Domains/Notifications/Events/Discipline/Physio/AssessmentDue.php` | class (Event) | 42 | Never passed to `NotificationService::notify()`. | `PhysioMessageBuilder` + `PhysioNotificationType::ASSESSMENT_DUE` exist; demo seeder writes notification rows with this type string. Likely **planned** for assessment reminders. Confirm with product before delete. |
| `app/Domains/Notifications/Events/Discipline/Physio/ExercisePlanAssigned.php` | class (Event) | 40 | Same — zero dispatch sites. | Message builder + enum wired; demo data uses type string. Planned exercise-plan notification? |
| `app/Domains/Notifications/Events/Discipline/Physio/SessionCompleted.php` | class (Event) | 42 | Same. | May replace direct `CreateNotificationData` inserts when session-close flow is unified. |
| `app/Domains/Notifications/Events/Clinical/PatientInactivity.php` | class (Event) | 42 | Same. | `ClinicalMessageBuilder` handles `PATIENT_INACTIVITY`; no scheduler dispatches it yet. Neglected-cases mail exists separately — confirm overlap. |
| `app/Domains/Notifications/Events/System/SubscriptionStatusChanged.php` | class (Event) | 43 | Same. | Expiry WhatsApp + popup flows use other paths. Event may be intended for in-app notifications on status transitions. |
| `app/Domains/Subscriptions/Addons/Actions/PurchaseTherapistAddonAction.php` | class (Action) | 77 | Zero `app()`/Filament calls. | Addon tables, expiry command, and `AddonExpiryProcessingService` are live. Purchase UI may be upcoming. DTO + repository bindings exist. |
| `app/Domains/Subscriptions/Addons/Actions/CancelTherapistAddonAction.php` | class (Action) | 38 | Zero callers. | Same — partial addon billing scaffold. |
| `app/Domains/Subscriptions/Addons/Actions/MarkAddonPaymentPaidAction.php` | class (Action) | 37 | Zero callers; expiry service marks paid via `IAddonPaymentRepository` directly. | Admin "mark renewal paid" UI may be planned (pending payments created with note `Renewal period — awaiting manual payment confirmation`). |
| `app/Domains/Subscriptions/Addons/DTO/PurchaseTherapistAddonData.php` | class (DTO) | 16 | Only used by uncalled action. | Delete only if purchase action is confirmed dead. |
| `app/Domains/Subscriptions/Addons/DTO/CancelTherapistAddonData.php` | class (DTO) | 13 | Only used by uncalled action. | Same. |
| `app/Domains/Therapists/Devices/Support/IpAddressMasker.php` | class (support) | 57 | Zero references outside file. Docblock says "therapist Devices UI" but Devices pages don't import it. | Likely forgotten wiring for privacy display. Check Devices Filament page before delete. |
| `app/Console/Support/ExpiryQaAccountProvisioner.php` | class (support) | 207 | Zero references. Error message cites `theralink:seed-expiry-qa-accounts` but **no such Artisan command** exists under `app/Console/Commands/`. | Orphaned QA helper — safe delete unless command is about to land. |
| `app/Domains/System_Loggings/Repositories/AuditLogRepository.php` | methods | 134–180 (~47 impl) | `countCreatedSince`, `countActionLikeSince`, `countWithUserSince`, `countWithoutUserSince`, `deleteById`, `deleteManyByIds` have **zero callers** outside interface + impl. | Required by `IAuditLogRepository` contract. Likely scaffold for admin log bulk-delete / summary widgets. Removing requires interface change + confirm no external API. |
| `app/Domains/Exercises/Repositories/ExerciseRepository.php` | method `allForAdminCardListOrderedByName()` | 182–192 (~11) | `@deprecated`; zero callers (replaced by `paginateForAdminCardList`). | Still on `IExerciseRepository` interface — interface cleanup decision. |
| `app/Domains/Therapists/Support/TherapistSubscriptionGuard.php` | method `isAllowlistedWhenExpired()` | 127–130 (~4) | `@deprecated` alias; zero callers (successor `isAllowlistedWhenExpired` → `isAllowlistedWhenLockedOut` is used). | Trivial alias removal once confirmed no dynamic `method_exists` usage. |
| `app/Filament/Physio/Patients/Pages/PatientFolder.php` | class (Filament Page) | 97 | Registered, hidden from nav, **zero inbound links** (`PatientFolder::getUrl()` never called). Stub UI with mock data. | Product docs still list Clinical Notes/Documents as pending. May be prototype to rewired later — see Table 3. |
| `app/Filament/Physio/Patients/Support/PatientFolderStore.php` | class (support) | 94 | Only consumed by `PatientFolder` + unused `$folders` load on `PatientProfile`. | Delete with `PatientFolder` if prototype abandoned. |
| `resources/views/filament/physio/patients/patient-folder.blade.php` | Blade view | 84 | Only rendered by unreachable `PatientFolder` page. | Same product decision as page. |
| `app/Filament/Physio/Pages/ExerciseDetails.php` | properties/methods | 59–60, 157–163 (~8) | `@deprecated` Livewire compatibility bridge (`$uploadImage`, legacy reset helpers). | May still be needed for stale browser tabs / Livewire morph — check access logs or remove after grace period. |
| `app/Filament/Physio/Pages/Appointments.php` | methods (legacy grid) | 799–1018, 1699–1822 (~320) | Marked `@legacy-inactive`; Blade uses FullCalendar via `getCalendarEvents()`. | **Still called from** `tests/Feature/Filament/Physio/AppointmentsPageTest.php` (`getMonthGrid()` etc.). Not dead — rollback/test coverage. Delete only if tests are rewritten. |
| `app/Filament/Physio/Patients/Pages/PatientProfile.php` | property `$folders` | ~102 | Loaded via `PatientFolderStore::all()` but profile Blade never renders folder links. | Dead data fetch (small perf waste). Confirm before removing load. |
| `resources/views/components/ui/feedback/toast.blade.php` | Blade component | ~30 | Automated scan: zero `<x-ui.feedback.toast>` references. | Verify against dynamic `@include` or LaralCN aliases before delete. |
| `resources/views/components/ui/feedback/loader.blade.php` | Blade component | ~20 | Same pattern. | Same. |
| `resources/views/components/ui/feedback/empty-state.blade.php` | Blade component | ~25 | Same pattern. | Same. |
| `resources/views/components/ui/layout/page-header.blade.php` | Blade component | ~30 | Same pattern. | Panels use bespoke headers / `x-ui.breadcrumb` instead. |

**Table 2 subtotal:** 24 artifacts, ~1,450 lines (excluding full legacy Appointments block counted once).

---

## Table 3 — Unreachable UI

| Page / artifact | Route | Why unreachable | Product-decision status |
|-----------------|-------|-----------------|-------------------------|
| `App\Filament\Physio\Patients\Pages\PatientFolder` | `/physio-dashboard/patient-folder?patient_id=&folder_id=` | `shouldRegisterNavigation = false`. No list row, breadcrumb, or `getUrl()` link anywhere in app/views/tests. `PatientProfile` loads folders but never links to this page. Blade buttons are inert (no `wire:click`/href). Uses mock `PatientFolderStore::sampleItemsFor()`. | **Pending** — product docs still list Clinical Notes / Documents as pending. Prototype for future patient-folder UX; real docs flow is `PatientMedicalHistory` + case documents. |
| **Clinical Notes / Assessments** (`PatientAssessments`) | ~~`/physio-dashboard/patients/assessments`~~ | **Removed** (Task 1). PHP class and Blade absent. Fill flow lives on `PatientCaseDetail` + `PatientCaseTemplates`. | **Known / unchanged** — still pending product decision on unified case-level templates; not a new finding. |
| **Laravel starter settings stack** | `/settings/profile`, `/settings/password`, `/settings/appearance`, `/settings/two-factor` | `routes/settings.php` exists but is **never loaded** (`bootstrap/app.php` only loads `web.php` + optional `physio.php`). | **Dead scaffold** — account settings live in Filament (`SystemSettings`, Physio `Settings`, Patient `Profile`). Safe delete candidate after confirming no Fortify Volt plan. |
| `resources/views/dashboard.blade.php` + `components/layouts/app/*` + `components/desktop-user-menu.blade.php` | (no route) | Breeze/Flux starter dashboard. Auth redirects go to Filament panels via `LoginResponse`. Only reference is `config/livewire.php` default layout — Filament panels override layout. | **Dead scaffold** (~1,040 lines across 9 files + 6 Volt settings views). |

### Intentionally hidden but reachable (not dead)

These use `shouldRegisterNavigation = false` but have in-app links: Admin `TherapistDetails`, `PatientDetail`, `ExerciseDetails`, `PlanDetails`, `SubscriptionPlansViewMode`; Physio `PatientProfile`, medical-history/subjective-info, case detail/templates/documents, exercise/template detail pages; Patient `TherapistDetail`, `CaseDetail`. Admin `StoragePage` **is** sidebar-visible via Filament discovery (`navigationGroup: System`, slug `storage`).

Legacy bookmark redirects (immediate redirect, not dead): `PatientCases` → profile `#section-cases`; `PatientSessionDetail` → `PatientCaseDetail`.

---

## Table 4 — Large commented-out code blocks

| File | Lines | What it appears to be |
|------|-------|------------------------|
| *(none)* | — | **Zero** blocks of 5+ lines of commented-out executable code found in `app/**` or `resources/views/**`. |

The codebase uses long **documentation** comment blocks (architecture notes, modal contracts, cache invalidation rationale) — largest is 27 lines in `PatientSearchService.php`. These are not disabled code.

**Related (live, not commented):** `Appointments.php` retains ~320 lines of `@legacy-inactive` FullCalendar-predecessor helpers, still exercised by feature tests — see Table 2.

---

## Config / env notes

| Item | Status |
|------|--------|
| `config/cdn-resources.php` | **Live** — consumed by `external-stylesheet` + integrity tests. Only dead piece is unused `external-script` component (Table 1). |
| `config/contact.php` | **Live** — `contact.to_email` used in contact form, mailer, policies. |
| `config/livewire.php` → `'layout' => 'components.layouts.app'` | Points at dead starter layout; Filament panels don't rely on it. Low-risk cleanup with scaffold bundle (Table 3). |
| Standard Laravel config keys (`cache`, `queue`, `session`, etc.) | Not flagged — framework defaults. |

No orphaned `.env` variables identified beyond what the dead scaffold might have expected (standard `APP_*`, Fortify, etc.).

---

## Migration informational (not deletion candidates)

| Migration | Note |
|-----------|------|
| `2026_04_29_000019_create_injury_physical_assessments_table.php` + `2026_07_30_000002_drop_injury_physical_assessments_table.php` | Table `injury_physical_assessments` was created then dropped. No model/repository references remain in `app/`. Historical record only — do not delete migrations. |

---

## Unused imports (informational)

Naive scan of `app/**/*.php` reported ~229 `use` statements with zero in-file short-name references. **Many are false positives** (parent classes in `extends`, fully-qualified `\Throwable` in catch, attributes). Not promoted to Table 1. Recommend a dedicated Pint/PHPStan unused-import pass rather than manual bulk removal.

---

## Recommended cleanup priority (after approval)

1. **Low risk / small:** Table 1 items (~381 lines, 7 files).
2. **Medium:** Starter scaffold bundle (Table 3 settings + layouts, ~1,040 lines).
3. **Product decision:** `PatientFolder` prototype trio (~275 lines).
4. **Architecture decision:** Undispatched notification event classes (5 × ~42 lines) — keep if notifications roadmap active.
5. **Addon billing UI decision:** Purchase/cancel/mark-paid actions (~165 lines) — keep if admin addon checkout is planned.
6. **Deferred:** Legacy Appointments helpers (~320 lines) until tests migrate off `getMonthGrid()`.

---

## Stop gate

Audit complete. **No code was modified or deleted.** Await explicit file-by-file approval before any removal.
