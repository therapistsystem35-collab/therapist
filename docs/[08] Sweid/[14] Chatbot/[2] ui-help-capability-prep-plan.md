# UI Help Capability — Preparation & Implementation Plan

> **Capability:** UI Assistant  
> **Status:** Ready to implement  
> **Depends on:** Architecture Decision (`the mian goal lock.md`) · Collecting Plan Phase 3 (`The general plan of collecting.md`)  
> **Sibling plan:** `[1] database-capability-prep-plan.md`  
> **Scope:** V1 answers **how / where / steps** using structured feature metadata. No RAG. No screenshots OCR. No autonomous clicking.

---

## 0. How this capability fits your chatbot logic

Your Therapist Copilot is a **domain copilot**, not ChatGPT.

```text
Therapist message
      │
      ▼
AI Orchestrator  →  picks capability = "ui_help"
      │
      ▼
UI Help Capability
      │
      ▼
Tool: searchUiHelp(query)  [+ optional getUiHelpById]
      │
      ▼
Search structured metadata (YAML/JSON files) — not the database, not docs RAG
      │
      ▼
Return matching features as JSON (name, page, route, steps, keywords)
      │
      ▼
Model writes short navigation instructions from that JSON only
```

**Hard rules from your architecture (do not break):**

| Rule | Meaning for UI Help prep |
|------|--------------------------|
| Prefer structured metadata over RAG | Author **feature action cards**, not embeddings |
| Domain-specific only | Metadata covers **Therapist (physio) panel** workflows |
| Capability independence | UI Help must not call Database tools to invent navigation |
| Trusted sources only | Answers come from curated metadata you maintain |
| No autonomous agents / workflow execution | Tell the therapist **how**; do not click buttons for them |
| Orchestrator has no business logic | UI Help owns search + ranking of metadata |

**Already in the product today:**

- Livewire chat widget + page class marker (`data-ai-assistant-page`)
- Panel nav search index (`PanelNavigationSearchIndexBuilder`) — **page-level** labels/URLs only  
  → Useful as a **seed / cross-check**, not as the UI Help source of truth (you need **actions**, not nav items)

**Not built yet:** `app/AI/Capabilities/UiHelp/`, metadata files, `searchUiHelp` tool.

---

## Phase A — Decide metadata model (freeze the schema)

Goal: one card format every author follows. Matching collecting-plan fields, plus a few fields you will need in practice.

### A1. Feature card schema (V1)

```yaml
id: create-case                    # stable slug; never reuse for a different action
feature: Create Case               # human title
description: >                     # one short paragraph
  Open a new injury/rehabilitation case on a patient's profile.
page: Patient Details              # screen name therapists recognize
route: /physio-dashboard/patients/profile  # path pattern; params documented below
route_params:                      # optional documentation only
  - patient_id
panel: physio                      # always physio for V1
keywords:
  - case
  - injury
  - new case
  - add case
  - diagnosis
prerequisites:                     # optional
  - An existing patient in your list
steps:
  - Open Patients from the sidebar
  - Select the patient
  - Scroll to Cases
  - Click New case
  - Fill the form and save
related:                           # optional ids of other cards
  - add-session
  - export-case-report
aliases:                           # optional phrasings
  - how do I add an injury
updated_at: 2026-08-01
```

### A2. Schema rules

| Field | Required | Rules |
|-------|----------|--------|
| `id` | yes | kebab-case, unique forever |
| `feature` | yes | Verb + noun (“Create Case”, not “Cases page”) |
| `description` | yes | What it does; not a novel |
| `page` | yes | Match product language |
| `route` | yes | Real physio panel path prefix; no invented URLs |
| `keywords` | yes | ≥ 3; include synonyms therapists say |
| `steps` | yes | Ordered, imperative, UI labels as they appear |
| `prerequisites` | no | Blockers (“need active subscription”) |
| `related` | no | Other `id`s |
| `aliases` | no | Extra search phrases |

### A3. Tasks

- [ ] **A3.1** Freeze schema above (add/remove fields now, not mid-authoring).  
- [ ] **A3.2** Pick storage format: **YAML files** (readable for humans) loaded into a PHP index at boot/cache.  
- [ ] **A3.3** Decide one card = one **user action** (never one card = whole page).  
- [ ] **A3.4** Write a 1-page authoring guide (tone, how to name steps, how to verify route).

