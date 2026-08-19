# WhatsApp Template SID/Name Audit — Phase 1 Recon

**Date:** 2026-08-19  
**Scope:** Read-only recon of `app/`, `config/`, `database/seeders/`, `tests/`, and env files.  
**Source of truth (Twilio dashboard, Aug 19 2026):**

| Template Name | SID | Last Updated |
|---|---|---|
| `theralink_secure_session_otp` | `HXbd351693bce886c12985f91e5827652c` | Aug 17, 2026 |
| `theralink_appointment_reminder_private` | `HX9d4f143b8247ede750a24492396b45ab` | Aug 17, 2026 |
| `theralink_login_ready_v2` | `HX8a942f96c36ed177b2fcaaa541b084c0` | Aug 13, 2026 |
| `theralink_subscription_expiry` | `HX3714384b3731ffa26888e4694293d62a` | Aug 13, 2026 |
| `theralink_appointment_reminder` | `HXfea8bae2f376b88e6c789c5d7b207e7a` | Aug 13, 2026 |

**Also relevant (not in table above):** `theralink_user_activation` — SID not confirmed in this audit; flagged separately as ineligible for business-initiated sends until verified.

**Phase 1 status:** Complete. **No code, config, or env changes made.**

---

## Executive summary

| Category | Count |
|---|---|
| Config keys wired to dashboard templates | 5 of 5 |
| Env/runtime SIDs matching dashboard (local `.env`) | 2 of 5 configured keys |
| Template names hardcoded in PHP (correct pairing) | 3 (`appointment_reminder`, `appointment_reminder_private`, `subscription_expiry`) |
| Approved dashboard SIDs present anywhere in repo | 3 of 5 (`appointment_reminder`, `appointment_reminder_private`, `subscription_expiry`) |
| Stale/unknown SIDs in local `.env` | 3 (activation, login_ready, otp) |
| Missing env var in local `.env` | 1 (`TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID`) |

**Highest-risk gaps for Phase 2 (pending Najdi approval):**

1. Local `.env` holds **stale SIDs** for activation, login-ready, and OTP — none match the dashboard table.
2. **`HXbd351693bce886c12985f91e5827652c`** (`theralink_secure_session_otp`) appears **nowhere** in app/config/tests/database — only live secrets can supply it.
3. **`HX8a942f96c36ed177b2fcaaa541b084c0`** (`theralink_login_ready_v2`) appears **nowhere** in app/config/tests/database.
4. **`theralink_user_activation`** SID is unverified; activation env comment references a different legacy name (`copy_theralink_patient_activation`).

---

## Config wiring map

All WhatsApp template SIDs flow through `config/services.php` → env vars. There is no `config/whatsapp.php`.

| Config key | Env var | Expected template name | Expected SID |
|---|---|---|---|
| `services.twilio.whatsapp_activation_template` | `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID` | `theralink_user_activation` *(unverified)* | *(unverified — not in dashboard table)* |
| `services.twilio.whatsapp_login_ready_template` | `TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID` | `theralink_login_ready_v2` | `HX8a942f96c36ed177b2fcaaa541b084c0` |
| `services.twilio.whatsapp_otp_template` | `TWILIO_WHATSAPP_OTP_TEMPLATE_SID` | `theralink_secure_session_otp` | `HXbd351693bce886c12985f91e5827652c` |
| `services.twilio.whatsapp_appointment_reminder_template` | `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID` | `theralink_appointment_reminder` | `HXfea8bae2f376b88e6c789c5d7b207e7a` |
| `services.twilio.whatsapp_appointment_reminder_private_template` | `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID` | `theralink_appointment_reminder_private` | `HX9d4f143b8247ede750a24492396b45ab` |
| `services.twilio.whatsapp_subscription_expiry_template` | `TWILIO_WHATSAPP_SUBSCRIPTION_EXPIRY_TEMPLATE_SID` | `theralink_subscription_expiry` | `HX3714384b3731ffa26888e4694293d62a` |
| `services.twilio.whatsapp_account_locked_template` | `TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID` | *(not in dashboard table)* | *(not in dashboard table)* |

**Consumers:**

