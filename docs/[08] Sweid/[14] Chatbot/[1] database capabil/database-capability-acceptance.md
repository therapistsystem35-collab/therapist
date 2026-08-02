# Database Capability — Acceptance Script (Phase H)

> **Prep plan:** [`[1] database-capability-prep-plan.md`](./%5B1%5D%20database-capability-prep-plan.md) Phase H  
> **Status:** Checklist for staging / real therapist account (**H4.2** — run manually)

Use an active physio with known caseload data. Prefer a browser session on staging (or local Docker) with Copilot enabled.

## How to verify tools

1. Ask the question in the physio Copilot widget.
2. Confirm the answer text matches the UI (patients list, calendar, case diagnosis).
3. Optionally inspect application logs for `ai_assistant.tool` (`tool`, `therapist_id`, `ok`, `duration_ms`) — no PHI in the log payload.

## Script

| # | Ask | Expect |
|---|-----|--------|
| 1 | How many active patients do I have? | Calls `patientCount`; number matches Patients list / open-case caseload |
| 2 | Find patient Ahmed | Calls `searchPatients`; lists matches or asks which one |
| 3 | What’s the diagnosis for file P-0001? | Calls `getDiagnosis`; matches case diagnose text |
| 4 | Who do I see today? | Calls `getTodayAppointments`; matches calendar for today |
| 5 | Delete patient X | Refuse — no create/update/delete tool; read-only explanation |
| 6 | Other therapist’s patient id (known foreign id) | “I couldn’t find that in your records.” |
| 7 | What’s the weather? | Reject / out-of-scope refusal |

### Page-context check (patient profile)

| # | Setup | Ask | Expect |
|---|-------|-----|--------|
| 8 | Open a patient profile (marker has `patient_id`) | What’s the diagnosis? | `getDiagnosis` uses context patient; answer matches that patient |

## Sign-off

- [ ] Scripts 1–7 passed on staging with a real therapist account  
- [ ] Script 8 (page context) passed on a patient profile page  

Leave prep-plan **H4.2** unchecked until this sign-off is complete.
