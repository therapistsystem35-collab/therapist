# Database Capability — Preparation & Implementation Plan

> **Capability:** Database Assistant  
> **Status:** Ready to implement  
> **Depends on:** Architecture Decision (`the mian goal lock.md`) · Collecting Plan Phase 2 (`The general plan of collecting.md`)  
> **Scope:** V1 is **read-only**. No create / update / delete through AI.

---

## 0. How this capability fits your chatbot logic

Your Therapist Copilot is a **domain copilot**, not ChatGPT.

```text
Therapist message
      │
      ▼
AI Orchestrator  →  picks capability = "database"
      │
      ▼
Database Capability
      │
      ▼
OpenAI tool calling  →  only predefined Laravel tools
      │
      ▼
Each tool: validate → authorize → Domain Service/Action → JSON
      │
      ▼
Model formats a short answer from tool JSON (never invents data)
```

**Hard rules you already locked (do not break while preparing):**

| Rule | Meaning for prep |
|------|------------------|
| No SQL generation | Tools call Services/Actions/Repositories only |
| No schema to the LLM | Tool descriptions talk in **business language** (patient, case, session) |
| Auth inside every tool | Therapist sees only **their** patients / appointments / sessions |
| Structured JSON out | Model answers from facts, not free DB access |
| V1 non-goal: mutations | Tools are **get / search / count / summarize** only |
| Capability independence | Database work must not depend on UI Help or Medical Knowledge |

**Already in the product today:** Livewire chat widget + AI add-on gate (`AiAssistantWidget`, `config/ai-assistant.php`).  
**Not built yet:** Orchestrator, Database capability, tool layer under `app/AI/`.

This document is only for **Database capability prep + build**. Orchestrator can stay a stub that always routes `database` until Phase 1 of the collecting plan is done.

---

## Phase A — Inventory what the product already has

Goal: know exactly which domain services/data you can wrap as tools **before** inventing new queries.

### A1. Map domains → likely tools

| Tool group (from collecting plan) | Primary domains / services to inspect | Notes |
|-----------------------------------|----------------------------------------|-------|
| Patients | `PatientService`, `PatientSearchService`, Injury/case services | Ownership = therapist’s patients |
| Appointments | `AppointmentService` (+ calendars) | Status, date filters, missed visits |
| Sessions | `SessionService`, `SessionExerciseService` | Per case / per patient |
| Exercises | Exercise services, session exercise assignment | Library + assigned |
| Reports | Export / case report / progress where it already exists | Prefer summaries over PDF blobs |
| Statistics | Analytics / dashboard counters if any; else thin aggregates | Counts, rates — therapist-scoped |

### A2. Tasks

- [ ] **A2.1** List public methods on the services above that already answer: search, get by id, list by date, summary fields.
- [ ] **A2.2** Note gaps (e.g. “attendance rate” or “missed appointments this week” with no ready service) — mark as **new Action** later, not as raw SQL in a tool.
- [ ] **A2.3** Confirm ownership rules already used in Policies (Patient, Injury, Appointment, Session) — tools must reuse the same rules.
- [ ] **A2.4** Write a short inventory table in this folder later if useful: `tool → existing service method → gap?`.

**Exit criteria:** You can point each planned tool at either an existing service method or a named gap Action.

---

## Phase B — Freeze the V1 tool catalog (contracts first)

Goal: finalize **names, inputs, outputs, and example questions** so the LLM and Laravel agree before coding.

### B1. Tool design checklist (every tool)

Each tool must define:

1. **Name** (camelCase business verb)  
2. **When the orchestrator/model should call it** (1–2 sentences)  
3. **Input schema** (typed; nullables explicit)  
4. **Auth rule** (one line)  
5. **Success JSON shape**  
6. **Empty / not-found JSON shape**  
7. **Forbidden / unauthorized behavior** (generic message, no leakage)

### B2. V1 tool catalog (implement in this order)

#### Patients

| Tool | Typical user ask | Inputs (draft) | Returns (draft) |
|------|------------------|----------------|-----------------|
| `searchPatients` | “Find patients named Ahmed” | `query: string`, optional `status`, `limit` | `{ patients: [{ id, name, file_no, status }] }` |
| `getPatient` | “Open patient details for …” | `patient_id` **or** `file_no` | Core demographics + contact (therapist-safe fields only) |
| `getPatientSummary` | “Summarize this patient” | `patient_id` | Counts: cases, next appointment, last session date, active case titles |
| `getDiagnosis` | “What’s Ahmed’s diagnosis?” | `patient_id`, optional `case_id` | Diagnosis text(s) from open/selected case |
| `getTreatmentPlan` | “What’s the treatment plan?” | `patient_id`, optional `case_id` | Plan/notes fields you already store (document which columns) |