| Config key | PHP consumer(s) |
|---|---|
| `whatsapp_activation_template` | `ActivationWhatsAppVariables::activationTemplateSid()`, `SendTherapistActivationMessageAction`, `NotificationDispatcher`, `WhatsAppChannel` (null-SID fallback) |
| `whatsapp_login_ready_template` | `SendLoginReadyMessageAction` |
| `whatsapp_otp_template` | `DispatchPasswordResetOtpJob` |
| `whatsapp_appointment_reminder_template` | `AppointmentReminderTemplateResolver` (clinic) |
| `whatsapp_appointment_reminder_private_template` | `AppointmentReminderTemplateResolver` (private) |
| `whatsapp_subscription_expiry_template` | `SendSubscriptionExpiryWhatsAppJob` |
| `whatsapp_account_locked_template` | `DispatchAccountLockoutNotificationJob` |

---

## All references found (app/, config/, database/seeders/, tests/)

### `config/services.php`

| Line | Reference | Expected pairing | Match? |
|---|---|---|---|
| 43 | `whatsapp_activation_template` → env | `theralink_user_activation` *(inferred)* | N/A — no SID in config |
| 44 | `whatsapp_login_ready_template` → env | `theralink_login_ready_v2` / `HX8a942f96…` | N/A — no SID in config |
| 45 | `whatsapp_otp_template` → env | `theralink_secure_session_otp` / `HXbd351693…` | N/A — no SID in config |
| 47–49 | `whatsapp_appointment_reminder_template` → env | `theralink_appointment_reminder` / `HXfea8bae2…` | N/A — no SID in config |
| 51–53 | `whatsapp_appointment_reminder_private_template` → env | `theralink_appointment_reminder_private` / `HX9d4f143…` | N/A — no SID in config |
| 55–57 | `whatsapp_subscription_expiry_template` → env | `theralink_subscription_expiry` / `HX3714384…` | N/A — no SID in config |
| 46 | `whatsapp_account_locked_template` → env | Not in dashboard table | Out of scope |

### `app/` — template names (no hardcoded SIDs)

| File | Line(s) | Template name | Config key paired | Name match? | SID in file? |
|---|---|---|---|---|---|
| `app/Domains/Appointments/Services/AppointmentReminderTemplateResolver.php` | 32 | `theralink_appointment_reminder` | `whatsapp_appointment_reminder_template` | ✅ | No (from config) |
| same | 36 | `theralink_appointment_reminder_private` | `whatsapp_appointment_reminder_private_template` | ✅ | No (from config) |
| `app/Domains/Subscriptions/Jobs/SendSubscriptionExpiryWhatsAppJob.php` | 121 | `theralink_subscription_expiry` | `whatsapp_subscription_expiry_template` | ✅ | No (line 107: from config) |

### `app/` — config consumers (SID from env only)

| File | Line | Config key | Template name in code? |
|---|---|---|---|
| `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php` | 65 | `whatsapp_otp_template` | No |
| `app/Core/Auth/Actions/SendLoginReadyMessageAction.php` | 37 | `whatsapp_login_ready_template` | No |
| `app/Domains/Automation/Support/ActivationWhatsAppVariables.php` | 24 | `whatsapp_activation_template` | No |
| `app/Domains/Automation/Channels/WhatsAppChannel.php` | 36 | `whatsapp_activation_template` (fallback) | No |
| `app/Core/Auth/Jobs/DispatchAccountLockoutNotificationJob.php` | 59 | `whatsapp_account_locked_template` | No |

### `database/seeders/`

**No matches** for `HX…` SIDs or `theralink_*` WhatsApp template names.

### `tests/` — real dashboard SIDs

