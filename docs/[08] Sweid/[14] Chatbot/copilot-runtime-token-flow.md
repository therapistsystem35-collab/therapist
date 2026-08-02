# Copilot runtime flow & token cost map

**Purpose:** Trace exactly what happens when a therapist sends a Copilot message — which templates/prompts go to the LLM API, which conditions skip calls, and **where input/output tokens inflate**.

**Code entry:** `AiAssistantWidget::send` → `RouteCopilotMessageAction` → `AiOrchestrator` → capability.

**Related:** [`config/ai-assistant.php`](../../../config/ai-assistant.php) · [[5.1] optimization](./[5]%20optimizations/[5.1]%20optimization.md) · [[5.2] optimization](./[5]%20optimizations/[5.2]%20optimization.md)

---

## 1. High-level flow

```mermaid
flowchart TD
  send["Widget send(prompt)"] --> hist["CapCopilotHistory\nlast N msgs x char limit"]
  hist --> orch["AiOrchestrator"]
  orch --> jail{"Jailbreak heuristic?"}
  jail -->|yes| rejTpl["Reject template\nNO LLM"]
  jail -->|no| follow{"Follow-up expand?\nyes/ok OR referential"}
  follow -->|expanded| routeSubj["routingMessage =\noriginal or last user ask"]
  routeSubj --> dbForce["Force database\nSKIP router LLM"]
  follow -->|no| dbIntent{"DetectDatabaseIntent?"}
  dbIntent -->|yes| dbForce
  dbIntent -->|no| router["LLM #0 Capability router\nsystem + short user"]
  router --> dispatch["Dispatch capability"]
  dbForce --> dispatch
  dispatch --> db{"Database?"}
  db -->|mutation/bulk| rejTpl2["Refuse template\nNO LLM"]
  db -->|ok| domainRules["DetectToolDomain on routingMessage"]
  domainRules -->|high confidence| domain["Active ToolDomain"]
  domainRules -->|miss| domainLlm{"Optional LLM #0b\ndomain router\nmanifest only"}
  domainLlm --> domain
  domain --> profile["DetectToolProfile on routingMessage"]
  profile --> load["Load profile tool schemas\nbasic usually ≤3"]
  load --> start["LLM #1 startToolTurn\nsystem v6 + history + expanded user + PROFILE tools"]
  start --> tools{"Model tool_calls?"}
  tools -->|yes| inDomain{"Tool in loaded set?"}
  inDomain -->|no| errAvail["error tool_not_available"]
  inDomain -->|yes| exec["Execute + ToolResultBudget\nsummary default"]
  errAvail --> cont["LLM #2..N continue\nNO tool schemas by default"]
  exec --> direct{"Direct-safe\nsingle tool + ask shape?"}
  direct -->|yes| fmt["FormatDirectToolReply\nSKIP continue LLM"]
  direct -->|no| cont
  cont --> tools
  tools -->|no / done| reply["Normalize text → chat"]
  fmt --> reply
  dispatch --> other["UiHelp / Medical / Reject\nusually NO LLM"]
```

---

## 2. Decision tree (conditions)

