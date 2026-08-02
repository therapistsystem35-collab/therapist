# Database Capability — V1 Tool Catalog (frozen)

> **Status:** Frozen for V1  
> **Phase:** B ([prep plan](./%5B1%5D%20database-capability-prep-plan.md))  
> **Inventory:** [database-capability-inventory.md](./database-capability-inventory.md)  
> **Input schemas:** [tool-schemas/](./tool-schemas/)

Contracts only. No runtime tool code in this phase.

---

## Shared contracts

| Rule | Value |
|------|--------|
| Auth failures / missing owned rows | `{ "error": "not_found_or_forbidden" }` |
| Empty list (authorized, zero rows) | Success with empty array / `count: 0` — not an error |
| List `limit` | Default `10`, hard max `20` |
| Dates | ISO `YYYY-MM-DD`; app default timezone |
| Patient identity | `patient_id` (int) **or** `file_no` (string); resolve inside tool via owned lookup |
| Case / session / exercise / appointment ids | Internal numeric ids only |
| Name lookup | Prefer `searchPatients` first when the user gives a name |
| Forbidden user-facing copy | Model says: “I couldn’t find that in your records.” (no existence leak) |

### Gap Actions required before shipping (implementation later)

| Tool | Gap Action |
|------|------------|
| `getPatientSummary` | `GetPatientSummaryAction` ✅ |
| `getLastSession` | `GetLastSessionForCaseAction` ✅ |
| `getSessionSummary` | `GetSessionSummaryForTherapistAction` ✅ |
| `getProgressSummary` | `GetCaseProgressSummaryAction` ✅ |
| `attendanceRate` | `ComputeAttendanceRateAction` ✅ |

---

## Cut from V1

| Draft tool | Decision | Reason |
|------------|----------|--------|
| `getPatientReport` | **Cut** | Overlaps summary tools; today is PDF-only |
| `commonDiagnoses` | **Cut** → `commonBodyAreas` | No diagnosis-ranking API; use `IAnalyticsService::getBodyAreas` |

---

## Ship order (20 tools → 28 tools)

1. Patients → 2. Appointments → 3. Sessions → 4. Exercises → 5. Reports → 6. Statistics → 7. Subscription / Finance / Templates

### Added after V1 freeze (practice coverage)

| Tool | When |
|------|------|
| `exerciseCount` | “How many exercises do I have?” |
| `searchExercises` | query **optional** — browse library without a name |
| `getSubscription` | “Which plan am I on?” |
| `getIncomeSummary` | Revenue / expenses / net for a period |
| `caseCount` | Open vs closed case counts |
| `listPatientCases` | Cases for one patient |
| `listPendingFollowUps` | Overdue follow-ups |
| `getPracticeStats` | Dashboard session/patient stats |
| `listTemplates` | Visible form templates |

---

# 1. Patients

## `searchPatients`

1. **Name:** `searchPatients`
2. **When:** Therapist asks to find patients by name (or partial name) in their caseload.
3. **Input:** [tool-schemas/searchPatients.input.json](./tool-schemas/searchPatients.input.json) — `query` required; `status?`, `limit?`
4. **Auth:** Authenticated physio; results scoped to `therapist_id = auth id` only.
5. **Success:**
```json
{ "patients": [{ "id": 42, "name": "Ahmed Hassan", "file_no": "PT-1042", "status": "active" }] }
```
6. **Empty:** `{ "patients": [] }`
7. **Forbidden:** `{ "error": "not_found_or_forbidden" }` (e.g. not a physio)
8. **Golden:** Q: “Find patients named Ahmed” → args `{ "query": "Ahmed", "limit": 10 }` → success shape above.

## `getPatient`

1. **Name:** `getPatient`
2. **When:** Therapist wants core demographics/contact for one owned patient.
3. **Input:** [getPatient.input.json](./tool-schemas/getPatient.input.json) — `patient_id` **or** `file_no`
4. **Auth:** `PatientPolicy::view` / `findForTherapist`.
5. **Success:**
```json
{
  "id": 42,
  "file_no": "PT-1042",
  "name": "Ahmed Hassan",
  "phone": "+961…",
  "email": "ahmed@example.com",
  "date_of_birth": "1990-04-12",
  "status": "active"
}
```
6. **Not found / forbidden:** `{ "error": "not_found_or_forbidden" }`
7. **Forbidden:** same error shape.
8. **Golden:** Q: “Open patient PT-1042” → `{ "file_no": "PT-1042" }` → success above.

## `getPatientSummary`