| File | Line(s) | SID | Expected template | Match? |
|---|---|---|---|---|
| `tests/Unit/Domains/Appointments/Services/AppointmentReminderTemplateResolverTest.php` | 11, 19, 70 | `HXfea8bae2f376b88e6c789c5d7b207e7a` | `theralink_appointment_reminder` | ✅ name + SID |
| same | 12, 27, 78 | `HX9d4f143b8247ede750a24492396b45ab` | `theralink_appointment_reminder_private` | ✅ name + SID |
| `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` | 127–128, 381, 394, 411, 421, 476 | clinic + private SIDs above | paired template names in assertions | ✅ |
| `tests/Feature/Domains/Subscriptions/AutomationFeatureGatingTest.php` | 41–42 | `HXfea8bae2…`, `HX3714384…` | appointment_reminder, subscription_expiry | ✅ |
| `tests/Feature/Console/SendSubscriptionExpiryWhatsAppCommandTest.php` | 43, 70 | `HX3714384b3731ffa26888e4694293d62a` | `theralink_subscription_expiry` | ✅ SID |

### `tests/` — placeholders (not dashboard SIDs)

| File | Line(s) | Value | Notes |
|---|---|---|---|
| `tests/Feature/Auth/UnifiedActivationLifecycleTest.php` | 61–62, 179, 200, 241 | `HX_ACTIVATION_TEMPLATE`, `HX_LOGIN_READY_TEMPLATE` | Test stubs only |
| `tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php` | 129, 160, 186 | `HXtesttemplate` | Mock SID |

---

## Environment files

### `.env` (local — **not committed**; read for audit only)

| Line | Env var | Value found | Expected SID | Match? |
|---|---|---|---|---|
| 65 | `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID` | `HX996ed627706575659901a80ae54aa391` | *(unverified — `theralink_user_activation`)* | ⚠️ **Unknown SID** — not in dashboard table |
| 66 | `TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID` | `HXb0039ad04f6ec54a6f73fefff9cff5c9` | `HX8a942f96c36ed177b2fcaaa541b084c0` | ❌ **MISMATCH** |
| 67 | `TWILIO_WHATSAPP_OTP_TEMPLATE_SID` | `HXedb6f64340fe84167fef69ec4173012c` | `HXbd351693bce886c12985f91e5827652c` | ❌ **MISMATCH** |
| 68 | `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID` | `HXfea8bae2f376b88e6c789c5d7b207e7a` | `HXfea8bae2f376b88e6c789c5d7b207e7a` | ✅ |
| 69 | `TWILIO_WHATSAPP_SUBSCRIPTION_EXPIRY_TEMPLATE_SID` | `HX3714384b3731ffa26888e4694293d62a` | `HX3714384b3731ffa26888e4694293d62a` | ✅ |
| — | `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID` | *(absent)* | `HX9d4f143b8247ede750a24492396b45ab` | ❌ **MISSING** |

### `.env.example` (lines 125–139)

| Env var | Comment template name | Committed SID | Expected SID | Match? |
|---|---|---|---|---|
| `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID` | `copy_theralink_patient_activation` | *(empty)* | unverified | ⚠️ **Name drift** — comment ≠ `theralink_user_activation` |
| `TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID` | *(config key only, no template name)* | *(empty)* | `HX8a942f96…` | ⚠️ Empty; comment should name `theralink_login_ready_v2` |
| `TWILIO_WHATSAPP_OTP_TEMPLATE_SID` | `theralink_secure_session_otp` | *(empty)* | `HXbd351693…` | ⚠️ Empty (comment ✅) |
| `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID` | `theralink_appointment_reminder` | *(empty)* | `HXfea8bae2…` | ⚠️ Empty (comment ✅) |
| `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID` | `theralink_appointment_reminder_private` | *(empty)* | `HX9d4f143…` | ⚠️ Empty (comment ✅) |
| `TWILIO_WHATSAPP_SUBSCRIPTION_EXPIRY_TEMPLATE_SID` | `theralink_subscription_expiry` | `HX3714384b3731ffa26888e4694293d62a` | `HX3714384…` | ✅ |
| `TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID` | *(confirm with Najdi)* | *(empty)* | N/A | Out of dashboard scope |

### `env/.env.example`

Same as `.env.example` (lines 125–139) — identical template comments and SIDs.

### `.env.production.example` (lines 115–122)

All `TWILIO_WHATSAPP_*_TEMPLATE_SID` vars present but **empty**. No template-name comments. No committed SIDs.

### `.env.production`

**File does not exist** in the local repo. Production secrets are not auditable from this workspace.