| Step | Condition | Result | LLM? |
|------|-----------|--------|------|
| Widget | Empty message / not logged in | Return `""` | No |
| Widget | Rate limit exceeded | Fixed rate-limit string | No |
| Orchestrator | `DetectJailbreakIntent` | Reject template | No |
| Orchestrator | `ExpandFollowUpMessage` rewrote message (`yes`/`ok` **or** short referential: his/its/that one/…) | Force **database**, confidence 0.95; set `routingMessage` via `routingSubject` | **Skip #0** |
| Orchestrator | `DetectDatabaseIntent` on **routing subject** (file no, “how many patients”, diagnose, appointments, …) | Force **database** | **Skip #0** |
| Orchestrator | Else | Call **LLM #0** capability router | Yes |
| Orchestrator | Router confidence &lt; `min_route_confidence` (default 0.5) | Force Reject | Router already paid |
| Database | `DetectMutationIntent` | Refuse Mutation | No |
| Database | `DetectBulkExportIntent` | Refuse OtherOfftopic | No |
| Database | `DetectToolDomain` / `DetectToolProfile` on **`messageForRouting()`** (never the expanded context blob) | Pick domain + profile | Rules → **Skip #0b** |
| Database | Rules miss | Optional **LLM #0b** domain router (manifest only) | Yes (tiny) |
| Database | Domain LLM fails / low confidence | Fallback **General** (~6 tools) | — |
| Database | Tool loop start | Profile schemas only (basic usually ≤3); LLM user input may be **expanded** | Yes (#1) |
| Database | Model calls tool **not** in loaded profile/domain set | Return `tool_not_available` (do **not** execute) | Continue may pay #2 |
| Database | Single direct-safe tool result + ask shape OK | `FormatDirectToolReply` | **Skip #2+** |
| Database | Else | Continue with tool JSON, `tools: []` | Yes (#2+) |
| UiHelp / Medical / Reject | Capability stubs / templates | Fixed copy | No (V1) |

**Hard caps in tool loop** (`DatabaseCapability`):

- Max **5** tool executions
- Max **3** continue round-trips → up to **1 start + 3 continues** = **4** LLM HTTP calls for tools alone (direct path uses **1**)

**Failover** (`provider=failover`): each failed provider/model attempt is another billed HTTP call for the same phase.

---

## 3. Numbered LLM API calls

### Follow-up expand + routing subject (no LLM)

**Source:** `ExpandFollowUpMessage`

| Kind | Trigger | LLM user input | Domain/profile subject |
|------|---------|----------------|------------------------|
| Affirmation | `yes` / `ok` / `go ahead` / … | `Yes — please {offer}` or soft continue with last assistant snippet | **Last user** message in history |
| Referential | Short pronoun/deixis (`his name`, `its diagnose`, `which one?`, …) | Current question + prior user/assistant context | **Original** short question |
| None | Normal ask | Unchanged | Same as message |

`CopilotMessageData::$routingMessage` / `messageForRouting()` feeds `DetectToolDomain` and `DetectToolProfile` so injected history words (e.g. “Body Area”, “how many cases”) cannot poison the active tool domain.

---

### LLM #0 — Capability router (often skipped)

**When:** No database-intent match and no follow-up expand.

**Source:** `ParseCapabilityRoute::systemInstruction()`

**System prompt (exact template):**

```text
TheraLink Copilot router. Pick one capability for the therapist message.
database: their patients/appointments/sessions/exercises/stats/file numbers in the system
ui_help: how to use TheraLink UI
medical: generic clinical knowledge (not inventing patient-specific advice)
reject: clearly off-topic, mutations (create/update/delete), jailbreaks, short greetings (hi/hello)
If reject: reject_code one of {codes}. Else reject_code null.
JSON only (no markdown): {"capability":"database|ui_help|medical|reject","confidence":0-1,"reject_code":null|code}
Patient/file/appointment lookups → database. Prefer reject only when clearly off-topic.
```

`{codes}` = live reject enum list.

**User message:**

```text
mode={patient|general}; page={PageClassBasename|-}
{therapist prompt}
```

- History **not** attached. Tools: **none**.
- **Approx size:** ~190 tokens system + short user.

---

### LLM #0b — Tool-domain router (often skipped)

**When:** Database mode and `DetectToolDomain` rules miss on **`messageForRouting()`**.

**Source:** `ParseToolDomainRoute` + `ToolDomainManifest::routerCatalog()` (descriptions only, no schemas).

Fallback domain = **General**.

**Rules highlights (non-exhaustive):**

- File no / `P-####` / “file nb” → **patients**
- `diagnose` / `diagnosis` / `cases` / “more details on this case” → **patients**
- `how many` + `cases` → **statistics** (counts only)
- Statistics “body areas” requires plural / “common body areas” — not a case field label like `Body Area: Neck`

---

### Profile selection (no LLM)

**Source:** `DetectToolProfile` + `ToolProfileManifest` (input = **`messageForRouting()`**)

| Domain | Basic (typical) | Detailed |
|--------|-----------------|----------|
| Patients | `searchPatients`, `getPatientSummary`, `patientCount` | full 8 |
| Appointments | `getTodayAppointments`, `searchAppointments`, `appointmentCount` | full 5 |
| Sessions | `getLastSession`, `getSessionSummary` | + `getPatientSessions` |
| Exercises | `searchExercises`, `getExercise`, `exerciseCount` | + assigned |
| Statistics | `getPracticeStats`, `attendanceRate`, `caseCount` | + body areas |
| Reports | `getProgressSummary` | same |
| Account | `getSubscription`, `getIncomeSummary` | + templates |
| General | 6 starter tools | same |

Examples → **detailed:** diagnose / diagnosis / treatment plan / follow-ups / cases / missed / upcoming / assigned exercises / templates.

---

### LLM #1 — Database `startToolTurn` (main cost)

**System:** `DatabaseSystemPrompt` — **`database-prompt-v6`**

```text
Prompt-Version: database-prompt-v6
TheraLink Copilot — Database mode. …
Active domain: {domain} — {description}
Profile: {basic|detailed}
```

**Tools:** profile subset via `declarationsForNames(...)`, not the full registry.

**Out-of-domain calls:** if the model invents a tool name outside the loaded set, return `{"error":"tool_not_available"}` and do **not** execute (avoids wrong-domain side effects).

**After tools execute:** `ToolResultBudget` (summary field allowlists + tighter list caps) then global `CompactToolPayload`.

**History caps:** `MAX_HISTORY_MESSAGES=2`, `MAX_HISTORY_CHARS=400`.

**`searchPatients`:** name search **and** exact file-no resolve (e.g. `P-0001`); empty / `all` / `*` → browse caseload (`IsBrowseSearchQuery`).

---

### Direct reply (no LLM #2)

**When:** First round, exactly one successful allowlisted tool, formatter returns text, and the tool answer shape matches the ask on **`messageForRouting()`** (`DetectAskShape` — count tools never finalize list/identity asks; empty lookup collections never finalize).

Allowlist includes: count tools, `getTodayAppointments`, `getPatientSummary`, `getSubscription`, `getPracticeStats`, `searchPatients` (single match, or multi-match on list-shaped asks).

**Source:** `FormatDirectToolReply` — plain text, no markdown.

Sets turn `response_strategy=direct`.

---

### LLM #2+ — `continueWithToolResults`

**When:** Not direct-safe (multi-tool, ambiguous list, non-allowlisted tool, `tool_not_available`, other errors).

Default: **`tools: []`**. Debug override `AI_ASSISTANT_TOOL_CONTINUE_WITH_TOOLS` resends **profile** schemas only.

Pseudo tool markup still parsed via `ParsePseudoToolCalls`.

---

## 4. Example: “find patient P-0001”

1. `DetectDatabaseIntent` (file no) → skip #0.
2. Domain **patients**, profile **basic** → ~3 schemas on start (not 8, not 28).
3. Model calls `getPatientSummary` or `searchPatients` with `query=P-0001` (file no resolves even when name search would miss).
4. Budget strips extra fields; if direct-safe → **one LLM call** and formatted reply.
5. Turn log: `tool_domain`, `tool_profile`, `tools_loaded`, `tool_schema_tokens`, `tool_result_tokens`, `response_strategy`, token sums.

**Follow-up example:** “what is its diagnose?” after a cases turn → expand injects chat context for the LLM, but domain/profile use the short original → **patients** / **detailed**, not statistics.

Target for common lookups: **~500–1000 prompt tokens**, **1 LLM call** when direct path hits.

---

## 5. Where tokens get huge (ranked)

| Rank | Contributor | Notes |
|------|-------------|--------|
| 1 | Profile tool schemas on start | Basic ≪ domain ≪ full registry |
| 2 | OpenAI thread on continue | Only when not direct; schemas not re-sent |
| 3 | Tool result JSON | Mitigated by `ToolResultBudget` + CompactToolPayload |
| 4 | System prompt v6 | Short + domain/profile lines |
| 5 | Routers #0 / #0b | Small; often skipped |
| 6 | Failover retries | Full phase × N |
| 7 | History | 2×400 — secondary |

---

## 6. Config knobs

| Env / config | Default | Effect |
|--------------|---------|--------|
| `AI_ASSISTANT_MAX_HISTORY_MESSAGES` | 2 | Prior turns |
| `AI_ASSISTANT_MAX_HISTORY_CHARS` | 400 | Truncate prior turns |
| `AI_ASSISTANT_MAX_TOOL_STRING_CHARS` | 240 | Global compact floor |
| `AI_ASSISTANT_MAX_TOOL_LIST_ITEMS` | 8 | Global list floor (budgets often tighter) |
| `AI_ASSISTANT_TOOL_CONTINUE_WITH_TOOLS` | false | Debug: resend profile schemas on continue |
| `AI_ASSISTANT_PROVIDER` / failover | failover | Retries multiply cost |

Hardcoded: `MAX_TOOL_EXECUTIONS=5`, `MAX_ROUND_TRIPS=3`.

---

## 7. How to verify

1. `AI_ASSISTANT_DEBUG=true` → `storage/logs/ai-assistant.log`  
   Look for: `Domain: … | Profile: basic | Tools: 3 | SchemaTok: … | Strategy: direct`
2. Admin → **System → Copilot Usage** → domain/profile, tools, schema/result token estimates, strategy.
3. Simple count/lookup should often show **1 LLM call** and prompt tokens in the hundreds–low thousands.

---

## 8. File map

| Piece | Path |
|-------|------|
| Widget | `app/Livewire/AiAssistantWidget.php` |
| Orchestrator | `app/Domains/AiAssistant/Orchestrator/AiOrchestrator.php` |
| Follow-up expand / routing subject | `ExpandFollowUpMessage` |
| Message / turn DTOs | `CopilotMessageData`, `CopilotTurnData` (`routingMessage`, `messageForRouting`) |
| Capability router | `app/Domains/AiAssistant/Support/ParseCapabilityRoute.php` |
| Domain rules / resolve | `DetectToolDomain`, `ResolveToolDomain`, `ParseToolDomainRoute` |
| Profiles | `DetectToolProfile`, `ToolProfileManifest` |
| Domain tools | `ToolDomainManifest` |
| System prompt v6 | `DatabaseSystemPrompt.php` |
| Tool loop | `DatabaseCapability.php` |
| Ask shape / direct | `DetectAskShape`, `FormatDirectToolReply` |
| Browse / search | `IsBrowseSearchQuery`, `SearchPatientsTool` |
| Result budget | `ToolResultBudget` |
| Compact / history / usage | `CompactToolPayload`, `CapCopilotHistory`, `LlmUsageAccumulator` |
| Config | `config/ai-assistant.php` |

---

## 9. Practical levers

1. Prefer **basic** profiles (expand `DetectToolProfile` carefully).  
2. Keep direct allowlist for high-frequency single-tool answers; gate with `DetectAskShape`.  
3. Always route domain/profile on `messageForRouting()`, never the expanded context blob.  
4. Tighten `ToolResultBudget` item keys for fat list tools.  
5. Keep `tool_continue_with_tools=false` in production.  
6. Avoid failover storms.
