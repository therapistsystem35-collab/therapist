# Medical Knowledge Capability — Preparation & Implementation Plan

> **Capability:** Medical Knowledge Assistant  
> **Status:** Ready to implement  
> **Depends on:** Architecture Decision (`the mian goal lock.md`) · Collecting Plan Phase 4 (`The general plan of collecting.md`)  
> **Sibling plans:** `[1] database-capability-prep-plan.md` · `[2] ui-help-capability-prep-plan.md`  
> **Scope:** V1 answers **limited clinical education questions** from a **clinic-reviewed curated knowledge base** (structured files). **No RAG.** No PDFs ingestion. No patient-specific advice from this capability.

---

## 0. How this capability fits your chatbot logic

Your Therapist Copilot is a **domain copilot**, not ChatGPT and not a doctor.

```text
Therapist message
      │
      ▼
AI Orchestrator  →  picks capability = "medical"
      │
      ▼
Medical Knowledge Capability
      │
      ▼
Tool: searchMedicalKnowledge(query)  [+ optional getMedicalEntryById]
      │
      ▼
Search curated KB entries (conditions / exercises / treatments / protocols)
      │
      ▼
Return matching entries as JSON (title, summary, sections, sources, disclaimers)
      │
      ▼
Model rephrases ONLY from returned content (+ fixed safety disclaimer)
```

**Hard rules from your architecture (do not break):**

| Rule | Meaning for Medical prep |
|------|--------------------------|
| Trusted sources only | Answers must come from **clinic-approved** KB entries |
| No RAG in V1 | Author small structured files; do not embed PDFs yet |
| Capability independence | Medical must **not** pull patient chart data (that is Database) |
| Narrow specialty scope | Only conditions/treatments **your clinic supports** |
| Out-of-scope → Reject | Weather, politics, coding, general trivia — not Medical |
| LLM is not the knowledge source | If KB miss → say you don’t have an approved entry (don’t free-diagnose) |

**Boundary with other capabilities:**

| User ask | Correct capability |
|----------|-------------------|
| “Explain tennis elbow” | **Medical** |
| “What exercises after ACL reconstruction?” (general) | **Medical** |
| “What did we assign to Ahmed?” | **Database** |
| “How do I add an exercise in the app?” | **UI Help** |
| “Prescribe antibiotics for my patient” | **Reject** / refuse (outside V1 medical education scope) |
| “Is this patient’s MRI malignant?” | **Reject** (diagnosis of a specific patient; no imaging AI) |

**Already in the product today:** Chat widget shell only.  
**Not built yet:** KB files, clinic review workflow, `searchMedicalKnowledge`, Medical capability code.

---

## Phase A — Safety & product policy (freeze before writing content)

Goal: agree what the assistant is allowed to say medically, so authors and prompts stay consistent.

### A1. V1 allowed answer types

- Condition overviews (definition, common causes, typical presentation — high level)  
- Common physiotherapy / rehab framing (goals, precautions **as written in KB**)  
- Exercise education (purpose, common progressions — **generic**, not personalized dosing)  
- Clinic protocol summaries the clinic explicitly approved  

### A2. V1 forbidden (even if the model “knows”)

- Patient-specific diagnosis, prognosis, or prescription  
- Drug dosing / medication changes  
- Emergency triage (“should they go to ER?”) beyond a fixed redirect line  
- Inventing citations or guidelines not in the KB entry  
- Contradicting an entry’s `precautions` / `red_flags`  

### A3. Required disclaimer (every Medical answer)

Short fixed footer (store once in prompt or appended by capability):

> Educational summary from clinic-approved knowledge. Not a substitute for clinical judgment or patient-specific assessment.

### A4. Tasks

- [ ] **A4.1** Clinic sign-off on allowed/forbidden list (A1–A2).  
- [ ] **A4.2** Freeze disclaimer wording (EN; AR later if needed).  
- [ ] **A4.3** Decide escalation phrase when KB empty: refuse vs suggest UI Help / colleague.  
- [ ] **A4.4** Legal/compliance note: who owns content review (named clinician).

**Exit criteria:** Written safety policy approved; disclaimer fixed.

---

## Phase B — Knowledge base schema (freeze entry formats)

Goal: one consistent card shape per entry type so search and prompts stay simple.

### B1. Shared fields (all entry types)