---

## Mismatches

### ❌ Wrong SID (local `.env` vs dashboard)

| Location | Env var | Found | Expected | Template |
|---|---|---|---|---|
| `.env:66` | `TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID` | `HXb0039ad04f6ec54a6f73fefff9cff5c9` | `HX8a942f96c36ed177b2fcaaa541b084c0` | `theralink_login_ready_v2` |
| `.env:67` | `TWILIO_WHATSAPP_OTP_TEMPLATE_SID` | `HXedb6f64340fe84167fef69ec4173012c` | `HXbd351693bce886c12985f91e5827652c` | `theralink_secure_session_otp` |

### ⚠️ Unknown / unverified SID

| Location | Env var | Found | Notes |
|---|---|---|---|
| `.env:65` | `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID` | `HX996ed627706575659901a80ae54aa391` | Not in Aug 19 dashboard table. Likely maps to `theralink_user_activation` but SID must be confirmed in Twilio console before Phase 2. |

### ❌ Missing env var

| Location | Env var | Expected SID | Impact |
|---|---|---|---|
| `.env` | `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID` | `HX9d4f143b8247ede750a24492396b45ab` | Private appointment reminders fail with `template_sid_not_configured` |

### ⚠️ Comment / name drift (not SID mismatch, but pairing ambiguity)

| File | Line | Comment says | Likely actual Twilio name |
|---|---|---|---|
| `.env.example` | 126 | `copy_theralink_patient_activation` | `theralink_user_activation` *(unverified)* |
| `env/.env.example` | 126 | same | same |

No PHP file references `copy_theralink_patient_activation`, `theralink_user_activation`, `theralink_login_ready_v2`, or `theralink_secure_session_otp` by string name — only env comments and audit metadata in appointment/subscription jobs.

### ✅ Correct in repo (tests + one env example SID)

| SID | Where | Paired name |
|---|---|---|
| `HXfea8bae2f376b88e6c789c5d7b207e7a` | `.env:68`, tests | `theralink_appointment_reminder` |
| `HX9d4f143b8247ede750a24492396b45ab` | tests only | `theralink_appointment_reminder_private` |
| `HX3714384b3731ffa26888e4694293d62a` | `.env:69`, `.env.example:139`, tests | `theralink_subscription_expiry` |

### ✅ No wrong SID↔name pairing in PHP

`AppointmentReminderTemplateResolver` correctly pairs clinic/private template **names** with their respective config keys. Tests assert matching name+SID pairs. No instance found where a correct SID is attached to the wrong template name in code.

---

## Missing references

Dashboard templates with **no committed SID** anywhere in app/config/database (tests may still reference them):

| Template | Expected SID | In tests? | In any env file? |
|---|---|---|---|
| `theralink_secure_session_otp` | `HXbd351693bce886c12985f91e5827652c` | No | No |
| `theralink_login_ready_v2` | `HX8a942f96c36ed177b2fcaaa541b084c0` | No (placeholder only) | No |
| `theralink_appointment_reminder_private` | `HX9d4f143b8247ede750a24492396b45ab` | Yes | No (empty in examples; absent in `.env`) |
| `theralink_appointment_reminder` | `HXfea8bae2f376b88e6c789c5d7b207e7a` | Yes | Yes (local `.env` only) |
| `theralink_subscription_expiry` | `HX3714384b3731ffa26888e4694293d62a` | Yes | Yes (`.env` + `.env.example`) |

All five dashboard templates **are wired** via config keys and PHP consumers. Gap is **env secret values**, not missing code paths (except activation template name ambiguity).

---

## `theralink_user_activation` — separate flag

| Aspect | Finding |
|---|---|
| String `theralink_user_activation` in codebase | **Zero hits** in app/config/tests/database |
| Config key | `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID` → `whatsapp_activation_template` |
| Env comment | References `copy_theralink_patient_activation` (legacy/different name) |
| Local `.env` SID | `HX996ed627706575659901a80ae54aa391` — **not in Aug 19 dashboard table** |
| Dashboard status (per Najdi) | Ineligible for business-initiated sends; SID not confirmed in this audit |
| Phase 2 rule | Do **not** change activation handling logic; only fix SID/name string mismatches **after** Najdi confirms the correct SID in Twilio console |