1. **Name:** `getPatientSummary`
2. **When:** Therapist wants a short clinical/ops overview of one patient.
3. **Input:** [getPatientSummary.input.json](./tool-schemas/getPatientSummary.input.json)
4. **Auth:** Owned patient only.
5. **Success:**
```json
{
  "patient_id": 42,
  "name": "Ahmed Hassan",
  "case_count": 2,
  "active_case_titles": ["Left knee ACL"],
  "next_appointment": { "date": "2026-08-05", "time": "10:00", "status": "scheduled" },
  "last_session_date": "2026-07-28"
}
```
6. **Not found / forbidden:** `{ "error": "not_found_or_forbidden" }`
7. **Empty fields:** nulls allowed for next appointment / last session when none exist.
8. **Golden:** Q: “Summarize this patient” (id 42) → `{ "patient_id": 42 }` → success above.  
   **Needs:** `GetPatientSummaryAction`.

## `getDiagnosis`

1. **Name:** `getDiagnosis`
2. **When:** Therapist asks what diagnosis is recorded for a patient/case.
3. **Input:** [getDiagnosis.input.json](./tool-schemas/getDiagnosis.input.json) — patient identity + optional `case_id`
4. **Auth:** Owned patient; case must belong to that patient + therapist.
5. **Success:**
```json
{
  "patient_id": 42,
  "diagnoses": [
    { "case_id": 7, "title": "Left knee ACL", "diagnose": "ACL tear grade II", "status": "active" }
  ]
}
```
Source field: `injuries.diagnose` (encrypted). Prefer case-level; optional patient-level `patients.diagnosis` only if no cases.
6. **Empty:** `{ "patient_id": 42, "diagnoses": [] }`
7. **Forbidden:** `{ "error": "not_found_or_forbidden" }`
8. **Golden:** Q: “What’s Ahmed’s diagnosis?” → after resolve `{ "patient_id": 42 }` → success above.

## `getTreatmentPlan`

1. **Name:** `getTreatmentPlan`
2. **When:** Therapist asks for the treatment plan / clinical plan notes for a case.  
   **Contract note:** There is no `treatment_plan` column — returns case plan notes fields from `injuries`.
3. **Input:** [getTreatmentPlan.input.json](./tool-schemas/getTreatmentPlan.input.json)
4. **Auth:** Owned patient + owned case.
5. **Success:**
```json
{
  "case_id": 7,
  "title": "Left knee ACL",
  "notes": "Focus on quad control; avoid open-chain early.",
  "cause": "Sports injury",
  "body_area": "knee",
  "severity": "moderate",
  "status": "active"
}
```
6. **Not found / forbidden:** `{ "error": "not_found_or_forbidden" }`
7. **Forbidden:** same.
8. **Golden:** Q: “What’s the treatment plan for case 7?” → `{ "patient_id": 42, "case_id": 7 }` → success above.

---

# 2. Appointments

## `searchAppointments`

1. **Name:** `searchAppointments`
2. **When:** Therapist asks for appointments in a date range, optionally filtered by patient/status.
3. **Input:** [searchAppointments.input.json](./tool-schemas/searchAppointments.input.json)
4. **Auth:** Repo scoped to therapist id.
5. **Success:**
```json
{
  "appointments": [
    {
      "id": 1001,
      "date": "2026-08-05",
      "start_time": "10:00",
      "status": "scheduled",
      "patient_id": 42,
      "patient_name": "Ahmed Hassan"
    }
  ]
}
```
6. **Empty:** `{ "appointments": [] }`
7. **Forbidden:** `{ "error": "not_found_or_forbidden" }`
8. **Golden:** Q: “Appointments for patient 42 next week” → `{ "start_date": "2026-08-03", "end_date": "2026-08-09", "patient_id": 42 }`.

## `getTodayAppointments`

1. **Name:** `getTodayAppointments`
2. **When:** Therapist asks who they see today (or on a given day).
3. **Input:** [getTodayAppointments.input.json](./tool-schemas/getTodayAppointments.input.json)
4. **Auth:** Therapist-scoped list.
5. **Success:** same list shape as `searchAppointments`.
6. **Empty:** `{ "appointments": [] }`
7. **Forbidden:** `{ "error": "not_found_or_forbidden" }`
8. **Golden:** Q: “Who do I see today?” → `{}` → today’s list.

## `getUpcomingAppointments`

1. **Name:** `getUpcomingAppointments`
2. **When:** Therapist asks what’s coming up in the next N days.
3. **Input:** [getUpcomingAppointments.input.json](./tool-schemas/getUpcomingAppointments.input.json) — `days` default 7
4. **Auth:** Therapist-scoped; prefer `status = scheduled` (and confirmed if stored separately).
5. **Success:** same appointments list shape.
6. **Empty:** `{ "appointments": [] }`
7. **Forbidden:** `{ "error": "not_found_or_forbidden" }`
8. **Golden:** Q: “What’s coming up?” → `{ "days": 7 }`.

## `getMissedAppointments`