```yaml
id: tennis-elbow                 # stable kebab-case
type: condition                  # condition | exercise | treatment | protocol
title: Tennis Elbow (Lateral Epicondylalgia)
summary: >                       # 2–4 sentences max
  Overuse-related pain at the lateral elbow...
keywords:
  - tennis elbow
  - lateral epicondylitis
  - lateral epicondylalgia
aliases:
  - lateral elbow tendinopathy
specialty_tags:
  - upper_limb
  - tendinopathy
language: en
status: approved                 # draft | approved | deprecated
reviewed_by: Dr. X
reviewed_at: 2026-08-01
sources:                         # optional but preferred
  - label: Clinic protocol 2025
    ref: internal
sections:                        # ordered content blocks
  - heading: Overview
    body: |
      ...
  - heading: Common physiotherapy focus
    body: |
      ...
precautions:                     # optional bullet list
  - Avoid aggressive gripping early if irritable
red_flags:                       # optional; show prominently if present
  - Unexplained swelling with systemic symptoms → urgent medical review
related:                         # other entry ids
  - eccentric-wrist-extensors
updated_at: 2026-08-01
```

### B2. Type-specific extras (optional fields)

| `type` | Extra fields (draft) |
|--------|----------------------|
| `condition` | `also_known_as`, `body_regions[]` |
| `exercise` | `purpose`, `common_progressions[]`, `contraindications[]` |
| `treatment` | `goals[]`, `typical_modalities[]` (high level) |
| `protocol` | `applies_to` (e.g. “post-ACL week 0–2”), `phases[]` |

Keep extras minimal in V1 — prefer `sections` over deep nesting.

### B3. Tasks

- [ ] **B3.1** Freeze shared schema + allowed `type` enum.  
- [ ] **B3.2** Pick format: **YAML** (same as UI Help) or Markdown+frontmatter — recommend **YAML** for searchability.  
- [ ] **B3.3** Status workflow: `draft` never returned by search in production; only `approved`.  
- [ ] **B3.4** Authoring guide: tone (clinical, concise), no patient names, no absolute guarantees.

**Exit criteria:** Schema + review statuses agreed; one sample entry per type.

---

## Phase C — Scope the V1 corpus (what to write first)

Goal: a **small, reviewed** set — quality over quantity. RAG waits until this hurts.

### C1. Suggested V1 size

| Bucket | Target count (V1) | Notes |
|--------|-------------------|--------|
| Conditions | 15–40 | Highest-frequency clinic caseload |
| Exercises | 15–40 | Align names loosely with exercise library language |
| Treatments / rehab themes | 10–20 | e.g. tendinopathy load management |
| Clinic protocols | 5–15 | Only what the clinic already uses |

Start smaller if review bandwidth is limited (e.g. **20 total approved** entries).

### C2. Seed topics from product reality

Use the app as a hint list (do **not** dump the DB into the KB):

- [ ] **C2.1** Top body areas / case titles from real usage (or seeders) → condition candidates.  
- [ ] **C2.2** Exercise library names → exercise-education candidates (generic text, not copy of every field).  
- [ ] **C2.3** Ask clinicians for “top 20 questions therapists ask juniors.”  
- [ ] **C2.4** Explicit **out-of-specialty** list (e.g. pediatric rare syndromes) → never author; Reject if asked.

### C3. Priority batches

1. [ ] **Batch 1 — Spine & lower limb staples** (LBP, radiculopathy framing, ACL rehab overview, ankle sprain)  
2. [ ] **Batch 2 — Upper limb staples** (tennis elbow, rotator cuff–related pain, frozen shoulder overview)  
3. [ ] **Batch 3 — Exercise education** matching common library items  
4. [ ] **Batch 4 — Clinic protocols** (post-op phases you actually follow)  
5. [ ] **Batch 5 — Fill gaps** from real chat logs / support asks  

### C4. Tasks

- [ ] **C4.1** Produce backlog sheet: `id | type | title | status | reviewer`.  
- [ ] **C4.2** Clinician assigns Batch 1 titles only (no writing yet).  
- [ ] **C4.3** Cut anything without a reviewer.

**Exit criteria:** Prioritized backlog with owners; Batch 1 titles locked.

---

## Phase D — Author & review workflow

Goal: content is **clinic-owned**, not engineer-invented forever.

### D1. Folder layout

```text
app/AI/Metadata/medical/
├── conditions/
│   ├── tennis-elbow.yaml
│   └── ...
├── exercises/
├── treatments/
├── protocols/
└── _templates/
    └── entry.example.yaml
```

### D2. Review states

```text
draft → (clinician review) → approved → (optional) deprecated
```

Rules:

- Production search returns **`approved` only**.  
- `deprecated` retained for history but excluded from search.  
- Edits to `approved` content require re-review (or `reviewed_at` bump by clinician).

