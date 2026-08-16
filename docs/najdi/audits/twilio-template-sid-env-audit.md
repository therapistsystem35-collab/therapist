# Twilio WhatsApp Template SID — Env / Config Audit

**Date:** 2026-08-16  
**Phase:** Read-only recon — no code, config, or secret changes  
**Source of truth (Twilio console):** Content Template Builder screenshot, Aug 16 2026 (provided by Najdi)

---

## Executive summary

- **`app/` contains zero hardcoded production HX SIDs** — all sends read `config('services.twilio.whatsapp_*')`.
- **Seven config keys** map to WhatsApp Content Templates; **six** appear in `.env.example` / `env/.env.example`; **`TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID` is missing** from all env examples.
- **No env example file contains the new OTP SID** `HXbd351693bce886c12985f91e5827652c`. The repo never stored a prior OTP SID either — **stale-SID risk is entirely in live staging/production `.env` secrets**, which this audit did not read.
- **OTP template naming drift:** `.env.example` comments reference `theralink_password_reset_otp`, but the current Twilio template is **`theralink_secure_session_otp`**. The wired config key is `whatsapp_otp_template` → `DispatchPasswordResetOtpJob` (forgot-password WhatsApp path).
- **`theralink_login_passw_v2` / `theralink_login_pass_v2` has no config key** — forgot-password WhatsApp uses `TWILIO_WHATSAPP_OTP_TEMPLATE_SID` only; email OTP uses Laravel mail, not Twilio.
- **Templates in Twilio console with no screenshot confirmation** (`theralink_user_activation`, account-lockout template, `login_pass*` variants) must be verified manually in the paginated Twilio list — this audit cannot call the Twilio API.

---

## 1. Config keys (`config/services.php`)

All under `config('services.twilio.*')`:

| Config key | Env var | Default in config | Call site(s) |
|---|---|---|---|
| `whatsapp_activation_template` | `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID` | none (null if unset) | `ActivationWhatsAppVariables::activationTemplateSid()`, `SendTherapistActivationMessageAction`, `NotificationDispatcher::sendActivationMessage()`, `WhatsAppChannel` fallback when `contentSid` null |
| `whatsapp_login_ready_template` | `TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID` | `''` | `SendLoginReadyMessageAction` |
| `whatsapp_otp_template` | `TWILIO_WHATSAPP_OTP_TEMPLATE_SID` | none | `DispatchPasswordResetOtpJob` (phone forgot-password) |
| `whatsapp_account_locked_template` | `TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID` | `''` | `DispatchAccountLockoutNotificationJob` |
| `whatsapp_appointment_reminder_template` | `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID` | `''` | `AppointmentReminderTemplateResolver` (clinic) |
| `whatsapp_appointment_reminder_private_template` | `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID` | `''` | `AppointmentReminderTemplateResolver` (private) |
| `whatsapp_subscription_expiry_template` | `TWILIO_WHATSAPP_SUBSCRIPTION_EXPIRY_TEMPLATE_SID` | `''` | `SendSubscriptionExpiryWhatsAppJob` |

Supporting Twilio env (not template SIDs): `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN`, `TWILIO_FROM_NUMBER`, `TWILIO_WHATSAPP_FROM`.

---

## 2. Env example files (no secrets read)

### `.env.example` / `env/.env.example` (identical Twilio block)

| Env var | Comment in file | Value in example |
|---|---|---|
| `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID` | `copy_theralink_patient_activation` — patient + therapist token onboarding | *(empty)* |
| `TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID` | admin password on create → `/login` URL | *(empty)* |
| `TWILIO_WHATSAPP_OTP_TEMPLATE_SID` | **`theralink_password_reset_otp`** — forgot-password OTP | *(empty)* |
| `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID` | `theralink_appointment_reminder` | *(empty)* |
| `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID` | `theralink_appointment_reminder_private` | *(empty)* |
| `TWILIO_WHATSAPP_SUBSCRIPTION_EXPIRY_TEMPLATE_SID` | `theralink_subscription_expiry` | `HX3714384b3731ffa26888e4694293d62a` |

**Not listed:** `TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID`

### `.env.production.example` gaps

