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

- [x] **A2.1** List public methods on the services above that already answer: search, get by id, list by date, summary fields.
- [x] **A2.2** Note gaps (e.g. “attendance rate” or “missed appointments this week” with no ready service) — mark as **new Action** later, not as raw SQL in a tool.
- [x] **A2.3** Confirm ownership rules already used in Policies (Patient, Injury, Appointment, Session) — tools must reuse the same rules.
- [x] **A2.4** Write a short inventory table in this folder later if useful: `tool → existing service method → gap?`.

**Inventory:** [`database-capability-inventory.md`](./database-capability-inventory.md) (ownership map + tool → method → gap + named gap Actions).

**Exit criteria:** You can point each planned tool at either an existing service method or a named gap Action. ✅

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

> **Frozen:** full contracts (B1 checklist + golden examples) live in  
> [`v1-tool-catalog.md`](./v1-tool-catalog.md)  
> Input schemas: [`tool-schemas/`](./tool-schemas/)

**Final V1 ship list (20):**

| Group | Tools |
|-------|--------|
| Patients | `searchPatients`, `getPatient`, `getPatientSummary`, `getDiagnosis`, `getTreatmentPlan` |
| Appointments | `searchAppointments`, `getTodayAppointments`, `getUpcomingAppointments`, `getMissedAppointments` |
| Sessions | `getPatientSessions`, `getLastSession`, `getSessionSummary` |
| Exercises | `searchExercises`, `getExercise`, `getAssignedExercises` |
| Reports | `getProgressSummary` |
| Statistics | `patientCount`, `appointmentCount`, `attendanceRate`, `commonBodyAreas` |

**Cut from draft:** `getPatientReport`, `commonDiagnoses` (replaced by `commonBodyAreas`).

### B3. Tasks

- [x] **B3.1** Confirm or cut tools that have no backing data (do not ship empty shells).
- [x] **B3.2** Decide ID strategy for tools: internal numeric id vs file_no vs encrypted id — **prefer therapist-facing identifiers** (`file_no`, name search) and resolve to internal ids only inside the tool.
- [x] **B3.3** Write OpenAPI-style JSON Schema (or PHP array schema) for each tool input in one place — [`tool-schemas/`](./tool-schemas/) (docs contracts; PHP mirrors when coding under `app/Domains/AiAssistant/Tools/`).
- [x] **B3.4** Write one golden Q→tool→JSON example per tool (for tests + prompt examples) — in [`v1-tool-catalog.md`](./v1-tool-catalog.md).

**Exit criteria:** Catalog is frozen for V1; every tool has schema + example. ✅

---

## Phase C — Security, tenancy, and redaction contracts

Goal: make “LLM is never trusted for auth” concrete.

> **Frozen:** [`database-capability-security.md`](./database-capability-security.md)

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

- [x] Passwords / tokens / portal activation secrets  
- [x] Other therapists’ notes on shared patients (if multi-therapist rules apply)  
- [x] Raw storage paths / signed URLs unless needed  
- [x] Full audit internals  

Prefer a single `ToolPayloadRedactor` (or reuse `LogRedactor` patterns) for outbound tool JSON — named in security doc; implement when tools land.

### C3. Rate / abuse (prep, light V1)

- [x] Cap tools per chat turn — **max 5**  
- [x] Cap list `limit` — default 10, **max 20**  
- [x] Log tool name + therapist id + success/fail (no PHI) — event `ai_assistant.tool`

### C4. Tasks

- [x] **C4.1** Document Policy class per entity used by tools.  
- [x] **C4.2** Define the single unauthorized JSON shape.  
- [x] **C4.3** Define PHI logging rules for tool invocations.

**Exit criteria:** Security checklist signed off; no tool ships without authorize step. ✅

---

## Phase D — Runtime flow (Database capability only)

Goal: define the exact request/response flow you will code.

> **Frozen:** [`database-capability-runtime-flow.md`](./database-capability-runtime-flow.md)  
> **Provider note:** Tool loop uses **Gemini Interactions** in this codebase (not OpenAI).