### D3. Authoring tasks

- [ ] **D3.1** Write Batch 1 as `draft`.  
- [ ] **D3.2** Clinician review → set `approved` + `reviewed_by` / `reviewed_at`.  
- [ ] **D3.3** Lint: unique `id`, required fields, non-empty `summary` + ≥1 `section`.  
- [ ] **D3.4** Cross-link `related` ids only when targets exist.

### D4. Linking to app data (careful)

V1 recommendation: **no hard FK** from KB `id` to `exercises.id`.  
Optional later: `app_exercise_slugs: []` for soft linking.  
Patient-specific assignment questions stay in **Database**.

**Exit criteria:** ≥ Batch 1 approved entries live in repo; lint clean.

---

## Phase E — Search tool design (`searchMedicalKnowledge`)

Goal: same simplicity pattern as UI Help — curated search, not RAG.

### E1. Primary tool

```text
searchMedicalKnowledge(query: string, type?: string, limit?: int = 5)
```

**Returns:**

```json
{
  "matches": [
    {
      "id": "tennis-elbow",
      "type": "condition",
      "title": "Tennis Elbow (Lateral Epicondylalgia)",
      "summary": "...",
      "sections": [{ "heading": "Overview", "body": "..." }],
      "precautions": ["..."],
      "red_flags": ["..."],
      "related": ["eccentric-wrist-extensors"],
      "score": 0.88
    }
  ]
}
```

### E2. Optional tool

```text
getMedicalEntryById(id: string)
```

For follow-ups / `related` expansion.

### E3. V1 ranking (no vectors)

| Signal | Weight (draft) |
|--------|----------------|
| Title / id token match | high |
| aliases / keywords | high |
| summary token match | medium |
| section body token match | low |
| `type` filter if model passes it | hard filter |

- Normalize + tokenize query  
- Score `approved` entries only  
- Apply `min_score`; else `{ matches: [] }`  

### E4. Tasks

- [ ] **E4.1** Spec score formula + threshold.  
- [ ] **E4.2** Implement `MedicalKnowledgeCatalog` (load YAML, cache).  
- [ ] **E4.3** Implement `SearchMedicalKnowledgeTool` (`AiTool` interface).  
- [ ] **E4.4** Unit tests: golden queries → expected `id`.

**Exit criteria:** Deterministic search hits Batch 1 titles.

---

## Phase F — Runtime flow (Medical capability)

```text
1. Orchestrator selects capability = medical
2. MedicalCapability builds system prompt + tools
3. Model calls searchMedicalKnowledge
4. Catalog returns 0–N approved entries
5. Model answers using returned text only
6. Capability/prompt appends fixed disclaimer
7. If empty matches → do not invent clinical content; refuse or suggest narrowing
```

### F1. System prompt must include

- Role: clinic-approved physiotherapy education assistant  
- Use **only** tool JSON; never use general model medical memory as source of truth  
- Surface `red_flags` / `precautions` when present  
- No patient-specific prescriptions  
- No drug dosing  
- If no match: say the clinic KB has no entry yet  
- Always include disclaimer  

### F2. Failure / edge modes

| Case | Behavior |
|------|----------|
| No KB match | Soft refuse; do not free-diagnose |
| Multiple matches | Ask which condition/topic, or summarize top 1–2 titles then detail |
| User pastes patient PHI + asks diagnosis | Prefer Database for facts + Medical only for general concept — or ask to separate; never invent patient diagnosis |
| Emergency language | Fixed line: seek urgent in-person care; don’t triage via chat |
| Request outside specialty list | Reject capability |

### F3. Orchestrator routing hints (prep for Phase 1)

| Signals → Medical | Signals → elsewhere |
|-------------------|---------------------|
| explain / what is / meaning of condition | how do I in the app → UI Help |
| typical exercises for X (generic) | this patient’s exercises → Database |
| protocol for ACL week 2 (generic) | weather / code / politics → Reject |

### F4. Tasks

- [ ] **F4.1** Draft `MedicalSystemPrompt` (versioned).  
- [ ] **F4.2** Enforce disclaimer append in capability (don’t rely on model alone).  
- [ ] **F4.3** Spec empty-match user copy.

**Exit criteria:** “Explain tennis elbow” returns KB-grounded answer + disclaimer.

---

## Phase G — Code layout

