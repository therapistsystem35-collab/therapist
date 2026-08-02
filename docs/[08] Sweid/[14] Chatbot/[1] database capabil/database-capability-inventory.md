# Database Capability — Phase A Inventory

> **Status:** Complete  
> **Prep plan:** [`[1] database-capability-prep-plan.md`](./%5B1%5D%20database-capability-prep-plan.md) Phase A  
> **Scope:** Read-only V1 tools — map each planned tool → existing domain method **or** named gap Action. No tool code here.

---

## A. Ownership map (A2.3)

| Entity | Mechanism today | Policy? | Path |
|--------|-----------------|---------|------|
| Patient | `patients.therapist_id === auth()->id()` via `findForTherapist` + `PatientPolicy::view` | Yes | `app/Domains/Patients/Policies/PatientPolicy.php` |
| Appointment | Repo always filters `therapist_id`; mutates use `findForTherapist` → 403 | **No** | `app/Domains/Appointments/Interface/Repositories/IAppointmentRepository.php` |
| Injury (case) | Filament pages use `AuthorizesPhysioPatientAccess` (patient then case→patient); `IInjuryService::listForPatient($patientUserId, $therapistUserId)` filters `injuries.therapist_id` | **No** | `app/Core/Support/Traits/AuthorizesPhysioPatientAccess.php` |
| Session | Same trait chain: patient → case → session; `ISessionService` has **no** therapist param | **No** | same trait + `ISessionService` |
| Exercise | `ExercisePolicy::view` — active defaults + therapist’s own customs | Yes | `app/Domains/Exercises/Policies/ExercisePolicy.php` |

**Tool rule:** Reuse these checks. Never trust the LLM for ownership. Unscoped `ISessionService::findById` / `listForCase` must authorize the parent patient/case first (or call a thin owned Action).

**Avoid:** `IPatientSearchService` — system-wide Add-Patient search, not “my caseload”.

---

## B. Tool → method → gap (A2.1 · A2.2 · A2.4)

Status legend:

- **Ready** — one existing method is enough  
- **Compose** — 2–3 existing calls (no new SQL)  
- **Gap Action** — named Action required before shipping the tool  

### Patients

| Tool | Status | Existing surface | Gap / notes |
|------|--------|------------------|-------------|
| `searchPatients` | Ready | `IPatientRepository::searchForTherapist($therapistUserId, $term, $limit)` **or** `IPhysioPatientListService::listForTherapist` + `PhysioPatientListFilterData` | Prefer repo typeahead for name search; list service for filtered caseload |
| `getPatient` | Ready | `IPatientService::findForTherapist($patientId, $therapistUserId)` + `PatientPolicy::view` | Safe fields only (`file_no`, name, contact, status). Resolve `file_no` inside tool if needed |
| `getPatientSummary` | Gap Action | Pieces: `IInjuryService::listForPatient`; next appt `IAppointmentRepository::getForRange`; sessions via case list | → **`GetPatientSummaryAction`** — assemble counts, active case titles, next appointment, last session date |
| `getDiagnosis` | Compose | Own patient → `IInjuryService::listForPatient` / owned case; fields: `injuries.diagnose` (encrypted), also `patients.diagnosis` | Prefer case `diagnose`; optional `case_id`. No dedicated diagnosis service |
| `getTreatmentPlan` | Compose | Case fields: `notes`, `title`, `body_area`, `severity`, `cause`, `status` — **no** `treatment_plan` column | Document as “plan notes from case”; cut or rename in Phase B if product expects a formal plan entity |

### Appointments

| Tool | Status | Existing surface | Gap / notes |
|------|--------|------------------|-------------|
| `searchAppointments` | Ready | `IAppointmentRepository::getForRange($therapistId, $start, $end, $status?, $patientId?)` | Service layer is mutation-only — tools call **repository** (or wrap later) |
| `getTodayAppointments` | Ready | `IAppointmentRepository::getForDate($therapistId, $date)` | Same as Dashboard |
| `getUpcomingAppointments` | Ready | `getForRange` from today → today+N days, status `scheduled` (or null) | Thin wrapper OK |
| `getMissedAppointments` | Ready | **List:** `getForRange(..., status: 'missed')`. **Count:** `countByStatusForWeek(..., AppointmentStatus::Missed)` | Not a gap (prep plan example was wrong for counts) |

### Sessions