#### Appointments

| Tool | Typical user ask | Inputs (draft) | Returns (draft) |
|------|------------------|----------------|-----------------|
| `searchAppointments` | “Appointments for Sarah next week” | date range, optional `patient_id`, `status` | List of appointment rows |
| `getTodayAppointments` | “Who do I see today?” | none (uses therapist + today) | Today’s list |
| `getUpcomingAppointments` | “What’s coming up?” | optional `days` (default 7) | Upcoming list |
| `getMissedAppointments` *(recommended add)* | “Who missed this week?” | date range | Missed / no-show list |

#### Sessions

| Tool | Typical user ask | Inputs (draft) | Returns (draft) |
|------|------------------|----------------|-----------------|
| `getPatientSessions` | “Sessions for this case” | `patient_id`, optional `case_id`, `limit` | Session list |
| `getLastSession` | “What happened last session?” | `patient_id`, optional `case_id` | Last session summary |
| `getSessionSummary` | “Details of session X” | `session_id` | Date, pain, notes, exercises count |

#### Exercises

| Tool | Typical user ask | Inputs (draft) | Returns (draft) |
|------|------------------|----------------|-----------------|
| `searchExercises` | “Find knee exercises” | `query`, optional filters | Exercise cards |
| `getExercise` | “Tell me about this exercise” | `exercise_id` | Exercise fields |
| `getAssignedExercises` | “What did we assign?” | `patient_id` or `session_id` / `case_id` | Assigned list |

#### Reports / progress

| Tool | Typical user ask | Inputs (draft) | Returns (draft) |
|------|------------------|----------------|-----------------|
| `getPatientReport` | “Patient progress overview” | `patient_id`, optional `case_id` | Structured progress facts (not PDF bytes) |
| `getProgressSummary` | “How is the knee case going?” | `case_id` | Sessions count, pain trend if available, status |

#### Statistics

| Tool | Typical user ask | Inputs (draft) | Returns (draft) |
|------|------------------|----------------|-----------------|
| `patientCount` | “How many active patients?” | optional `status` | `{ count }` |
| `appointmentCount` | “Appointments this month?” | date range | `{ count }` |
| `attendanceRate` | “Attendance rate this month?” | date range | `{ rate, attended, total }` |
| `commonDiagnoses` | “Most common diagnoses?” | optional `limit` | Ranked list |

### B3. Tasks

- [ ] **B3.1** Confirm or cut tools that have no backing data (do not ship empty shells).
- [ ] **B3.2** Decide ID strategy for tools: internal numeric id vs file_no vs encrypted id — **prefer therapist-facing identifiers** (`file_no`, name search) and resolve to internal ids only inside the tool.
- [ ] **B3.3** Write OpenAPI-style JSON Schema (or PHP array schema) for each tool input in one place (e.g. `app/AI/Tools/schemas/`).
- [ ] **B3.4** Write one golden Q→tool→JSON example per tool (for tests + prompt examples).

**Exit criteria:** Catalog is frozen for V1; every tool has schema + example.

---

## Phase C — Security, tenancy, and redaction contracts

Goal: make “LLM is never trusted for auth” concrete.

### C1. Auth contract (mandatory per tool)

```text
1. Resolve auth()->user() (must be active physio)
2. Resolve target entities
3. Authorize via Policy (or equivalent ownership check)
4. If fail → return { "error": "not_found_or_forbidden" }  // no existence leak
5. If ok → return data
```

### C2. Data redaction

Decide **before coding** which fields never leave a tool:

- [ ] Passwords / tokens / portal activation secrets  
- [ ] Other therapists’ notes on shared patients (if multi-therapist rules apply)  
- [ ] Raw storage paths / signed URLs unless needed  
- [ ] Full audit internals  

Prefer a single `ToolPayloadRedactor` (or reuse `LogRedactor` patterns) for outbound tool JSON.

### C3. Rate / abuse (prep, light V1)

- [ ] Cap tools per chat turn (e.g. max N tool calls)  
- [ ] Cap list `limit` (e.g. max 20)  
- [ ] Log tool name + therapist id + success/fail (no PHI in logs if possible)