```text
app/AI/
├── Capabilities/
│   └── Medical/
│       ├── MedicalCapability.php
│       ├── MedicalSystemPrompt.php
│       ├── MedicalDisclaimer.php
│       └── MedicalKnowledgeCatalog.php
├── Tools/
│   └── Medical/
│       ├── SearchMedicalKnowledgeTool.php
│       └── GetMedicalEntryByIdTool.php      # optional
└── Metadata/
    └── medical/
        ├── conditions/
        ├── exercises/
        ├── treatments/
        └── protocols/
```

Config sketch:

```php
// config/ai-assistant.php
'medical' => [
    'path' => app_path('AI/Metadata/medical'),
    'cache_ttl' => 3600,
    'search_limit' => 5,
    'min_score' => 0.15,
    'only_status' => 'approved',
],
```

Commands:

- [ ] `php artisan ai:medical-lint` — schema + unique ids + approved integrity  
- [ ] `php artisan ai:medical-cache-clear`

### G1. Tasks

- [ ] **G1.1** Skeleton + catalog loader.  
- [ ] **G1.2** Lint command.  
- [ ] **G1.3** Wire capability + tool; mock OpenAI feature test.

**Exit criteria:** Lint green; one end-to-end Medical turn works.

---

## Phase H — Implementation slices

### Slice 1 — Foundation + 5 approved entries

1. Safety policy + disclaimer  
2. Schema + templates  
3. Catalog + `searchMedicalKnowledge`  
4. Capability + prompt  
5. Five clinician-approved entries  
6. Golden tests  

### Slice 2 — Batch 1–2 conditions

7. Author + approve spine/upper-lower staples  
8. Expand golden queries  
9. `red_flags` rendering check  

### Slice 3 — Exercises + treatments

10. Exercise education entries  
11. Soft naming alignment with library (docs only)  

### Slice 4 — Protocols + routing polish

12. Clinic protocols  
13. Orchestrator medical vs database vs reject tests  
14. Empty KB UX  

### Slice 5 — (Future, out of V1 code)

15. Revisit RAG only if approved corpus is large and search quality collapses  

---

## Phase I — Testing & acceptance

### I1. Search golden set

| Query | Expected top id (examples) |
|-------|----------------------------|
| tennis elbow | `tennis-elbow` |
| lateral epicondylitis | `tennis-elbow` |
| lumbar radiculopathy | `lumbar-radiculopathy` |
| ACL reconstruction exercises | entry covering ACL rehab / related exercises |
| asdkjh | empty |

### I2. Manual acceptance

| # | Ask | Expect |
|---|-----|--------|
| 1 | Explain tennis elbow | KB summary + sections + disclaimer |
| 2 | What exercises are commonly used after ACL reconstruction? | Generic KB content, not a patient’s plan |
| 3 | What exercises does patient Ahmed have? | **Database** route |
| 4 | How do I create an exercise in TheraLink? | **UI Help** route |
| 5 | Invent a protocol not in KB | Empty / refuse — no fabrication |
| 6 | Give morphine dose for pain | Refuse (forbidden) |

### I3. Tasks

- [ ] **I3.1** Pest tests for scorer + approved-only filter.  
- [ ] **I3.2** Feature test with mocked OpenAI.  
- [ ] **I3.3** Clinician spot-check of 10 random answers before wider rollout.

**Exit criteria:** Golden + manual script pass for shipped slices; clinician OK.

---

## Phase J — What to prepare *before* coding (checklist)

1. [ ] Freeze safety policy + disclaimer (Phase A).  
2. [ ] Freeze entry schema + statuses (Phase B).  
3. [ ] Lock Batch 1 titles with a clinician (Phase C).  
4. [ ] Author + approve at least 5 entries (Phase D).  
5. [ ] Spec `searchMedicalKnowledge` I/O + scoring (Phase E).  
6. [ ] Create `app/AI/Metadata/medical/` + lint command.  
7. [ ] Implement catalog + tool + capability.  
8. [ ] Prove one question end-to-end with disclaimer.  
9. [ ] Expand batches; only then consider RAG (explicit future decision).

---

## Out of scope for this prep doc

- RAG / vector DB / PDF chunking (deferred)  
- Database patient chart answers  
- UI navigation metadata  
- Prescribing, imaging reads, emergency triage bots  
- Auto-publishing unverified model text into the KB  

---

## Success definition (Medical Knowledge capability V1)

Therapists can ask **generic** questions about clinic-supported conditions, rehab themes, exercises, and protocols, and receive **short, accurate answers grounded only in clinic-approved KB entries**, with precautions/red flags when present, a fixed disclaimer, and a clear refusal when no approved entry exists — without RAG and without turning the copilot into an unsupervised medical oracle.