### D1. Happy path

```text
1. Chat UI sends: { message, history?, page_context? }  // no conversation_id in V1
2. Backend loads therapist auth + optional page context (hint only)
3. Database Capability builds Gemini request:
     - system: role + rules + tool list
     - user message (+ short context) + history window
4. Model may call one or more tools
5. Laravel executes tools → JSON (max 5 tool calls / max 3 round-trips)
6. Model produces final natural-language answer grounded in tool results
7. Return assistant text to Livewire widget ($messages in memory)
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

- [x] Cap chain length — **max 5 tool executions**, **max 3 model round-trips**  
- [x] Prefer resolving patient once, then fetching details  

### D4. Failure modes

| Case | User-facing behavior |
|------|----------------------|
| Tool unauthorized | “I couldn’t find that in your records.” |
| Ambiguous name (many matches) | Ask clarifying question listing top matches from `searchPatients` |
| Tool exception | Generic error; log server-side |
| Model tries mutation | System prompt + no mutation tools → refuse |

### D5. Tasks

- [x] **D5.1** Spec Livewire → backend DTO for chat send.  
- [x] **D5.2** Spec page-context payload from widget marker.  
- [x] **D5.3** Spec conversation storage (messages table vs session) — minimal V1 = Livewire `$messages` only.  
- [x] **D5.4** Spec tool round-trip loop (max iterations) — Gemini Interactions; see runtime-flow doc.

**Exit criteria:** Sequence diagram above is implementable without ambiguity. ✅

---

## Phase E — Folder & class layout (implement against this)

Align with collecting plan; keep DDD boundaries (tools thin → Actions/Services).

> **Implemented under** `app/Domains/AiAssistant/` (not `app/AI/`).

```text
app/Domains/AiAssistant/
├── Orchestrator/AiOrchestrator.php
├── Capabilities/
│   ├── Database/
│   │   ├── DatabaseCapability.php       # tool loop
│   │   ├── DatabaseSystemPrompt.php
│   │   └── DatabaseToolRegistry.php
│   ├── UiHelpCapability.php
│   ├── MedicalCapability.php
│   └── RejectCapability.php
├── Interface/Tools/IAiTool.php
├── Tools/
│   ├── Patients/ … Appointments/ Sessions/ Exercises/ Reports/
│   └── Statistics/… Appointments/ Patients/ Sessions/  # Slices 1–3
├── Support/
│   ├── GeminiInteractionsClient.php     # router + tool turns
│   ├── ToolAuth.php
│   ├── ToolPayloadRedactor.php
│   └── CopilotPageContext.php
└── DTO/
    ├── CopilotTurnData.php
    ├── CopilotPageContextData.php
    ├── ToolCallData.php
    ├── ToolExecutionContext.php
    └── GeminiToolTurnResult.php