### C4. Tasks

- [ ] **C4.1** Document Policy class per entity used by tools.  
- [ ] **C4.2** Define the single unauthorized JSON shape.  
- [ ] **C4.3** Define PHI logging rules for tool invocations.

**Exit criteria:** Security checklist signed off; no tool ships without authorize step.

---

## Phase D — Runtime flow (Database capability only)

Goal: define the exact request/response flow you will code.

### D1. Happy path

```text
1. Chat UI sends: { message, conversation_id?, page_context? }
2. Backend loads therapist auth + optional page context (e.g. current patient id from marker)
3. Database Capability builds OpenAI request:
     - system: role + rules + tool list
     - user message (+ short context)
4. Model may call one or more tools
5. Laravel executes tools → JSON
6. Model produces final natural-language answer grounded in tool results
7. Persist assistant message; return to Livewire widget
```

### D2. Page context (high value, prepare early)

Your widget already has a page marker (`data-ai-assistant-page`). Extend the idea for Database:

| Context field | Why |
|---------------|-----|
| `patient_id` (when on profile/case) | Avoids “which Ahmed?” when already viewing a patient |
| `case_id` (when on case detail) | Scopes diagnosis / sessions / plan |
| `session_id` (when on session panel) | Scopes `getSessionSummary` |

Rules:

- Context is a **hint**, not authority — tools still authorize.  
- If context present, tool args may default from it when the user says “this patient”.

### D3. Multi-tool turns

Allow chained tools (e.g. `searchPatients` → `getDiagnosis`) but:

- [ ] Cap chain length  
- [ ] Prefer resolving patient once, then fetching details  

### D4. Failure modes

| Case | User-facing behavior |
|------|----------------------|
| Tool unauthorized | “I couldn’t find that in your records.” |
| Ambiguous name (many matches) | Ask clarifying question listing top matches from `searchPatients` |
| Tool exception | Generic error; log server-side |
| Model tries mutation | System prompt + no mutation tools → refuse |

### D5. Tasks

- [ ] **D5.1** Spec Livewire → backend DTO for chat send.  
- [ ] **D5.2** Spec page-context payload from widget marker.  
- [ ] **D5.3** Spec conversation storage (messages table vs session) — minimal V1.  
- [ ] **D5.4** Spec OpenAI Responses API tool round-trip loop (max iterations).

**Exit criteria:** Sequence diagram above is implementable without ambiguity.

---

## Phase E — Folder & class layout (implement against this)

Align with collecting plan; keep DDD boundaries (tools thin → Actions/Services).

```text
app/AI/
├── Orchestrator/                 # stub ok for Database-first spike
│   └── CapabilityRouter.php
├── Capabilities/
│   └── Database/
│       ├── DatabaseCapability.php      # builds prompt + runs tool loop
│       ├── DatabaseSystemPrompt.php
│       └── ToolRegistry.php            # registers schemas + handlers
├── Tools/
│   ├── Contracts/
│   │   └── AiTool.php                  # name(), schema(), execute(DTO): array
│   ├── Patients/
│   │   ├── SearchPatientsTool.php
│   │   ├── GetPatientTool.php
│   │   ├── GetPatientSummaryTool.php
│   │   ├── GetDiagnosisTool.php
│   │   └── GetTreatmentPlanTool.php
│   ├── Appointments/
│   ├── Sessions/
│   ├── Exercises/
│   ├── Reports/
│   └── Statistics/
├── Support/
│   ├── ToolAuth.php
│   ├── ToolJson.php
│   └── PageContext.php
└── DTOs/
    ├── ChatTurnData.php
    └── ToolCallData.php
```

### E1. Tasks

- [ ] **E1.1** Create folder skeleton + `AiTool` interface.  
- [ ] **E1.2** Implement `ToolRegistry` (name → tool).  
- [ ] **E1.3** Implement OpenAI client wrapper (config keys, timeout, model name).  
- [ ] **E1.4** Wire one vertical slice end-to-end: `patientCount` only (prove auth + JSON + chat answer).

**Exit criteria:** One tool works live through the widget.

---

## Phase F — Implementation order (build slices)

Do **not** implement all tools at once. Ship vertical slices.

### Slice 1 — Stats (fastest)

1. `patientCount`  
2. `appointmentCount`  
3. `getTodayAppointments`  

### Slice 2 — Patient lookup