1. **Name:** `getMissedAppointments`
2. **When:** Therapist asks who missed / no-showed in a range.
3. **Input:** [getMissedAppointments.input.json](./tool-schemas/getMissedAppointments.input.json)
4. **Auth:** Therapist-scoped; status fixed to `missed`.
5. **Success:** same appointments list shape with `"status": "missed"`.
6. **Empty:** `{ "appointments": [] }`
7. **Forbidden:** `{ "error": "not_found_or_forbidden" }`
8. **Golden:** Q: “Who missed this week?” → `{ "start_date": "2026-07-27", "end_date": "2026-08-02" }`.

---

# 3. Sessions

## `getPatientSessions`

1. **Name:** `getPatientSessions`
2. **When:** Therapist wants sessions for a specific case.
3. **Input:** [getPatientSessions.input.json](./tool-schemas/getPatientSessions.input.json) — **`patient_id` + `case_id` required** (V1; no cross-case list).
4. **Auth:** Own patient; case belongs to patient + therapist; then `listForCase`.
5. **Success:**
```json
{
  "case_id": 7,
  "sessions": [
    { "id": 55, "date": "2026-07-28", "pain_level_before": 6, "pain_level_after": 4 }
  ]
}
```
6. **Empty:** `{ "case_id": 7, "sessions": [] }`
7. **Forbidden:** `{ "error": "not_found_or_forbidden" }`
8. **Golden:** Q: “Sessions for this case” → `{ "patient_id": 42, "case_id": 7, "limit": 10 }`.

## `getLastSession`

1. **Name:** `getLastSession`
2. **When:** Therapist asks what happened in the last session.
3. **Input:** [getLastSession.input.json](./tool-schemas/getLastSession.input.json) — patient identity; optional `case_id`
4. **Auth:** Owned patient/case.
5. **Success:**
```json
{
  "session_id": 55,
  "case_id": 7,
  "date": "2026-07-28",
  "pain_level_before": 6,
  "pain_level_after": 4,
  "progression_evaluation": "Improved ROM",
  "notes": "Tolerated well",
  "exercises_count": 4
}
```
6. **Not found (no sessions):** `{ "error": "not_found_or_forbidden" }` *or* `{ "session": null }` — **freeze:** use `{ "session": null }` when patient/case authorized but no sessions.
7. **Forbidden:** `{ "error": "not_found_or_forbidden" }`
8. **Golden:** Q: “What happened last session?” → `{ "patient_id": 42, "case_id": 7 }`.  
   **Needs:** `GetLastSessionForCaseAction`.

## `getSessionSummary`

1. **Name:** `getSessionSummary`
2. **When:** Therapist asks for details of a specific session.
3. **Input:** [getSessionSummary.input.json](./tool-schemas/getSessionSummary.input.json)
4. **Auth:** Session must belong to a case owned by the therapist (owned find Action).
5. **Success:** same detail shape as `getLastSession` success (without nesting).
6. **Not found / forbidden:** `{ "error": "not_found_or_forbidden" }`
7. **Forbidden:** same.
8. **Golden:** Q: “Details of session 55” → `{ "session_id": 55 }`.  
   **Needs:** `GetSessionSummaryForTherapistAction`.

---

# 4. Exercises

## `searchExercises`

1. **Name:** `searchExercises`
2. **When:** Therapist searches the exercise library (defaults + own customs).
3. **Input:** [searchExercises.input.json](./tool-schemas/searchExercises.input.json)
4. **Auth:** Physio; library scoped via `paginateForPhysioTherapist`.
5. **Success:**
```json
{
  "exercises": [
    { "id": 12, "name": "Straight leg raise", "body_area": "knee", "difficulty": "easy", "is_default": true }
  ]
}
```
6. **Empty:** `{ "exercises": [] }`
7. **Forbidden:** `{ "error": "not_found_or_forbidden" }`
8. **Golden:** Q: “Find knee exercises” → `{ "query": "knee", "body_area": "knee" }`.

## `getExercise`

1. **Name:** `getExercise`
2. **When:** Therapist wants details of one exercise they are allowed to view.
3. **Input:** [getExercise.input.json](./tool-schemas/getExercise.input.json)
4. **Auth:** `ExercisePolicy::view`.
5. **Success:**
```json
{
  "id": 12,
  "name": "Straight leg raise",
  "body_area": "knee",
  "difficulty": "easy",
  "description": "…",
  "is_default": true
}
```
6. **Not found / forbidden:** `{ "error": "not_found_or_forbidden" }`
7. **Forbidden:** same.
8. **Golden:** Q: “Tell me about exercise 12” → `{ "exercise_id": 12 }`.

## `getAssignedExercises`

