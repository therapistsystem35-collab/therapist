# Database Capability — Phase C Security Contracts

> **Status:** Frozen for V1  
> **Prep plan:** [`[1] database-capability-prep-plan.md`](./%5B1%5D%20database-capability-prep-plan.md) Phase C  
> **Catalog:** [`v1-tool-catalog.md`](./v1-tool-catalog.md)  
> **Inventory:** [`database-capability-inventory.md`](./database-capability-inventory.md)

Documentation only. The LLM is never trusted for auth. No `ToolPayloadRedactor` class in this phase — name reserved for implementation later.

```text
Tool invoke
    → C1 auth + authorize
         ├─ fail → { "error": "not_found_or_forbidden" }
         └─ ok → C2 allowlist fields → JSON to model
    → C3/C4.3 log meta only (no PHI)
```

---

## C1. Auth contract (mandatory per tool)

Every Database tool **must**:

1. Resolve `auth()->user()` — must be an **active** physio (`isPhysioTherapist()` and account active).
2. Resolve target entities from tool args (page context may supply defaults as a **hint only** — never as authority).
3. Authorize via Policy **or** ownership equivalent (see C4.1).
4. On failure (missing **or** forbidden) return exactly:
   ```json
   { "error": "not_found_or_forbidden" }
   ```
   Do not distinguish “not found” vs “forbidden” (no existence leak).
5. On success return data that already respects C2 (allowlisted fields only).

User-facing model copy when tools return that error: *“I couldn’t find that in your records.”*

---

## C2. Data redaction

### Never leave a tool (denylist)

| Category | Examples | Rule |
|----------|----------|------|
| Secrets | passwords, remember tokens, portal activation secrets, `report_email_delivery_token` | **Never** |
| Cross-tenant | Other therapists’ notes / cases for the same patient user | **Never** — only current therapist’s owned rows |
| Storage | Raw disk paths, signed URLs, private media paths | **Never** in V1 |
| Audit / internals | Full audit payloads, job ids, cache keys | **Never** |
| Contact in **logs** | phone / email if they appear in log context | Mask via `App\Core\Logging\LogRedactor` |

### Allowlist outbound (to the model)

- Emit **only** fields listed in each tool’s success shape in [`v1-tool-catalog.md`](./v1-tool-catalog.md).
- Build payloads field-by-field (DTO / array map). **Do not** dump Eloquent `toArray()` / `toJson()`.

### Future implementation (not Phase C)

| Class | Role |
|-------|------|
| `App\Domains\AiAssistant\Support\ToolPayloadRedactor` | Strip/deny keys on outbound tool JSON; optional use of `LogRedactor` for log-side masking only |

---

## C3. Rate / abuse (light V1)

| Control | Value |
|---------|--------|
| Max tool calls per chat turn | **5** |
| List `limit` | Default **10**, hard max **20** (frozen in catalog) |
| On exceeding tool-call cap | Stop further tools; model answers with what it has, or returns a generic rate message — log `error: "rate_limited"` |

### Tool invocation log event

- **Event name:** `ai_assistant.tool`
- **Allowed fields:** `tool` (string), `therapist_id` (int), `ok` (bool), `duration_ms` (int), optional `error` (`not_found_or_forbidden` \| `validation` \| `rate_limited`)
- **Forbidden in logs:** args, result body, names, diagnoses, notes, phone, email, `file_no`, or any other PHI

---

## C4.1 Policy / ownership map

| Entity | Authorize with | Path |
|--------|----------------|------|
| Patient | `PatientPolicy::view` + `IPatientService::findForTherapist` | `app/Domains/Patients/Policies/PatientPolicy.php` |
| Exercise | `ExercisePolicy::view` | `app/Domains/Exercises/Policies/ExercisePolicy.php` |
| Appointment | Repo `therapist_id` scope / `findForTherapist` (no Policy class) | `app/Domains/Appointments/…/IAppointmentRepository.php` |
| Injury (case) / Session | `AuthorizesPhysioPatientAccess` chain **or** thin owned Actions | `app/Core/Support/Traits/AuthorizesPhysioPatientAccess.php` |

No tool ships without an authorize step matching this table.

---

## C4.2 Unauthorized JSON shape

Single shape for missing + forbidden:

```json
{ "error": "not_found_or_forbidden" }
```

Empty authorized lists are **not** errors — return success with `[]` / `count: 0` per catalog.

---

## C4.3 PHI logging rules

| May log | Must never log |
|---------|----------------|
| Tool name | Tool arguments |
| Therapist user id | Tool JSON results |
| `ok` / duration_ms | Patient/therapist names |
| Error code string only | Diagnoses, notes, clinical text |
| | Phone, email, `file_no` |

Channel: default app log for meta; failures may use `logbull` when wired in implementation — Phase C only freezes **what** may be logged.

If a string with contact data ever reaches a log context, mask with `LogRedactor::maskContact` / `maskEmail` / `maskPhone`.

---

## Implementation checklist (when coding tools)

- [ ] Active physio gate before any tool body  
- [ ] Authorize using C4.1 map  
- [ ] Return C4.2 error on auth/ownership failure  
- [ ] Allowlist fields only (catalog success shape)  
- [ ] Clamp `limit` ≤ 20; enforce ≤ 5 tool calls per turn  
- [ ] Emit `ai_assistant.tool` with meta only  
- [ ] Add `ToolPayloadRedactor` when first tools land (deny-list + allow-list helper)

---

## Exit criteria

Security checklist signed off; no tool ships without authorize → allowlist → return; logging never includes PHI.