| Tool | Status | Existing surface | Gap / notes |
|------|--------|------------------|-------------|
| `getPatientSessions` | Compose | Authorize patient/case → `ISessionService::listForCase($injuryId)` | Cross-case patient sessions need → **`ListSessionsForPatientAction`** if Phase B keeps that shape |
| `getLastSession` | Gap Action | Authorize → list case sessions, take latest | → **`GetLastSessionForCaseAction`** (optional `case_id`; else newest across open cases) |
| `getSessionSummary` | Gap Action | `ISessionService::findById` is **unscoped** | → **`GetSessionSummaryForTherapistAction`** — ownership then return date, pain before/after, `progression_evaluation`, `notes`, exercise count via `ISessionExerciseService::listForSession` |

### Exercises

| Tool | Status | Existing surface | Gap / notes |
|------|--------|------------------|-------------|
| `searchExercises` | Ready | `IExerciseRepository::paginateForPhysioTherapist($therapistUserId, ExerciseLibraryQueryData)` | No `IExerciseService` — repo is the read API |
| `getExercise` | Ready | `IExerciseRepository::findById` + `ExercisePolicy::view` | |
| `getAssignedExercises` | Compose | Own session → `ISessionExerciseService::listForSession`; or walk case sessions | By `patient_id` alone → compose via cases/sessions or thin Action |

### Reports / progress

| Tool | Status | Existing surface | Gap / notes |
|------|--------|------------------|-------------|
| `getPatientReport` | **Cut (Phase B)** | PDF only — use `getPatientSummary` / `getProgressSummary` instead |
| `getProgressSummary` | Gap Action | Session `progression_evaluation` / pain; case `status`, `discharge_summary` | → **`GetCaseProgressSummaryAction`** — session count, pain trend if present, case status |

### Statistics

| Tool | Status | Existing surface | Gap / notes |
|------|--------|------------------|-------------|
| `patientCount` | Ready | `IPhysioPatientListService::countCaseloadForTherapist` / `countOpenCasesForTherapist` / `countClosedCasesForTherapist` / `countForTherapist` | Map “active” → open-cases or filter DTO |
| `appointmentCount` | Ready | `IAppointmentRepository::countForRange` / `countForDate` / `countForWeek` | |
| `attendanceRate` | Gap Action | Derive from `IAnalyticsService::getAppointmentStatusBreakdown` or `getBookedVsCompleted` | → **`ComputeAttendanceRateAction`** — `{ rate, attended, total }` |
| `commonDiagnoses` | **Cut (Phase B)** | — | Replaced by **`commonBodyAreas`** via `IAnalyticsService::getBodyAreas` |
| `commonBodyAreas` | Ready | `IAnalyticsService::getBodyAreas` | V1 replacement for `commonDiagnoses` |

---

## C. Named gap Actions (for later phases)

Do **not** implement in Phase A. Phase B cut `getPatientReport` and `commonDiagnoses` / `RankCommonDiagnosesAction`.

| Gap Action | Purpose |
|------------|---------|
| `GetPatientSummaryAction` | Aggregate cases + next appointment + last session into one JSON summary |
| `FindCaseForTherapistAction` | Therapist-scoped case get-by-id (cleaner than auth-coupled `findForPatient`) |
| `ListSessionsForPatientAction` | Sessions across all cases for one owned patient *(not needed V1 — `case_id` required)* |
| `GetLastSessionForCaseAction` | Latest session for case (or patient if case omitted) |
| `GetSessionSummaryForTherapistAction` | Owned session detail + exercise count |
| `GetCaseProgressSummaryAction` | Case progress JSON (counts, pain trend, status) |
| `ComputeAttendanceRateAction` | Attendance % from analytics breakdown |

~~`GetPatientProgressFactsAction`~~ / ~~`RankCommonDiagnosesAction`~~ — dropped with cut tools.

---

## D. Quick “prefer this interface” cheat sheet

| Concern | Prefer |
|---------|--------|
| Search my patients | `IPatientRepository::searchForTherapist` |
| List / count caseload | `IPhysioPatientListService` |
| Get one patient | `IPatientService::findForTherapist` |
| List cases | `IInjuryService::listForPatient` |
| Appointments read | `IAppointmentRepository` (`getForDate` / `getForRange` / counts) |
| Sessions for a case | `ISessionService::listForCase` **after** ownership |
| Session exercises | `ISessionExerciseService::listForSession` **after** ownership |
| Exercise library | `IExerciseRepository::paginateForPhysioTherapist` |
| Practice metrics | `IAnalyticsService` + `AnalyticsFilterData` |
| Common body areas | `IAnalyticsService::getBodyAreas` |

---

## Exit criteria

Every V1 planned tool in the prep plan catalog points at either an existing service/repository method or a named gap Action above.

**Phase B frozen catalog:** [`v1-tool-catalog.md`](./v1-tool-catalog.md)