Lists activation, login-ready, OTP, clinic reminder, subscription expiry — **missing**:

- `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID`
- `TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID`

All listed vars are empty placeholders (no SIDs committed).

---

## 3. Mapping table — config → Twilio console

Twilio console reference (Aug 16 2026 screenshot):

| Template name (Twilio) | Console SID | Business-initiated eligibility |
|---|---|---|
| `theralink_secure_session_otp` | `HXbd351693bce886c12985f91e5827652c` | pending (info); user-initiated eligible |
| `theralink_appointment_reminder_private` | `HX9d4f143b8247ede750a24492396b45ab` | pending; user-initiated eligible |
| `theralink_login_ready_v2` | `HX8a942f96c36ed177b2fcaaa541b084c0` | both eligible |
| `theralink_subscription_expiry` | `HX3714384b3731ffa26888e4694293d62a` | both eligible |
| `theralink_appointment_reminder` | `HXfea8bae2f376b88e6c789c5d7b207e7a` | both eligible |

| Config key | Intended Twilio template (from code + comments) | SID in `.env.example` | Console SID (Aug 16) | Status |
|---|---|---|---|---|
| `whatsapp_activation_template` | **`theralink_user_activation`** (inferred — comment says `copy_theralink_patient_activation`; not in screenshot) | *(empty)* | **Not in screenshot — verify in Twilio list** | **UNVERIFIED** — Najdi must confirm SID in console; env example has no placeholder SID |
| `whatsapp_login_ready_template` | `theralink_login_ready_v2` | *(empty)* | `HX8a942f96c36ed177b2fcaaa541b084c0` | **MATCH** (console); **MISSING SID IN ENV.EXAMPLE** — Najdi must paste into live `.env` |
| `whatsapp_otp_template` | **`theralink_secure_session_otp`** (console name; **comment wrongly says `theralink_password_reset_otp`**) | *(empty)* | `HXbd351693bce886c12985f91e5827652c` | **⚠️ STALE SID RISK** — new resubmit SID **not present anywhere in repo**; live `.env` may still hold pre–Aug 16 SID. **Comment/name drift** vs console. |
| `whatsapp_account_locked_template` | Unknown template name (no comment in repo) | **MISSING FROM ENV.EXAMPLE** | **Not in screenshot — verify in Twilio list** | **UNVERIFIED** — wired in code (`DispatchAccountLockoutNotificationJob`) |
| `whatsapp_appointment_reminder_template` | `theralink_appointment_reminder` | *(empty)* | `HXfea8bae2f376b88e6c789c5d7b207e7a` | **MATCH** (console); tests use same SID; env example empty |
| `whatsapp_appointment_reminder_private_template` | `theralink_appointment_reminder_private` | *(empty)* | `HX9d4f143b8247ede750a24492396b45ab` | **MATCH** (console); tests use same SID; env example empty |
| `whatsapp_subscription_expiry_template` | `theralink_subscription_expiry` | `HX3714384b3731ffa26888e4694293d62a` | `HX3714384b3731ffa26888e4694293d62a` | **MATCH** |

---

## 4. OTP / `theralink_secure_session_otp` — explicit check

### Does `whatsapp_otp_template` map to `theralink_secure_session_otp`?

**Functionally yes, by intent** — it is the **only** OTP template config key, used exclusively by:

```65:65:app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php
                    contentSid: (string) config('services.twilio.whatsapp_otp_template'),
```

Flow: `PasswordRecoveryService::initiatePhoneRecovery()` → channel `'whatsapp'` → `DispatchPasswordResetOtpJob` → variable `{"1": "<6-digit OTP>"}`.

Email forgot-password does **not** use this template — it uses `ResetPasswordNotification` (mail channel) when the user submits an email-shaped input.

### Stale SID risk after Aug 16 resubmit

| Evidence | Finding |
|---|---|
| Grep for `HXbd351693bce886c12985f91e5827652c` | **Zero hits** in entire repo |
| Grep for any OTP HX SID in `.env.example` | **None** — var is always empty |
| Prior SID in codebase/docs | **None found** — cannot prove what production currently holds |
| `.env.example` comment | Still says `theralink_password_reset_otp`, not `theralink_secure_session_otp` |