1. **Name:** `getAssignedExercises`
2. **When:** Therapist asks what exercises were assigned for a session or case.
3. **Input:** [getAssignedExercises.input.json](./tool-schemas/getAssignedExercises.input.json) — **`session_id` or `case_id` required** (not patient-only).
4. **Auth:** Own session/case before listing session exercises.
5. **Success:**
```json
{
  "exercises": [
    { "session_id": 55, "exercise_id": 12, "name": "Straight leg raise", "sets": 3, "reps": 10 }
  ]
}
```
6. **Empty:** `{ "exercises": [] }`
7. **Forbidden:** `{ "error": "not_found_or_forbidden" }`
8. **Golden:** Q: “What did we assign in session 55?” → `{ "session_id": 55 }`.

---

# 5. Reports / progress

## `getProgressSummary`

1. **Name:** `getProgressSummary`
2. **When:** Therapist asks how a case is progressing (structured facts, not PDF).
3. **Input:** [getProgressSummary.input.json](./tool-schemas/getProgressSummary.input.json)
4. **Auth:** Case owned by therapist.
5. **Success:**
```json
{
  "case_id": 7,
  "title": "Left knee ACL",
  "status": "active",
  "sessions_count": 8,
  "pain_trend": { "first_before": 7, "latest_before": 4, "latest_after": 3 },
  "discharge_summary": null
}
```
6. **Not found / forbidden:** `{ "error": "not_found_or_forbidden" }`
7. **Forbidden:** same.
8. **Golden:** Q: “How is the knee case going?” → `{ "case_id": 7 }`.  
   **Needs:** `GetCaseProgressSummaryAction`.

---

# 6. Statistics

## `patientCount`

1. **Name:** `patientCount`
2. **When:** Therapist asks how many patients (caseload / active / inactive).
3. **Input:** [patientCount.input.json](./tool-schemas/patientCount.input.json)
4. **Auth:** Counts for authenticated therapist only.
5. **Success:** `{ "count": 37, "status": "active" }`
6. **Empty:** `{ "count": 0, "status": "active" }`
7. **Forbidden:** `{ "error": "not_found_or_forbidden" }`
8. **Golden:** Q: “How many active patients?” → `{ "status": "active" }` → `{ "count": 37, "status": "active" }`.

## `appointmentCount`

1. **Name:** `appointmentCount`
2. **When:** Therapist asks how many appointments in a period.
3. **Input:** [appointmentCount.input.json](./tool-schemas/appointmentCount.input.json)
4. **Auth:** Therapist-scoped count.
5. **Success:** `{ "count": 48, "start_date": "2026-08-01", "end_date": "2026-08-31", "status": null }`
6. **Empty:** `{ "count": 0, … }`
7. **Forbidden:** `{ "error": "not_found_or_forbidden" }`
8. **Golden:** Q: “Appointments this month?” → `{ "start_date": "2026-08-01", "end_date": "2026-08-31" }`.

## `attendanceRate`

1. **Name:** `attendanceRate`
2. **When:** Therapist asks attendance / show-up rate for a period.
3. **Input:** [attendanceRate.input.json](./tool-schemas/attendanceRate.input.json)
4. **Auth:** Therapist-scoped analytics derivation.
5. **Success:**
```json
{ "rate": 0.86, "attended": 43, "total": 50, "start_date": "2026-08-01", "end_date": "2026-08-31" }
```
Definition (freeze): `attended` = completed; `total` = completed + missed (+ cancelled excluded unless product changes later).
6. **Empty period:** `{ "rate": null, "attended": 0, "total": 0, … }`
7. **Forbidden:** `{ "error": "not_found_or_forbidden" }`
8. **Golden:** Q: “Attendance rate this month?” → date range above.  
   **Needs:** `ComputeAttendanceRateAction`.

## `commonBodyAreas`

1. **Name:** `commonBodyAreas`
2. **When:** Therapist asks which body areas / injury sites are most common in their practice (replaces cut `commonDiagnoses`).
3. **Input:** [commonBodyAreas.input.json](./tool-schemas/commonBodyAreas.input.json)
4. **Auth:** `IAnalyticsService::getBodyAreas` with therapist filter.
5. **Success:**
```json
{
  "body_areas": [
    { "body_area": "knee", "count": 14 },
    { "body_area": "shoulder", "count": 9 }
  ],
  "start_date": "2026-08-01",
  "end_date": "2026-08-02"
}
```
6. **Empty:** `{ "body_areas": [], … }`
7. **Forbidden:** `{ "error": "not_found_or_forbidden" }`
8. **Golden:** Q: “Most common body areas?” → `{ "limit": 10 }`.

---

## Exit criteria

- [x] Every kept tool has B1 fields + golden example  
- [x] Input JSON Schema per tool under `tool-schemas/`  
- [x] Cuts documented (`getPatientReport`, `commonDiagnoses`)  
- [x] ID + error + limit rules frozen  

**Next:** Phase C (security / redaction) then implement tools against these contracts.