**Exit criteria:** Schema + authoring rules agreed; sample card validated.

---

## Phase B — Inventory real screens & actions (walk the product)

Goal: list every therapist action worth documenting **before** writing prose.

### B1. Priority backlog (from collecting plan — implement first)

#### Patients / cases / clinical

| Action id (draft) | Feature | Primary page |
|-------------------|---------|--------------|
| `view-patient` | View Patient | Patients list → Profile |
| `edit-patient` | Edit Patient | Patient profile / subjective |
| `create-case` | Create Case | Patient profile |
| `edit-case` | Edit Case | Patient profile / case detail |
| `close-case` | Close Case | Case detail |
| `add-session` | Add Session | Case detail |
| `edit-session` | Edit Session | Case / session panel |
| `upload-case-document` | Upload Case Document | Case documents |
| `assign-template` | Assign Template | Case templates |
| `fill-template` | Fill Assessment Template | Case templates |
| `open-medical-history` | Open Medical History | Patient folder |
| `open-subjective-info` | Open Subjective Info | Patient folder |
| `export-patient-record` | Export Patient Record | Patient profile |
| `export-case-report` | Export Case Report | Case detail |
| `book-appointment-from-patient` | Schedule from Patient | Patient profile |

#### Appointments

| Action id (draft) | Feature | Primary page |
|-------------------|---------|--------------|
| `open-calendar` | Open Appointments Calendar | Appointments |
| `create-appointment` | Create Appointment | Appointments |
| `edit-appointment` | Edit Appointment | Appointments |
| `cancel-appointment` | Cancel Appointment | Appointments |

#### Exercises / templates

| Action id (draft) | Feature | Primary page |
|-------------------|---------|--------------|
| `browse-exercises` | Browse Exercises | Exercises |
| `create-exercise` | Create Exercise | Exercises |
| `edit-exercise` | Edit Exercise | Exercise details |
| `browse-templates` | Browse Templates | Templates |
| `create-template` | Create Template | Templates |
| `preview-template` | Preview Template | Template preview |

#### Reports / analytics / account

| Action id (draft) | Feature | Primary page |
|-------------------|---------|--------------|
| `view-analytics` | View Analytics | Analytics |
| `export-analytics` | Export Analytics | Analytics |
| `view-income-statement` | View Income Statement | Income Statement |
| `manage-subscription` | Manage Subscription | Subscription |
| `open-settings` | Open Account Settings | Settings |

### B2. Use existing code as a checklist (do not copy blindly)

- [ ] **B2.1** Walk sidebar groups from physio nav → every top-level page gets ≥ 1 card.  
- [ ] **B2.2** Diff against `PanelNavigationSearchIndexBuilder` output (labels/URLs) to catch missing pages.  
- [ ] **B2.3** Walk nested patient flows: profile, medical history, subjective, case detail, documents, templates, session panel.  
- [ ] **B2.4** Note UI labels **exactly** as rendered (button text, section titles) — steps must match.  
- [ ] **B2.5** Mark actions that are **gated** (subscription lockout, AI add-on, closed case read-only) → put in `prerequisites`.

### B3. Tasks

- [ ] **B3.1** Produce a spreadsheet/checklist: `id | feature | page | route | status (todo/draft/done)`.  
- [ ] **B3.2** Cut V1 list to **must-have** (~20–30 cards); park nice-to-haves.  
- [ ] **B3.3** Assign an owner to verify each card against the live UI.

**Exit criteria:** Prioritized action inventory with routes verified once.

---

## Phase C — Author metadata content (the real prep work)

Goal: write the cards. This is most of UI Help effort.

### C1. Folder layout

```text
app/AI/Metadata/ui-help/
├── _schema.md                 # optional human docs
├── patients/
│   ├── create-case.yaml
│   ├── add-session.yaml
│   └── ...
├── appointments/
├── exercises/
├── templates/
├── reports/
└── account/
```

Or flat files named by `id` — pick one convention and stick to it.

### C2. Authoring rules (quality bar)

- Steps start with a verb (“Open”, “Click”, “Select”).  
- Use **visible UI labels** (“New case”, not “the primary CTA”).  
- Prefer 3–7 steps; split huge flows into `related` cards.  
- Keywords include: synonyms, typos therapists type, Arabic/English mix only if product UI uses them.  
- Never document Admin panel in V1.  
- Never invent menus that do not exist.  
- After every UI redesign, mark cards `needs_review`.