**Conclusion:** If staging/production `.env` was set before the Aug 16 resubmit, **`TWILIO_WHATSAPP_OTP_TEMPLATE_SID` is the highest-priority manual update** — wrong SID fails silently at Twilio API layer (`MessageDeliveryException` → OTP cleared, audit `password_recovery.whatsapp_delivery_failed`).

**Eligibility note:** Console shows business-initiated **pending** for this template. Outbound forgot-password OTP is business-initiated — confirm approval status before relying on WhatsApp delivery in production.

---

## 5. Forgot-password / `theralink_login_passw_v2` — wiring check

| Question | Answer |
|---|---|
| Config key for `login_passw_v2` / `login_pass_v2`? | **None** — no `whatsapp_*` key references this name |
| What sends forgot-password OTP on WhatsApp? | `TWILIO_WHATSAPP_OTP_TEMPLATE_SID` → `whatsapp_otp_template` |
| Email fallback? | **Yes** — same job, `$channel === 'email'` → `ResetPasswordNotification` |
| Is `login_passw_v2` wired? | **No** — if it still exists in Twilio, it is **orphaned** unless Najdi maps OTP env to a different template name intentionally |

Najdi should check Twilio console for `theralink_login_passw_v2` / `theralink_login_pass_v2` status (Rejected / resubmitted / renamed). The app does not reference either name in PHP.

---

## 6. Hardcoded SIDs outside config

| Location | Hardcoded HX SIDs? |
|---|---|
| `app/` | **None** |
| `tests/` | Stub SIDs only (see §7) — not production values except where tests mirror console for reminder/subscription |
| `docs/najdi/audits/` | Reference SIDs in audit write-ups (documentation only) |

**One outdated doc claim:** `docs/[12] najdi/audits/appointment-reminder-design.md` states `.env.example` contains `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID=HXfea8bae2f376b88e6c789c5d7b207e7a` — **current `.env.example` has that var empty** (only subscription expiry has a committed SID).

---

## 7. Test stubs (`services.twilio.whatsapp_*`)

Tests use fake or console-matching SIDs; **do not need to match production**, but note which template each represents:

| File | Config stub | Represents |
|---|---|---|
| `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` | `HXfea8bae2…`, `HX9d4f143b…` | Clinic + private appointment reminders |
| `tests/Unit/Domains/Appointments/Services/AppointmentReminderTemplateResolverTest.php` | same | Resolver unit tests |
| `tests/Feature/Domains/Subscriptions/AutomationFeatureGatingTest.php` | clinic reminder + `HX3714384b…` | Reminder gating + subscription expiry |
| `tests/Feature/Console/SendSubscriptionExpiryWhatsAppCommandTest.php` | `HX3714384b…` | Subscription expiry command |
| `tests/Feature/Auth/UnifiedActivationLifecycleTest.php` | `HX_ACTIVATION_TEMPLATE`, `HX_LOGIN_READY_TEMPLATE` | Placeholder — not real SIDs |
| `tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php` | `HXtesttemplate` | Placeholder activation |

**No feature test** stubs `whatsapp_otp_template` with a real SID.

---

## 8. Templates referenced in code but not in Aug 16 screenshot

| Template (inferred / historical) | Config / usage | Action for Najdi |
|---|---|---|
| **`theralink_user_activation`** (activation onboarding) | `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID` | Find current SID in Twilio; paste into staging/prod `.env`; confirm business-initiated eligibility (prior recon noted "not eligible" for business-initiated) |
| **Account lockout template** (name unknown) | `TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID` | Find template in Twilio; add to `.env` if lockout WhatsApp is desired; var missing from `.env.example` today |
| **`theralink_login_passw_v2` / `theralink_login_pass_v2`** | **Not wired** | Confirm in console whether obsolete; app uses `theralink_secure_session_otp` via OTP env var instead |
| **`theralink_password_reset_otp`** (comment only) | Comment in `.env.example` | Likely **renamed** to `theralink_secure_session_otp` — update comments when Najdi edits env examples |

---

## 9. Templates in Twilio console with weak / no code wiring

