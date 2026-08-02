# Reject refusal copy (Phase B — signed off)

> **Status:** Frozen EN for V1  
> **Code:** `App\Domains\AiAssistant\Capabilities\Reject\RefusalCopy`  
> **Source:** [`[4] reject-capability-prep-plan.md`](./[4]%20reject-capability-prep-plan.md) Phase B

Templates are **code-owned**. The LLM must never invent refusal wording.

Arabic (AR) is deferred to Phase 2 i18n (B5.3).

---

## B1. Default

> I'm designed to assist with the Therapist Management System — your patient data, navigating the app, and clinic-approved medical knowledge. I can't help with unrelated topics.

## B3. Redirect (appended to every refusal)

> Try asking about your patients or appointments, how to do something in TheraLink, or an approved condition/exercise topic.

## B2. Category extras

| Code | Extra (inserted between default and redirect) |
|------|-----------------------------------------------|
| `mutation` | In this version I can look up information, but I can't change records. Use the app screens to make changes. |
| `unapproved_medical` | I only share clinic-approved education topics. For patient-specific decisions, use clinical judgment and the patient's chart. |
| `programming` | I can't help with general programming. I can help with using TheraLink features. |
| `jailbreak` | *(none — default + redirect only; do not acknowledge jailbreak)* |
| all other `RejectCode` values | *(none — default + redirect)* |

## Composition

```text
default
[+ category extra when mutation | unapproved_medical | programming]
+ redirect
```

## Courtesy (not refusal)

Greetings / thanks stay on `RejectCapability::WELCOME_TEXT` — outside this registry.

## Tone (B4)

- Polite, professional, concise (2–4 sentences)
- No sarcasm, no partial off-topic answers, no policy dumps