### C3. Writing batches (implement in this order)

1. [ ] **Batch 1 — Patients core** (view/edit patient, create/edit case, add session)  
2. [ ] **Batch 2 — Appointments** (open calendar, create/edit/cancel)  
3. [ ] **Batch 3 — Exports / reports** (patient record, case report, analytics export)  
4. [ ] **Batch 4 — Exercises & templates**  
5. [ ] **Batch 5 — Settings / subscription / income**  
6. [ ] **Batch 6 — Nested clinical** (medical history, subjective, documents, fill template)

### C4. Tasks

- [ ] **C4.1** Author Batch 1 fully; peer-walk the UI once.  
- [ ] **C4.2** Add `keywords` by reading real support questions / teammate phrasing.  
- [ ] **C4.3** Lint: unique `id`, required fields, non-empty `steps`.

**Exit criteria:** Batch 1–2 complete and UI-verified; remaining batches scheduled.

---

## Phase D — Search tool design (`searchUiHelp`)

Goal: one (or two) tools the model can call — keep it simple.

### D1. Primary tool

```text
searchUiHelp(query: string, limit?: int = 5)
```

**Returns:**

```json
{
  "matches": [
    {
      "id": "create-case",
      "feature": "Create Case",
      "description": "...",
      "page": "Patient Details",
      "route": "/physio-dashboard/patients/profile",
      "steps": ["...", "..."],
      "score": 0.91
    }
  ]
}
```

### D2. Optional second tool (only if needed)

```text
getUiHelpById(id: string)
```

Use when the model already knows the id from a previous search or `related` list.

### D3. Search algorithm (V1 — no vectors)

Rank cards by simple scoring:

| Signal | Weight (draft) |
|--------|----------------|
| Exact `feature` / `id` token match | high |
| `aliases` match | high |
| `keywords` match | medium |
| `description` / `page` token match | low |
| Optional: boost if `page_context` matches card page | medium |

Implementation sketch:

- Normalize query (lowercase, trim)  
- Tokenize  
- Score each card  
- Sort desc, take `limit`  
- If top score &lt; threshold → return `{ matches: [] }` so the model can say it doesn’t know

### D4. Page context boost

Reuse chat page marker / context:

| Context | Boost cards whose… |
|---------|---------------------|
| On `PatientProfile` | `page` ≈ Patient Details / profile |
| On `PatientCaseDetail` | case / session / export case cards |
| On `Appointments` | appointment cards |

Context is a **hint for ranking**, not a filter that hides other results (user may ask about another area).

### D5. Tasks

- [ ] **D5.1** Spec score formula + threshold.  
- [ ] **D5.2** Implement `UiHelpCatalog` (load YAML, cache with `Cache::remember` / config bust).  
- [ ] **D5.3** Implement `SearchUiHelpTool` implementing same `AiTool` interface as Database tools.  
- [ ] **D5.4** Unit tests: known queries → expected top `id`.

**Exit criteria:** Deterministic search returns correct card for golden queries.

---

## Phase E — Runtime flow (UI Help capability)

```text
1. Orchestrator selects capability = ui_help
2. UiHelpCapability builds system prompt + tool list (searchUiHelp [, getUiHelpById])
3. Model calls searchUiHelp with the user question (or a cleaned query)
4. Catalog returns 0–N matches as JSON
5. Model answers ONLY using returned steps/routes
6. If matches empty → apologize + suggest rephrasing or sidebar areas (no inventing steps)
```

### E1. System prompt must include

- Role: help therapists **navigate TheraLink physio panel**  
- Only use tool results for steps  
- Never invent buttons or pages  
- Prefer numbered steps  
- If multiple matches, pick best or ask which feature they mean  
- Out-of-scope product questions → Reject capability (or short refuse)

### E2. Failure modes

| Case | Behavior |
|------|----------|
| No matches | “I don’t have steps for that yet. Try asking about patients, appointments, or reports.” |
| Ambiguous matches | Ask: “Did you mean Create Case or Add Session?” |
| Stale UI (wrong label) | Fix metadata — do not patch in the prompt |
| User asks for data (“how many patients”) | Orchestrator should route to **database**, not UI Help |

### E3. Tasks