| Console template (Aug 16 screenshot) | Code wiring |
|---|---|
| `theralink_secure_session_otp` | ✅ `whatsapp_otp_template` |
| `theralink_appointment_reminder` | ✅ `whatsapp_appointment_reminder_template` |
| `theralink_appointment_reminder_private` | ✅ `whatsapp_appointment_reminder_private_template` |
| `theralink_login_ready_v2` | ✅ `whatsapp_login_ready_template` |
| `theralink_subscription_expiry` | ✅ `whatsapp_subscription_expiry_template` |
| *(not in screenshot)* activation template | ✅ `whatsapp_activation_template` — SID must be looked up manually |
| *(not in screenshot)* account lockout | ✅ `whatsapp_account_locked_template` — template name/SID unknown |
| `theralink_login_passw_v2` *(if still in account)* | ❌ **Not wired** — superseded by OTP key pointing at `secure_session_otp` per current console |

---

## 10. Manual checklist for Najdi (staging + production `.env`)

Do **not** commit these values — verify each var in live secrets and paste the **current** console SID.

| # | Env var | Correct SID (Aug 16 console) | Priority |
|---|---|---|---|
| 1 | `TWILIO_WHATSAPP_OTP_TEMPLATE_SID` | `HXbd351693bce886c12985f91e5827652c` (`theralink_secure_session_otp`) | **🔴 High** — just resubmitted; stale SID breaks forgot-password WhatsApp |
| 2 | `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID` | *(look up `theralink_user_activation` in console)* | **🔴 High** — onboarding token WhatsApp |
| 3 | `TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID` | `HX8a942f96c36ed177b2fcaaa541b084c0` | Medium — admin-password create |
| 4 | `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID` | `HXfea8bae2f376b88e6c789c5d7b207e7a` | Medium — clinic reminders |
| 5 | `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID` | `HX9d4f143b8247ede750a24492396b45ab` | **🔴 High if private appointments used** — empty SID → `reminder.failed_final` |
| 6 | `TWILIO_WHATSAPP_SUBSCRIPTION_EXPIRY_TEMPLATE_SID` | `HX3714384b3731ffa26888e4694293d62a` | Medium — likely already correct |
| 7 | `TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID` | *(look up lockout template in console)* | Low unless lockout WhatsApp enabled |
| 8 | `TWILIO_WHATSAPP_FROM` | Production sender (not sandbox) | Required for all sends |

**Post-update smoke checks (manual):**

- [ ] Forgot-password with phone → OTP WhatsApp arrives (`password_recovery.otp_sent` audit)
- [ ] Token-path patient/therapist activation → activation template
- [ ] Admin-password create → login-ready template
- [ ] Clinic appointment reminder (24h job)
- [ ] Private appointment reminder
- [ ] Subscription expiry command/job (if enabled)
- [ ] Account lockout after failed logins (if template configured)

---

## 11. Eligibility flags (operational, not SID)

From Aug 16 screenshot — business-initiated **pending** on:

- `theralink_secure_session_otp`
- `theralink_appointment_reminder_private`

Until Twilio approves business-initiated, outbound sends may fail even with a **correct SID**. Clinic reminder, login-ready, and subscription expiry show both eligible.

---

## Stop gate

Recon complete. **No env/config/code changes made.** Najdi must manually update live `.env` secrets and verify orphan/rejected templates (`theralink_user_activation`, `login_pass*`) directly in the Twilio Content Template Builder list.

---

## Addendum — env example drift fixes applied (2026-08-16)

Following this audit, four documentation-only fixes were applied (no live `.env`, no PHP, no config changes): (1) `.env.example` and `env/.env.example` — OTP comment corrected from `theralink_password_reset_otp` to `theralink_secure_session_otp` with `{{1}} = 6-digit code`; (2) same files — added missing `TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID=` with a Najdi-confirm placeholder comment (no Twilio template name found in repo); (3) `.env.production.example` — added `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID=` and `TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID=`; (4) `docs/[12] najdi/audits/appointment-reminder-design.md` — corrected the false claim that clinic reminder SID is committed in `.env.example`. Live staging/production secrets remain Najdi’s manual action.