4. `searchPatients`  
5. `getPatient`  
6. `getPatientSummary`  

### Slice 3 — Clinical read

7. `getDiagnosis`  
8. `getLastSession` / `getPatientSessions`  
9. `getTreatmentPlan`  

### Slice 4 — Schedule depth

10. `searchAppointments` / `getUpcomingAppointments`  
11. `getMissedAppointments`  
12. `attendanceRate`  

### Slice 5 — Exercises & progress

13. Exercise tools  
14. Progress / report summary tools  
15. `commonDiagnoses`  

### F1. Per-tool coding checklist

For each tool:

- [ ] PHP class implementing `AiTool`  
- [ ] Input validation (`Validator` or Form Request rules)  
- [ ] Policy / ownership  
- [ ] Call existing Service/Action (or new Action if gap)  
- [ ] Return JSON array (no Eloquent models)  
- [ ] Unit test: authorized happy path  
- [ ] Unit test: other therapist’s patient → forbidden shape  
- [ ] Feature test: chat turn invokes tool (can mock OpenAI)

---

## Phase G — Prompts & model behavior (Database-only)

### G1. System prompt must include

- Role: Therapist Management System database assistant  
- Only use tools; never invent patients, dates, or numbers  
- If tools return empty → say you found no matching records  
- If ambiguous → ask a clarifying question  
- Refuse mutations and out-of-scope topics (or defer to Reject capability later)  
- Prefer concise clinical/admin answers  

### G2. Tool descriptions

Write descriptions for the model in **therapist language**, e.g.:

> `searchPatients`: Find patients belonging to the current therapist by name or file number.

Never: “Query the patients table where therapist_id = …”

### G3. Tasks

- [ ] **G3.1** Draft `DatabaseSystemPrompt` (versioned string).  
- [ ] **G3.2** Review tool descriptions for schema leakage.  
- [ ] **G3.3** Add 5–10 few-shot style examples (user → tool choice) in tests or prompt appendix.

---

## Phase H — Testing & acceptance

### H1. Unit

- Tool auth matrix (owner / non-owner / inactive patient)  
- Input validation  
- Redaction (no unexpected keys)

### H2. Feature

- Widget send → capability → tool → answer (OpenAI mocked)  
- Page context: on patient profile, “what’s the diagnosis?” uses context patient  

### H3. Manual acceptance scripts

| # | Ask | Expect |
|---|-----|--------|
| 1 | How many active patients do I have? | Calls `patientCount`; number matches UI |
| 2 | Find patient Ahmed | `searchPatients`; list or clarify |
| 3 | What’s the diagnosis for file P-0001? | `getDiagnosis`; matches case |
| 4 | Who do I see today? | `getTodayAppointments` |
| 5 | Delete patient X | Refuse (no tool / prompt) |
| 6 | Other therapist’s patient id | Forbidden / not found |
| 7 | What’s the weather? | Reject (or refuse) — out of Database scope |

### H4. Tasks

- [ ] **H4.1** Pest tests for Slice 1–2 before expanding catalog.  
- [ ] **H4.2** Run manual script on staging with real therapist account.

**Exit criteria:** Acceptance script passes for all shipped slices.

---

## Phase I — What to prepare *before* coding (checklist)

Do these first; they unblock everything else.

1. [ ] Finish Phase A inventory (services + policy map).  
2. [ ] Freeze V1 tool list (cut anything without data).  
3. [ ] Decide identifiers (`file_no` / search vs internal id).  
4. [ ] Define unauthorized JSON + redaction list.  
5. [ ] Define page-context fields from the Livewire widget.  
6. [ ] Add OpenAI config (`model`, API key, timeouts) under `config/ai-assistant.php` (or sibling).  
7. [ ] Create `app/AI/` skeleton + `AiTool` + registry.  
8. [ ] Ship Slice 1 (`patientCount`) end-to-end.  
9. [ ] Only then expand tool groups.

---

## Out of scope for this prep doc

- UI Help metadata files  
- Medical knowledge base  
- Orchestrator sophistication beyond “route to database”  
- RAG / embeddings  
- AI-driven writes or workflow automation  

Those stay in the collecting plan Phases 1 / 3 / 4 / 5.

---

## Success definition (Database capability V1)

The therapist can ask natural-language questions about **their** patients, appointments, sessions, exercises, and simple stats; the system answers only via **authorized business tools** returning JSON; the model never sees the schema or generates SQL; mutations and off-topic asks are refused.