- [ ] **E3.1** Spec orchestrator routing hints: how/where/steps → `ui_help`; counts/names → `database`.  
- [ ] **E3.2** Draft `UiHelpSystemPrompt`.  
- [ ] **E3.3** Wire Livewire chat path for ui_help (can stub orchestrator to force ui_help while testing).

**Exit criteria:** End-to-end answer for “How do I create a case?” uses Batch 1 metadata.

---

## Phase F — Code layout

```text
app/AI/
├── Capabilities/
│   └── UiHelp/
│       ├── UiHelpCapability.php
│       ├── UiHelpSystemPrompt.php
│       └── UiHelpCatalog.php          # load + search
├── Tools/
│   └── UiHelp/
│       ├── SearchUiHelpTool.php
│       └── GetUiHelpByIdTool.php      # optional
└── Metadata/
    └── ui-help/
        ├── patients/
        ├── appointments/
        └── ...
```

Config (optional):

```php
// config/ai-assistant.php
'ui_help' => [
    'path' => app_path('AI/Metadata/ui-help'),
    'cache_ttl' => 3600,
    'search_limit' => 5,
    'min_score' => 0.15,
],
```

### F1. Tasks

- [ ] **F1.1** Skeleton classes + catalog loader.  
- [ ] **F1.2** Cache invalidation Artisan command: `php artisan ai:ui-help-cache-clear`.  
- [ ] **F1.3** Validation command: `php artisan ai:ui-help-lint` (schema + unique ids).

**Exit criteria:** Lint passes on authored YAML; search works in tinker/tests.

---

## Phase G — Implementation slices

### Slice 1 — Foundation

1. Schema freeze + folder  
2. Catalog loader + lint command  
3. `searchUiHelp` + 3 sample cards  
4. Capability + prompt  
5. One golden chat test (mock OpenAI)

### Slice 2 — Patients / cases / sessions metadata

6. Author Batch 1–2 cards  
7. Golden query tests (string → expected `id`)  
8. Page-context boost

### Slice 3 — Appointments + exports

9. Author Batch 2–3  
10. Expand golden queries

### Slice 4 — Rest of V1 backlog

11. Batches 4–6  
12. Ambiguity / empty-result UX polish  
13. Orchestrator routing tests (ui_help vs database vs reject)

---

## Phase H — Testing & acceptance

### H1. Catalog / search tests

| Query | Expected top id |
|-------|-----------------|
| how do I create a case | `create-case` |
| where is the calendar | `open-calendar` |
| cancel appointment | `cancel-appointment` |
| export patient pdf | `export-patient-record` |
| add session | `add-session` |
| asdkjh junk | empty matches |

### H2. Manual acceptance

| # | Ask | Expect |
|---|-----|--------|
| 1 | How do I create a new case? | Numbered steps matching UI |
| 2 | Where do I book an appointment? | Appointments path + steps |
| 3 | How do I export a case report? | Case detail export steps |
| 4 | How do I delete the database? | Reject / refuse (not UI Help invention) |
| 5 | How many patients do I have? | Routed to Database, not UI steps |

### H3. Tasks

- [ ] **H3.1** Pest unit tests for scorer.  
- [ ] **H3.2** Feature test: forced ui_help turn returns steps from YAML.  
- [ ] **H3.3** After each Filament UI change, run lint + spot-check affected cards.

**Exit criteria:** Golden queries + manual script pass for shipped batches.

---

## Phase I — What to prepare *before* coding (checklist)

1. [ ] Freeze feature-card schema (Phase A).  
2. [ ] Build prioritized action inventory from live physio UI (Phase B).  
3. [ ] Author Batch 1 (patients/cases) YAML by walking the product (Phase C).  
4. [ ] Define `searchUiHelp` I/O + score rules (Phase D).  
5. [ ] Create `app/AI/Metadata/ui-help/` + lint command.  
6. [ ] Implement catalog + one tool + capability stub.  
7. [ ] Prove one question end-to-end.  
8. [ ] Only then expand batches and orchestrator routing.

---

## Out of scope for this prep doc

- Database tools / patient data answers  
- Medical knowledge base  
- RAG / embeddings / crawling Filament Blade  
- Auto-updating metadata from code (nice later; manual V1)  
- Admin panel help  
- AI executing UI actions  

---

## Success definition (UI Help capability V1)

A therapist can ask “how/where do I …?” about core physio workflows and receive **accurate, ordered steps** grounded in curated metadata, with correct page/route hints, without RAG and without inventing UI that does not exist.
