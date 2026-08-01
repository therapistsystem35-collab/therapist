# Therapist Copilot - Implementation Plan (V1)

> **Status:** Planned
> **Version:** 1.0

---

# Phase 1 - AI Orchestrator

## Goal

Route every user request to the correct capability.

## Responsibilities

* Detect user intent
* Select the appropriate capability
* Pass the request to that capability
* Return the final response

## Supported Capabilities

* Database
* UI Help
* Medical Knowledge
* Reject

## Output

```json
{
  "capability": "database",
  "confidence": 0.98
}
```

---

# Phase 2 - Database Capability

## Goal

Answer questions using application data through predefined business tools.

## Rules

* Never generate SQL.
* Never expose database schema to the LLM.
* Every tool performs authorization.
* Every tool returns structured JSON.

---

## Tool Design Principle

Tools are designed around **business operations**, not database tables.

### ❌ Bad

* getPatientsTable()
* queryAppointments()

### ✅ Good

* getPatientSummary()
* searchPatients()
* getDiagnosis()
* getTreatmentPlan()

---

## Tool Groups

### Patients

* searchPatients()
* getPatient()
* getPatientSummary()
* getDiagnosis()
* getTreatmentPlan()

---

### Appointments

* searchAppointments()
* getTodayAppointments()
* getUpcomingAppointments()

---

### Sessions

* getPatientSessions()
* getLastSession()
* getSessionSummary()

---

### Exercises

* searchExercises()
* getExercise()
* getAssignedExercises()

---

### Reports

* getPatientReport()
* getProgressSummary()

---

### Statistics

* patientCount()
* appointmentCount()
* attendanceRate()
* commonDiagnoses()

---

## Tool Standards

Every tool must:

* Validate inputs
* Authorize the current user
* Call Laravel Services / Actions
* Return JSON
* Never contain presentation logic

---

# Phase 3 - UI Help Capability

## Goal

Help therapists navigate and use the application.

---

## Strategy

Store structured application metadata instead of using RAG.

---

## Metadata Structure

Each feature should include:

* Feature name
* Description
* Keywords
* Page
* Route
* Step-by-step instructions

Example:

```yaml
feature: Create Case

page: Patient Details

route: /patients/{id}

keywords:
  - case
  - injury
  - diagnosis

steps:
  - Open Patients
  - Select the patient
  - Scroll to Injury Cases
  - Click Add Case
```

---

## Tool

```text
searchUiHelp(query)
```

---

## Metadata Priority

Prepare metadata for user actions, not pages.

### Patients

* View Patient
* Edit Patient
* Create Case
* Upload Report
* Add Session

### Appointments

* Create Appointment
* Edit Appointment
* Cancel Appointment

### Reports

* Generate Report
* Export PDF

---

# Phase 4 - Medical Knowledge Capability

## Goal

Answer limited medical questions related to supported clinic knowledge.

---

## Version 1

Use a curated knowledge base.

Examples:

* Conditions
* Exercises
* Treatments
* Clinic protocols

---

## Tool

```text
searchMedicalKnowledge(query)
```

---

## Future

If the knowledge base becomes large enough, migrate this capability to RAG.

---

# Phase 5 - Reject Capability

## Goal

Reject requests outside the supported scope.

Examples:

* General knowledge
* Programming
* Politics
* Weather
* Entertainment
* Finance

The assistant should politely explain that it only supports Therapist Management System tasks.

---

# Suggested Folder Structure

```text
app/
└── AI/
    ├── Orchestrator/
    │
    ├── Capabilities/
    │   ├── Database/
    │   ├── UiHelp/
    │   ├── Medical/
    │   └── Reject/
    │
    ├── Tools/
    │   ├── Patients/
    │   ├── Appointments/
    │   ├── Sessions/
    │   ├── Exercises/
    │   ├── Reports/
    │   └── Statistics/
    │
    └── Metadata/
        ├── ui-help/
        └── medical/
```

---

# Development Order

## Phase 1

* AI Orchestrator

---

## Phase 2

* Database capability
* Business tools
* Authorization
* JSON responses

---

## Phase 3

* UI metadata
* UI Help tool

---

## Phase 4

* Curated medical knowledge
* Medical search tool

---

## Phase 5

* Reject capability
* Prompt refinement
* End-to-end testing

---

# Guiding Principles

* Keep the assistant domain-specific.
* Prefer business tools over generic database access.
* Prefer structured metadata over RAG whenever possible.
* Keep every capability independent.
* Add complexity only when a real product need justifies it.