```

### E1. Tasks

- [x] **E1.1** Create folder skeleton + `IAiTool` interface.  
- [x] **E1.2** Implement `DatabaseToolRegistry` (name → tool).  
- [x] **E1.3** Extend Gemini Interactions client for tool round-trips (not OpenAI).  
- [x] **E1.4** Wire one vertical slice end-to-end: `patientCount` only (prove auth + JSON + chat answer).

**Exit criteria:** One tool works live through the widget. ✅

---

## Phase F — Implementation order (build slices)

Do **not** implement all tools at once. Ship vertical slices.

### Slice 1 — Stats (fastest) ✅

1. [x] `patientCount`  
2. [x] `appointmentCount`  
3. [x] `getTodayAppointments`  

### Slice 2 — Patient lookup ✅

4. [x] `searchPatients`  
5. [x] `getPatient`  
6. [x] `getPatientSummary` (+ `GetPatientSummaryAction`)  

### Slice 3 — Clinical read ✅

7. [x] `getDiagnosis`  
8. [x] `getLastSession` / `getPatientSessions` (+ `GetLastSessionForCaseAction`)  
9. [x] `getTreatmentPlan`  

### Slice 4 — Schedule depth ✅

10. [x] `searchAppointments` / `getUpcomingAppointments`  
11. [x] `getMissedAppointments`  
12. [x] `attendanceRate` (+ `ComputeAttendanceRateAction`)  

### Slice 5 — Exercises & progress ✅

13. [x] Exercise tools (`searchExercises`, `getExercise`, `getAssignedExercises`)  
14. [x] Progress / report summary tools (`getProgressSummary`, `getSessionSummary`)  
15. [x] `commonBodyAreas`  

### F1. Per-tool coding checklist

For each shipped tool (Slices 1–5):

- [x] PHP class implementing `IAiTool`  
- [x] Input validation (arg guards + schema)  
- [x] Policy / ownership (`ToolAuth` + `ResolveOwnedPatient` / `ResolveOwnedCase` / `ExercisePolicy`)  
- [x] Call existing Service/Action (or new Action if gap)  
- [x] Return JSON array (no Eloquent models)  
- [x] Unit test: authorized happy path  
- [x] Unit test: other therapist’s patient → forbidden shape  
- [x] Feature test: chat turn invokes tool (mock Gemini; `patientCount`, `appointmentCount`, `attendanceRate`)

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

- [x] **G3.1** Draft `DatabaseSystemPrompt` (versioned string).  
- [x] **G3.2** Review tool descriptions for schema leakage.  
- [x] **G3.3** Add 5–10 few-shot style examples (user → tool choice) in tests or prompt appendix.

---

## Phase H — Testing & acceptance

### H1. Unit ✅

- Tool auth matrix (owner / non-owner / inactive physio) — Pest  
- Input validation — Pest  
- Redaction (no unexpected keys) — Pest (`ToolPayloadRedactorTest`)

### H2. Feature ✅

- Widget send → capability → tool → answer (Gemini mocked)  
- Page context: on patient profile, “what’s the diagnosis?” uses context patient (marker → widget → inject)

### H3. Manual acceptance scripts

See [`database-capability-acceptance.md`](./database-capability-acceptance.md).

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

- [x] **H4.1** Pest tests for Slice 1–5 before expanding catalog.  
- [ ] **H4.2** Run manual script on staging with real therapist account — checklist: [`database-capability-acceptance.md`](./database-capability-acceptance.md).

**Exit criteria:** Acceptance script passes for all shipped slices (automated H1/H2 green; H4.2 human).

---

## Phase I — What to prepare *before* coding (checklist)

Do these first; they unblock everything else.

1. [x] Finish Phase A inventory (services + policy map) — see [`database-capability-inventory.md`](./database-capability-inventory.md).  
2. [x] Freeze V1 tool list (cut anything without data) — see [`v1-tool-catalog.md`](./v1-tool-catalog.md).  
3. [x] Decide identifiers (`file_no` / search vs internal id) — frozen in catalog: `patient_id` **or** `file_no`; name → `searchPatients`; resolve ownership inside tools (see B3.2).  
4. [x] Define unauthorized JSON + redaction list — see [`database-capability-security.md`](./database-capability-security.md).  
5. [x] Define page-context fields from the Livewire widget — see [`database-capability-runtime-flow.md`](./database-capability-runtime-flow.md) (wired in widget + marker).  
6. [x] Add Gemini config (`model`, API key, timeouts) under [`config/ai-assistant.php`](../../../../config/ai-assistant.php).  
7. [x] Create AiAssistant tool skeleton + `IAiTool` + registry (under `app/Domains/AiAssistant/`, not `app/AI/`).  
8. [x] Ship Slice 1 (`patientCount`) end-to-end.  
9. [x] Ship Slices 2–3 (patient lookup + clinical read).  
10. [x] Ship Slices 4–5 (schedule depth + exercises/progress). Phases G–H automated work done; staging sign-off remains H4.2.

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