---

## `theralink_secure_session_otp` — Business Verification flag

Per Najdi (Aug 19, 2026): Twilio dashboard now shows **both** "WhatsApp business initiated" and "WhatsApp user initiated" as eligible for `theralink_secure_session_otp`. This is a change from the prior "resubmitted, pending Meta Business Verification" status.

**Important:** Content approval and account-level Meta Business Verification are **separate gates**. Auth-category (business-initiated) sends may still be blocked until Business Verification is confirmed independently.

**Phase 1 action:** Flag only. **Do not** change eligibility logic or assume OTP WhatsApp is unblocked in Phase 2.

---

## VPS runtime verification

**Status:** Not performed — Cursor has no SSH access to the production VPS, and local Docker is not running (`docker compose exec app` unavailable).

**Manual step for Najdi** (run on VPS after SSH):

```bash
docker compose --env-file .env.production \
  -f docker-compose.prod.yml \
  -f docker-compose.traefik.yml \
  exec app php artisan config:show services.twilio
```

Compare output against the dashboard table for these keys:

- `whatsapp_activation_template`
- `whatsapp_login_ready_template`
- `whatsapp_otp_template`
- `whatsapp_appointment_reminder_template`
- `whatsapp_appointment_reminder_private_template`
- `whatsapp_subscription_expiry_template`

Local `.env.production` is **not present** in the repo — do not assume it matches deployed runtime values.

---

## Open questions (for Najdi before Phase 2)

1. **`theralink_user_activation` SID** — What is the current approved SID in Twilio? Does `HX996ed627706575659901a80ae54aa391` (local `.env`) or `copy_theralink_patient_activation` still apply, or was the template renamed?
2. **VPS runtime values** — Do production/staging `.env` secrets match the Aug 19 dashboard table? (Requires manual `config:show` above.)
3. **`theralink_user_activation` eligibility** — Still ineligible for business-initiated sends? If so, activation WhatsApp may fail regardless of SID sync until a separate eligibility decision is made.
4. **`theralink_secure_session_otp` + Business Verification** — Has Meta Business Verification completed for the WhatsApp sender? Content approval alone does not confirm Auth-category delivery.
5. **`TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID`** — No template in the Aug 19 dashboard table. Confirm whether a separate Twilio template exists or this path is intentionally unconfigured.
6. **Phase 2 scope for `.env.example`** — Should example files gain placeholder SIDs for OTP/login-ready/private reminder (currently only subscription expiry has a committed SID), or remain empty with comment-only guidance?

---

## Proposed Phase 2 changes (awaiting explicit approval)

Only apply after Najdi approves this audit:

| Priority | File | Change |
|---|---|---|
| 🔴 High | `.env` (local) | Set OTP SID → `HXbd351693bce886c12985f91e5827652c` |
| 🔴 High | `.env` (local) | Set login-ready SID → `HX8a942f96c36ed177b2fcaaa541b084c0` |
| 🔴 High | `.env` (local) | Add `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID=HX9d4f143b8247ede750a24492396b45ab` |
| 🔴 High | `.env.production` *(on VPS)* | Same three updates + verify activation SID after console lookup |
| ⚠️ Blocked | Activation SID | Update only after `theralink_user_activation` SID confirmed |
| Low | `.env.example` / `env/.env.example` | Fix activation comment (`copy_theralink_patient_activation` → `theralink_user_activation`?) and add `theralink_login_ready_v2` to login-ready comment |
| Info | VPS deploy | Any `.env.production` edit requires manual container restart/redeploy by Najdi via SSH |

**Explicitly out of Phase 2 scope (per instructions):**

- Changing `theralink_user_activation` handling logic
- Adding/removing OTP eligibility logic based on `secure_session_otp` dashboard status change
- Commits or pushes

---

## Phase 1 complete — awaiting approval

No files were modified except this audit document. Reply with explicit approval to proceed to Phase 2, including which rows from "Proposed Phase 2 changes" to apply and the confirmed `theralink_user_activation` SID if activation env should be updated.
