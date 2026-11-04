# Architecture Findings

Review date: 2026-11-04. Branch: `work/from-play`, merged into `main` at `e266e62f` (481 commits), plus the uncommitted parity work.

**The branch can be simplified, but not by replacing its core design.** The core design is sound: Laravel serves a JSON API, React renders every screen, and one Node renderer produces pages, mail and PDF. Most of the extra code is in the layer between Laravel and React, where every endpoint and every page repeats the same steps by hand. A few shared patterns there remove the most code.

Severity measures how much code a finding removes or how much risk it carries:

- **High:** a lot of repeated code, or it has already caused a bug.
- **Medium:** a clear saving with moderate scope.
- **Low:** a local cleanup.

Code-level duplication and dead code are in [1-branch-simplification-report.md](1-branch-simplification-report.md). Overlapping items are marked "see report 1". Parity and error-state findings are in [9-migration-audit-report.md](../react-conversion/9-migration-audit-report.md).

---

## High

### 1. No shared contract between Laravel and React (pilot done)

- **Today:**
  - Controllers build 322 response arrays inline, and only 14 Resource classes exist.
  - Pages declare 247 response types of their own across 73 files.
  - 267 of the 277 API calls are written in page files, with hand-built URLs and cache keys.
- **Bug it caused:** `PlanDetails.tsx` read `queryKeys.admin.planDetails` but refreshed `['admin', 'tier-details', planId]`, so the page never refreshed after an edit.
- **Simpler:**
  - One Resource per endpoint.
  - Response types written once per area.
  - Per-area hooks in `lib/api/<panel>/<area>.ts` that own the URL, the cache key, the cache refresh and the toast.
- **Status:** the pilot on admin subscription plans is done, and the PlanDetails bug is fixed. These files are the reference:
  - `lib/api/admin/subscriptionPlans.ts`
  - `lib/api/mutation.ts` (`useApiMutation`)
  - `app/Http/Resources/Admin/SubscriptionPlans/`
  - `MutationResultResource`
- **Rollout:** the order for the remaining areas is in [10-api-contract-rollout.md](../react-conversion/10-api-contract-rollout.md).

### 2. Controllers repeat the same opening steps by hand

- **Today:**
  - 127 manual `EncryptedId::decode` calls in 56 files.
  - 77 `abort_if(... 404)` checks.
  - 19 private lookup methods (`case()`, `patient()`, `therapist()`) copied between controllers. Some copies have drifted, see report 1, High 2.
  - 101 methods validate inline, against 18 controllers that use `*Rules` classes.
  - The `booking.enabled` check is copied 12 times in 5 files.
- **Simpler:**
  - Route-model binding for `EncryptedId`, which decodes the id and resolves the record within the therapist's own data (404 when it isn't theirs). The controller then only calls `authorize`.
  - Validation always goes through `*Rules`.
  - The booking flag becomes middleware.

### 3. Every page reimplements form handling

- **Today:**
  - Pages hold 612 `useState` calls, often one per field plus separate open and error state for each modal.
  - There are 23 local copies of validation-error mapping (`fieldErrors`, `messageOf`, `applyErrors`), even though `axiosFieldErrors` exists.
  - `CaseDetailPage.tsx` alone is 892 lines with 12 `FormModal`s.
- **Simpler:** a `useFormModal(mutation)` hook built into `FormModal` that owns the field values, open state, server errors, reset and toast. `useApiMutation` from finding 1 already covers the server errors and the toast.

---

## Medium

### 4. Some of the new uncommitted code breaks the thin-controller rule or copies code

- **`PhysioAppointmentStatusController`:** validates inline, picks the service method with a `match`, and clears the stats cache itself. That belongs in one `ChangeAppointmentStatusAction`.
- **`PhysiotherapyCaseCauses`, `PhysiotherapyCaseTitles`, `PhysiotherapyInjuryTypes`:** near-identical JSON loaders. `ExerciseJsonCatalog` already does this job and could be shared (see report 1).
- **`PhysioBookingBlockImpactController`:** validates inline and copies `PhysioSettingsController::storeBookingBlock` (see report 1).
- **Single-method controllers:** the sleep-pattern and reports-access controllers have one method each and could join a patient controller.

### 5. Interfaces with only one implementation

- **Today:**
  - 48 of 51 `I*` interfaces have a single implementation.
  - Only `IRenderer`, `ITurnstileService` and `IMessageChannel` have several, and only 7 interfaces are swapped out in tests.
  - The rule allows `I*` interfaces only when there are several implementations.
- **Examples:** 11 `IAdmin*AnalyticsRepository` and 12 `IBooking*` interfaces (see report 1 for Booking).
- **Simpler:** drop about 41 of them and inject the concrete class, one domain per PR.

### 6. Domain logic in `app/Core/Spa`

- **Today:**
  - `PhysioAnalysisPayload` (235 lines) applies plan and feature gating.
  - `AppointmentCalendarFeed` (187 lines) does timezone maths and merges data from the Appointments and Booking domains.
  - `PatientGlobalDocumentTree` (174 lines) combines three domain services.
  - Each has one caller.
- **Simpler:** move them to `Analytics/Physio/Presenters`, `Appointments/Presenters` and `Injuries/Presenters`. `SpaShellBuilder` is legitimate plumbing, but its 37 hard-coded nav items could become a config array.

### 7. Duplicate pages across portals

- **Today:**
  - Admin and Physio have separate `Exercises` (237 / 516 lines), `ExerciseDetails` (295 / 469), `ExerciseForm` (140 / 136) and `Templates` (178 / 211) pages, with no shared code.
  - The paginator type is declared 19 times.
- **Simpler:** shared components with a `panel` prop, and the `PageMeta` type from `lib/api/types.ts`.

---

## Low

### 8. `documents/boot.ts` has two theme managers

The physio and patient managers are about 140 lines of near-duplicate code. One function that takes the allowed themes and a `system` option would replace both.

### 9. `router.tsx` repeats the portal block

The same `HydrateFallback`, `errorElement` and catch-all block is repeated for each of the three portals. A `portal(path, Shell, children)` helper removes the copies. Record ids also travel as query strings (`?patient_id=&case_id=`), while only the patient portal uses path params.

### 10. PDF closures in `routes/panels.php`

Two near-identical closures (lines 112–130) decode the id, call `PatientReportViewService` and build the PDF response. They belong in `PatientExportController`.

### 11. `renderer/prerender.ts` repeats `SpaDocument`

It re-implements in TypeScript what `SpaDocument` does in PHP to fill the host page: placeholders, JSON escaping and script nonces. The two can drift apart. A shared contract test is the cheap fix, and report 1, High 5, removes most of the path.

---

## Considered and rejected

- **Inertia.js instead of the JSON API with TanStack Query:** it would remove the page-data duplication, but it means rewriting about 470 routes and all routing and data fetching. Finding 1 gets most of the gain at a fraction of the cost.
- **Splitting the renderer into separate PDF and mail services, or rendering mail in PHP:** the PHP option brings back Blade, which the project forbids. The current single renderer with a circuit breaker is the simpler setup.

---

## Suggested order

1. **Finding 1:** roll out the API contract, area by area, following [10-api-contract-rollout.md](../react-conversion/10-api-contract-rollout.md).
2. **Finding 2:** add `EncryptedId` route binding and move validation to `*Rules`. Do it together with report 1, High 2 (the shared physio lookup).
3. **Finding 3:** the form hook, on top of `useApiMutation`.
4. **Medium findings:** one PR each.
5. **Low findings:** take them when you touch the file.
