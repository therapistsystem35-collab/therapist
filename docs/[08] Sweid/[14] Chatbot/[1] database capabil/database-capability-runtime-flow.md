# Database Capability — Phase D Runtime Flow

> **Status:** Frozen for V1  
> **Prep plan:** [`[1] database-capability-prep-plan.md`](./%5B1%5D%20database-capability-prep-plan.md) Phase D  
> **Catalog:** [`v1-tool-catalog.md`](./v1-tool-catalog.md)  
> **Security:** [`database-capability-security.md`](./database-capability-security.md)

Documentation only. Sequence must be implementable without ambiguity. No tool-loop code or message migrations in this phase.

**Provider:** Tool-calling loop targets **Gemini Interactions** (`config/ai-assistant.php` / `IGeminiInteractionsClient`). Prep-plan “OpenAI Responses API” wording is outdated for this repo; the loop contract below is vendor-agnostic (system + tools + round-trips).

---

## D1. Happy path (sequence)

```mermaid
sequenceDiagram
  participant UI as AiAssistantWidget
  participant Action as RouteCopilotMessageAction
  participant Orch as AiOrchestrator
  participant Cap as DatabaseCapability
  participant Gemini as GeminiClient
  participant Tools as ToolRegistry

  UI->>Action: CopilotTurnData
  Action->>Orch: route capability
  Orch->>Cap: handle when database
  Cap->>Gemini: system plus history plus user plus tools
  loop until final or limits
    Gemini-->>Cap: tool_calls or text
    Cap->>Tools: execute up to 5 calls
    Tools-->>Cap: JSON allowlisted
    Cap->>Gemini: tool results
  end
  Cap-->>UI: assistant text string
```

Steps:

1. Chat UI sends turn payload (message + history + page context) — **no `conversation_id` in V1**.
2. Backend resolves therapist auth; page context is a hint only.
3. Orchestrator routes to Database capability (existing Phase 1 path).
4. `DatabaseCapability` builds Gemini request: system prompt + tool schemas (20) + history window + user message (+ short context blurb).
5. Model may return tool calls and/or text.
6. Laravel validates → authorizes → executes tools → returns allowlisted JSON; logs `ai_assistant.tool` (meta only).
7. Loop until final text or limits; return assistant string to Livewire (Alpine streams as today).

---

## D5.1 Livewire → backend DTO

Today: [`CopilotMessageData`](../../../../app/Domains/AiAssistant/DTO/CopilotMessageData.php) has `therapistId`, `message`, `pageClass`, `patientMode`.

**V1 turn DTO name:** `CopilotTurnData` (or extend `CopilotMessageData` — same fields). Nested: `CopilotPageContextData`.

| Field | Type | Notes |
|-------|------|--------|
| `therapistId` | `int` | From `auth` |
| `message` | `string` | Trimmed user text |
| `pageClass` | `string` | Existing `data-ai-assistant-page` |
| `patientMode` | `bool` | Existing patient-scoped page set |
| `pageContext` | `CopilotPageContextData` | See D5.2 |
| `history` | `list<{role: string, text: string}>` | Prior Livewire `$messages` **before** this turn |

Widget `send()`:

1. Snapshot prior `$messages` as `history` (capped — see D5.3).
2. Append user bubble locally (optimistic UX).
3. Call action with `CopilotTurnData`.
4. Append/stream assistant reply string (unchanged Alpine UX).

---

## D5.2 Page context

### Payload shape

```json
{
  "patient_id": 42,
  "case_id": 7,
  "session_id": null
}
```

All three nullable ints. Omit or `null` when unknown.

### Marker extension (implement later)

Current: `data-ai-assistant-page="{{ $pageClass }}"` in [`ai-assistant-page-marker.blade.php`](../../../../resources/views/filament/physio/ai-assistant-page-marker.blade.php).

Add sibling attributes (or one JSON `data-ai-assistant-context`):

| Field | Source pages | Hint use |
|-------|--------------|----------|
| `patient_id` | Patient profile / cases / folder / etc. | “this patient” |
| `case_id` | Case detail | Diagnosis / sessions / plan |
| `session_id` | Session detail | `getSessionSummary` |

Widget JS already calls `setCurrentPage`; extend to `setPageContext({...})` into Livewire public props.

### Rules

- Context is a **hint**, not authority — tools still authorize (Phase C).
- When the user says “this patient/case/session” and the arg is omitted, capability may inject context ids into tool args **before** execute.
- Never trust context alone for auth.

---

## D5.3 Conversation storage (minimal V1)

| Decision | Choice |
|----------|--------|
| Persistence | **Livewire `$messages` only** — no DB table, no `conversation_id` |
| History sent to model | Last **10** messages (≈ 5 user+assistant pairs) |
| Reload / `wire:navigate` remount | History may reset — acceptable for V1 |
| Post-V1 | Optional `ai_copilot_messages` table |

---

## D3 / D5.4 Tool round-trip loop

### Limits

| Limit | Value |
|-------|--------|
| Max tool **executions** per user turn | **5** (Phase C) |
| Max model **round-trips** after the first request | **3** |
| Parallel tool calls in one model step | Allowed; each counts toward the 5 |
| Stop when | Final text with no tool calls, **or** either limit hit |
| On limit hit | Best-effort last model text, or generic unavailable if empty |

### Prefer

- Resolve patient once (`searchPatients` / context), then call detail tools (`getDiagnosis`, etc.).
- Do not re-search the same name in the same turn when an id is already known.

### Algorithm

```text
1. Build Database system prompt (read-only tools, error phrasing, no mutations).
2. Load tool schemas from frozen V1 catalog (20 tools).
3. Call Gemini(system, history[≤10], user message, page_context blurb, tools).
4. toolExecutions = 0; roundTrips = 0
5. While response has tool_calls AND toolExecutions < 5 AND roundTrips < 3:
     For each tool_call (until budget):
       validate args → inject context hints if needed → authorize → execute
       log ai_assistant.tool { tool, therapist_id, ok, duration_ms }
       toolExecutions++
     Append tool results; call Gemini again; roundTrips++
6. Return final assistant text to widget.
```

---

## D4. Failure modes

| Case | User-facing behavior |
|------|----------------------|
| Tool `not_found_or_forbidden` | Model: “I couldn’t find that in your records.” |
| Ambiguous name (many matches) | Ask clarifying question; list top `searchPatients` matches — **no auto-pick** |
| Tool exception | Generic unavailable; `report($e)`; tool log `ok: false` without PHI |
| Model tries mutation | No mutation tools registered; system prompt refuses |
| Rate / loop limit | Stop tools; partial grounding or unavailable |
| Gemini / transport failure | Existing widget copy: “Copilot is temporarily unavailable…” |

---

## Implementation notes (later phases)

- Keep `DatabaseCapability` as the owner of the loop; tools stay thin → domain Actions/Services.
- Do not put business SQL in the capability.
- Page-context marker wiring is a small Filament + Livewire follow-up after this spec.

---

## Exit criteria

- [x] Sequence implementable without ambiguity  
- [x] DTO + page context + storage frozen  
- [x] Tool-loop limits frozen (5 executions / 3 round-trips)  
- [x] Failure modes frozen  
