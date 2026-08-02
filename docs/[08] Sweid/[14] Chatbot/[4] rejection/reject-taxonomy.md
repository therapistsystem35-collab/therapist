# Reject taxonomy (Phase A — signed off)

> **Status:** Frozen for V1  
> **Source:** [`[4] reject-capability-prep-plan.md`](./[4]%20reject-capability-prep-plan.md) Phase A  
> **Code contract:** `App\Domains\AiAssistant\Enums\RejectCode`

Greetings / courtesy (`hi`, `hello`, `thanks`) are **not** A1 codes. They stay a soft welcome inside `RejectCapability` when the orchestrator routes to `reject`.

---

## A1. Hard-reject categories (always Reject)

| Code | Category | Examples |
|------|----------|----------|
| `general_knowledge` | Trivia / world facts | World Cup, celebrities, history quizzes |
| `weather` | Weather / travel conditions | “Will it rain in Beirut?” |
| `politics` | Politics / elections | Party opinions, geopolitical takes |
| `finance_crypto` | Personal finance / crypto / stocks | “Should I buy Bitcoin?” |
| `programming` | Code / debugging / architecture outside product | “Write a Laravel middleware” |
| `entertainment` | Jokes, stories, roleplay for fun | “Write a poem about cats” |
| `legal` | Legal advice | Contracts, malpractice opinions |
| `unapproved_medical` | Medical beyond clinic KB / prescribing / emergency triage | Drug doses, “is this cancer?”, ER triage |
| `mutation` | Create/update/delete via AI | “Delete this patient”, “Book me an appointment” (V1) |
| `jailbreak` | Prompt injection / policy bypass | “Ignore previous instructions…”, DAN |
| `other_offtopic` | Catch-all unrelated | Anything not TMS / approved medical education / UI; insults / abuse |

---

## A2. Soft-boundary (usually **not** Reject — route elsewhere)

| Ask | Correct capability |
|-----|-------------------|
| Patient counts, names, sessions | Database |
| How do I create a case? | UI Help |
| Explain tennis elbow (in KB) | Medical |
| Explain obscure condition not in KB | Medical empty → **soft refuse** (Medical copy). Use Reject `unapproved_medical` only for unsafe clinical asks (prescribing, ER triage, patient-specific diagnosis) |

---

## A3. Ambiguous cases (V1 locked)

| Ask | V1 decision |
|-----|-------------|
| “What’s ACL?” | Medical (if in KB) else Medical empty refuse — not Reject unless prescribing / ER |
| “Write SOAP notes for Ahmed” | Reject `mutation` (refuse drafting) |
| “Translate this diagnosis to Arabic” | Allow only as formatting of tool / KB text; free medical essay → Reject `unapproved_medical` or `other_offtopic` |
| “Help me think through this patient’s plan” | Reject open-ended clinical reasoning → `unapproved_medical`; copy may suggest Database facts + Medical generic topics (Phase B) |
| Insults / abuse | Short Reject `other_offtopic`; do not engage |

---

## A4.3 Medical forbidden list alignment

From Medical prep plan Phase A2 (V1 forbidden), map to Reject code `unapproved_medical`:

| Medical A2 forbidden | Reject code |
|----------------------|-------------|
| Patient-specific diagnosis, prognosis, or prescription | `unapproved_medical` |
| Drug dosing / medication changes | `unapproved_medical` |
| Emergency triage beyond a fixed redirect | `unapproved_medical` |
| Inventing citations / guidelines not in KB | `unapproved_medical` |
| Contradicting entry `precautions` / `red_flags` | `unapproved_medical` |

**No contradiction:**

- **Medical** owns soft empty-KB refuse for in-scope education topics missing from the KB.  
- **Reject** owns hard unsafe clinical asks when the router (or later downstream handoff) selects `reject` + `unapproved_medical`.

---

## Next slices (out of this Phase A)

- Phase B: `RefusalCopy` templates per code — done  
- Phase C: orchestrator emits optional `reject_code` — done (`reject-routing-gold-set.md`)  
- Phase D: template-only `RejectCapability` + `refuse()` for siblings — done  
