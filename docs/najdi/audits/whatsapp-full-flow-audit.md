# WhatsApp Full Backend Flow Audit — Phase 1 Recon

**Date:** 2026-08-19  
**Scope:** Read-only recon — config layer + end-to-end send paths for the 5 approved Twilio Content Templates.  
**Workspace branch audited:** `dev` (commit `52bd1538`). Production deploys from `main`.  
**Phase 1 status:** Complete. No code, config, env, merge, or cherry-pick changes made (this document only).

**Dashboard source of truth (Aug 19, 2026):**

| Template Name | SID |
|---|---|
| `theralink_secure_session_otp` | `HXbd351693bce886c12985f91e5827652c` |
| `theralink_appointment_reminder_private` | `HX9d4f143b8247ede750a24492396b45ab` |
| `theralink_login_ready_v2` | `HX8a942f96c36ed177b2fcaaa541b084c0` |
| `theralink_subscription_expiry` | `HX3714384b3731ffa26888e4694293d62a` |
| `theralink_appointment_reminder` | `HXfea8bae2f376b88e6c789c5d7b207e7a` |

**Out of scope (documented only):** `theralink_user_activation` / `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID`, `whatsapp_account_locked_template`, full `main`↔`dev` reconciliation.

---

## Executive summary

| Finding | Severity | Where |
|---|---|---|
| **`main` missing `whatsapp_appointment_reminder_private_template` config key** — production env var unused | 🔴 High | `config/services.php` on `main` |
| **`main` always sends clinic reminder SID for all appointments** — no location-based selection | 🔴 High | `AppointmentReminderService` on `main` |
| **`dev` has full private-reminder wiring** (config + resolver + service + tests) in commit `0f354e17` | ✅ Ready on `dev`, not on `main` | See Phase 1A |
| All 5 dashboard templates wired on **`dev`** config | ✅ | `config/services.php` |
| OTP + login-ready: config → consumer path correct on both branches | ✅ | See per-template traces |
| OTP + login-ready: **no test asserts dashboard SIDs or OTP variable payload** | ⚠️ Medium | Test coverage gap |
| Activation SID points at non-dashboard template | 🔴 Separate issue | Documented §C (activation) |
| Account lockout template wired in code, not on dashboard | ⚠️ Separate issue | Documented §B |

**Critical insight:** Adding only the 4-line config mapping to `main` is **necessary but not sufficient**. Production also lacks `AppointmentReminderTemplateResolver`, the `AppointmentReminderService` location-based send logic, provider binding, and enriched `reminder.failed_final` audits — all introduced in `0f354e17`. Without those, private appointments on production still receive the **clinic** template SID.

---

## Phase 1A — Branch / commit reconciliation

### Commit `0f354e17` inspection

```
git show 0f354e17 --stat
```

**Commit message:** "Add clinic/private reminder templates and enrich failed_final audit payloads."

**18 files changed** (+1826 / −14). Not self-contained to config alone.

| Area | Files |
|---|---|
| **Config (target fix)** | `config/services.php` (+4 lines: `whatsapp_appointment_reminder_private_template`) |
| **Runtime (required for fix to work)** | `AppointmentReminderTemplateResolver.php`, `IAppointmentReminderTemplateResolver.php`, `AppointmentReminderTemplateData.php`, `AppointmentReminderService.php`, `AppointmentServiceProvider.php` |
| **Env examples** | `.env.example`, `.env.production.example`, `env/.env.example` |
| **Tests** | `AppointmentReminderTemplateResolverTest.php`, `AppointmentReminderTest.php` (extended) |
| **Docs only** | 7 audit/design markdown files |

**`config/services.php` diff in `0f354e17` (exact change):**

```php
'whatsapp_appointment_reminder_private_template' => env(
    'TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID',
    '',
),
```

**Entanglement assessment:** The config hunk is **isolated** (cherry-pickable alone). The commit is **functionally entangled** — the config key is consumed only by `AppointmentReminderTemplateResolver`, which does not exist on `main`. The `failed_final` audit enrichment is bundled in `AppointmentReminderService::recordFinalFailure()` but is independent of the config key.

### Commits on `dev` touching target files that `main` lacks

```
git log main..dev --oneline -- config/services.php .env.example .env.production.example env/.env.example
```

| Commit | Files | Relevance |
|---|---|---|
| `0f354e17` | `config/services.php`, all 3 env examples, `env/.env.example` | **Primary** — private reminder config + env vars + OTP comment fixes + account-lockout env var |
| `e8d4cab1` | `.env.example`, `.env.production.example`, `env/.env.example` | **Unrelated** — `CONTACT_TO_EMAIL` / phone only (no Twilio changes) |
| `30379fb6` | merge commit | No direct file changes |

### `main` vs `dev` divergence (target files only)

#### `config/services.php`

| Key | `main` | `dev` |
|---|---|---|
| `whatsapp_appointment_reminder_private_template` | ❌ Missing | ✅ Present |
| Inline template-name comments (Aug 2026) | ❌ | ✅ |
| All other `whatsapp_*_template` keys | ✅ Same 6 keys | ✅ Same 7 keys |

#### `.env.example`

| Var | `main` | `dev` |
|---|---|---|
| `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID` | ❌ | ✅ + SID + comment |
| `TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID` | ❌ | ✅ (empty, with comment) |
| OTP comment | `theralink_password_reset_otp` | `theralink_secure_session_otp` |
| Login-ready comment | generic | `theralink_login_ready_v2` |
| Dashboard SIDs committed | subscription expiry only | all 5 active templates |
| Contact fields | old email | `info@theralink.cloud` + phone (`e8d4cab1`) |

#### `.env.production.example`

| Var | `main` | `dev` |
|---|---|---|
| Private reminder SID | ❌ | ✅ |
| Account lockout SID | ❌ | ✅ |
| Template comments + SIDs for 5 templates | ❌ (all empty) | ✅ |
| Contact fields | empty / old | `e8d4cab1` changes |

#### `env/.env.example`

Same pattern as `.env.example` — private reminder + account lockout added in `0f354e17`; contact changes in `e8d4cab1`.

### Recommendation (Phase 2 config + runtime fix)

**Do not cherry-pick `0f354e17` wholesale** — it bundles 7 doc files and env-example SID commits Najdi may want to review separately.

**Recommended approach:**

1. **Selective port from `0f354e17` to `main`** (single focused PR on `main`, not wholesale `dev` merge):
   - `config/services.php` — private template mapping (+ optional comment block from `dev`)
   - `app/Domains/Appointments/` — resolver interface, DTO, resolver, service changes, provider binding
   - `tests/Unit/Domains/Appointments/Services/AppointmentReminderTemplateResolverTest.php`
   - `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` — private-template + enriched `failed_final` cases only
   - `.env.example`, `.env.production.example`, `env/.env.example` — Twilio-related hunks from `0f354e17` only (exclude `e8d4cab1` contact lines unless separately approved)

2. **Do not** pull unrelated `dev` commits (`8596295c`, `b053e491`, UI theming, etc.).

3. **Alternative (lower preference):** Fresh reimplementation mirroring `dev` — same diff, no cherry-pick metadata. Higher review cost, zero functional difference.

4. **Insufficient fix (reject as standalone):** Config-only 4-line add to `main` without resolver/service — env var would load but **never be read** on `main` today.

---

## Phase 1B — Config layer audit

### All `whatsapp_*_template` keys (`dev` / workspace)

| Config key | Env var | Default | Dashboard template |
|---|---|---|---|
| `whatsapp_activation_template` | `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID` | none | ❌ Not on dashboard (`theralink_user_activation` unconfirmed) |
| `whatsapp_login_ready_template` | `TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID` | `''` | ✅ `theralink_login_ready_v2` |
| `whatsapp_otp_template` | `TWILIO_WHATSAPP_OTP_TEMPLATE_SID` | none | ✅ `theralink_secure_session_otp` |
| `whatsapp_account_locked_template` | `TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID` | `''` | ❌ Not on dashboard |
| `whatsapp_appointment_reminder_template` | `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID` | `''` | ✅ `theralink_appointment_reminder` |
| `whatsapp_appointment_reminder_private_template` | `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID` | `''` | ✅ `theralink_appointment_reminder_private` |
| `whatsapp_subscription_expiry_template` | `TWILIO_WHATSAPP_SUBSCRIPTION_EXPIRY_TEMPLATE_SID` | `''` | ✅ `theralink_subscription_expiry` |

### 5 active dashboard templates — config coverage

| Template | Config key on `dev` | Config key on `main` | Gap |
|---|---|---|---|
| `theralink_appointment_reminder` | ✅ | ✅ | None |
| `theralink_appointment_reminder_private` | ✅ | ❌ | **Known gap** |
| `theralink_secure_session_otp` | ✅ | ✅ | None |
| `theralink_login_ready_v2` | ✅ | ✅ | None |
| `theralink_subscription_expiry` | ✅ | ✅ | None |

### `whatsapp_account_locked_template` (out of scope — document only)

| Item | Detail |
|---|---|
| **Consumer** | `DispatchAccountLockoutNotificationJob` (`app/Core/Auth/Jobs/DispatchAccountLockoutNotificationJob.php:59`) |
| **Variables** | `[]` (empty — implies static-body template or body-only fallback; `WhatsAppChannel` still requires non-empty `contentSid`) |
| **Body fallback** | Plain-text body set on `MessageData` but ignored when `contentSid` is used |
| **Dashboard** | No matching template confirmed |
| **Env examples** | Present on `dev` (`TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID=`); absent on `main` |

### `whatsapp_activation_template` (separate open issue — document only)

| Item | Detail |
|---|---|
| **Production env** | `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID=HX3ca4ec2e0f1d0c87394bb60d9f25079e` (per Najdi — **not on Twilio dashboard**) |
| **Consumers** | `ActivationWhatsAppVariables::activationTemplateSid()`, `SendTherapistActivationMessageAction`, `NotificationDispatcher::sendActivationMessage()`, `WhatsAppChannel` (fallback when `MessageData.contentSid` is null) |
| **Variable** | `{{1}}` = activation URL (from `ActivationWhatsAppVariables::fromActivationUrl()`) |
| **Action** | Do not replace SID in this task |

---

## Phase 1C — Per-template full flow trace

Shared Twilio API path — all templates flow through `WhatsAppChannel::send()`:

```php
$this->resolveClient()->messages->create($toWhatsapp, [
    'from' => $fromWhatsapp,
    'contentSid' => $contentSid,
    'contentVariables' => json_encode($variables, JSON_THROW_ON_ERROR),
]);
```

On `TwilioException`: log `whatsapp.send_failed` to `logbull` → wrap in `MessageDeliveryException`.

---

### 1. `theralink_appointment_reminder` (clinic)

| Layer | Detail |
|---|---|
| **Config key** | `services.twilio.whatsapp_appointment_reminder_template` |
| **Consumer (`dev`)** | `AppointmentReminderTemplateResolver` → `AppointmentReminderService::send()` |
| **Consumer (`main`)** | `AppointmentReminderService::send()` reads config directly (always clinic SID) |
| **Trigger** | `SendAppointmentReminderJob` (queued, 24h before appointment) |
| **Selection logic (`dev`)** | `AppointmentLocationType::Clinic` → clinic config key |
| **Selection logic (`main`)** | **No selection** — clinic SID for all `location_type` values |
| **Variables passed** | `'1'` recipient name, `'2'` time (`g:i A`), `'3'` therapist name (fallback `'Therapist'`) |
| **Repo source for variables** | `.env.example` comments; `AppointmentReminderTest` asserts exact payload |
| **Template body verification** | ⚠️ **Manual Twilio Console check required** — repo documents 3 positional vars; approved body text not stored in repo |
| **Error handling** | Job: 3 tries, backoff `[60, 300]` → `recordFinalFailure` → audit `reminder.failed_final` + Log error. Missing SID on `dev`: throws before send; `failure_reason: template_sid_not_configured` |
| **Rate limiting** | **None** at Twilio/sender level. One reminder per appointment (idempotent via `markSentIfCurrent`). Not subject to activation limits (30/hr, 3/15min) |
| **Test coverage** | ✅ Strong — `AppointmentReminderTemplateResolverTest`, `AppointmentReminderTest` (clinic send, retry/fail, variables, audit metadata). `AutomationFeatureGatingTest` references SID |

**Risk on production (`main`):** Private/home visits get clinic template content — wrong template body if private template differs in Twilio (likely does, given separate approval).

---

### 2. `theralink_appointment_reminder_private`

| Layer | Detail |
|---|---|
| **Config key** | `services.twilio.whatsapp_appointment_reminder_private_template` |
| **Consumer (`dev`)** | `AppointmentReminderTemplateResolver` when `location_type === Private` |
| **Consumer (`main`)** | **None** — config key missing; service ignores `location_type` |
| **Selection logic (`dev`)** | `AppointmentLocationType::Private` only. Enum has exactly `clinic` \| `private` — exhaustive `match`, no default fallback. **Does not fall back** to clinic SID when private SID empty — throws `MessageDeliveryException` |
| **Variables passed** | Same 3 vars as clinic (`'1'` name, `'2'` time, `'3'` therapist) |
| **Template body verification** | ⚠️ Manual Console check — repo assumes same 3-var shape as clinic |
| **Error handling** | Same job retry path. Enriched `reminder.failed_final` on `dev` includes `template`, `content_sid`, `location_type`, `failure_reason` |
| **Rate limiting** | Same as clinic — none beyond per-appointment dedup |
| **Test coverage** | ✅ On `dev` only — private SID selection, send path, missing-SID `failed_final`. **Zero coverage on `main`** (code absent) |

**Production state:** Env var may be set (Najdi confirmed) but **unused** — double failure mode.

---

### 3. `theralink_secure_session_otp`

| Layer | Detail |
|---|---|
| **Config key** | `services.twilio.whatsapp_otp_template` |
| **Consumer** | `DispatchPasswordResetOtpJob` (phone forgot-password path only) |
| **Trigger** | `PasswordRecoveryService::initiatePhoneRecovery()` → dispatch after OTP persisted |
| **Variables passed** | `'1' => $plainOtp` (6-digit string) |
| **Repo source** | `.env.example`: `# {{1}} = 6-digit code` |
| **Template body verification** | ⚠️ Manual Console check — variable count/order assumed from env comment |
| **Error handling** | Catch `MessageDeliveryException` → `RateLimiter::clear` → clear OTP fields → `Log::error` → audit `password_recovery.whatsapp_delivery_failed` → **silent return** (no rethrow). User sees generic "code sent" shape from controller |
| **Rate limiting** | **Per-user OTP throttle:** 3 sends / hour (`PasswordRecoveryService::MAX_OTP_SENDS_PER_HOUR`, key `password-reset-otp:{userId}`). **Not** activation sender (30/hr) or patient (3/15min) limits. Subscription gating explicitly bypassed (`AutomationFeatureGatingTest`) |
| **Test coverage** | ⚠️ **Partial** — delivery failure + audit (`PasswordResetTest`, `PasswordRecoveryNoEmailTest`), rate limit on email resend path (`PasswordResetOtpResendTest`), feature-gating smoke (`AutomationFeatureGatingTest` mocks `send` once). **No test asserts `contentSid` from config, dashboard SID, or `variables['1']` OTP value** |

---

### 4. `theralink_login_ready_v2`

| Layer | Detail |
|---|---|
| **Config key** | `services.twilio.whatsapp_login_ready_template` |
| **Consumer** | `SendLoginReadyMessageAction` |
| **Triggers** | `AdminCreatePatientAction` (admin sets password on create), `TherapistService` (therapist create with admin password) |
| **Variables passed** | `'1' => rtrim(config('app.url'), '/').'/login'` |
| **Repo source** | `.env.example` comment; `UnifiedActivationLifecycleTest` asserts full URL |
| **Template body verification** | ⚠️ Manual Console check |
| **Error handling** | Catch `MessageDeliveryException` → `logbull` `patient.login_ready_message_failed` → **silent return**. Success → audit `therapist.login_ready_message_sent` or `patient.login_ready_message_sent` |
| **Rate limiting** | **None** — no `RateLimiter`, no activation service wrapper |
| **Test coverage** | ⚠️ **Behavioral but placeholder SID** — `UnifiedActivationLifecycleTest` uses `HX_LOGIN_READY_TEMPLATE`, asserts variable `'1'` URL for therapist + patient admin-password paths. **No dashboard SID `HX8a942f96…` in tests** |

---

### 5. `theralink_subscription_expiry`

| Layer | Detail |
|---|---|
| **Config key** | `services.twilio.whatsapp_subscription_expiry_template` |
| **Consumer** | `SendSubscriptionExpiryWhatsAppJob` |
| **Trigger** | `SendSubscriptionExpiryWhatsAppCommand` (scheduled) |
| **Variables passed** | `'1' => therapist full name` (fallback `'Therapist'`) |
| **Hardcoded audit template name** | `'theralink_subscription_expiry'` in job audit payload (line 121) |
| **Template body verification** | ⚠️ Manual Console check |
| **Gating** | Strict window: subscription ends tomorrow, `< 24h`, not blocked, captured timestamp match |
| **Error handling** | Throwable → `markFailedBestEffort` + `logbull` `therapist.subscription_expiry_whatsapp_failed`. No queue retries (`tries = 1`) |
| **Rate limiting** | **Dedup via DB** (`SubscriptionExpiryWhatsAppDelivery`) — one send per therapist + captured expiry. No Twilio sender throttle |
| **Test coverage** | ✅ Strong — `SendSubscriptionExpiryWhatsAppCommandTest` asserts SID, variables, window rules, dedup, failure path. `AutomationFeatureGatingTest` includes SID in config |

---

## Phase 1D — Test coverage matrix

| Template | Resolver/unit | Feature send path | Dashboard SID in tests | Variable payload asserted |
|---|---|---|---|---|
| `theralink_appointment_reminder` | ✅ `AppointmentReminderTemplateResolverTest` | ✅ `AppointmentReminderTest` | ✅ `HXfea8bae2…` | ✅ |
| `theralink_appointment_reminder_private` | ✅ (dev only) | ✅ (dev only) | ✅ `HX9d4f143…` | ✅ |
| `theralink_secure_session_otp` | — | ⚠️ Mock-only / failure paths | ❌ | ❌ |
| `theralink_login_ready_v2` | — | ⚠️ `UnifiedActivationLifecycleTest` | ❌ (placeholder) | ✅ URL only |
| `theralink_subscription_expiry` | — | ✅ `SendSubscriptionExpiryWhatsAppCommandTest` | ✅ `HX3714384…` | ✅ |

**Additional tests touching WhatsApp (not template-specific):** `PasswordResetTest`, `PasswordResetOtpResendTest`, `AutomationFeatureGatingTest`, `ActivationScaffoldingTest`, `PatientActivationRateLimitTest`, `TherapistActivationMessageTest`.

---

## Phase 1E — Rate limiting cross-reference

| Flow | 30 sends/hr/sender | 3 sends/15min/patient | Other limits |
|---|---|---|---|
| Patient activation (`AccountActivationService`) | ✅ | ✅ | Wired via `SendPatientActivationAction` |
| Therapist auto-activation (`SendTherapistActivationMessageAction`) | ❌ | ❌ | **Bypasses** `AccountActivationService` rate checks — known gap |
| Admin activation resend UI | ✅ / ❌ varies by entry point | ✅ for patient portal paths | TherapistDetails resend uses activation service |
| Password reset OTP (WhatsApp) | ❌ | ❌ | **3 sends/hr per user** (`password-reset-otp:{id}`) |
| Login-ready | ❌ | ❌ | None |
| Appointment reminders | ❌ | ❌ | One shot per appointment |
| Subscription expiry | ❌ | ❌ | DB dedup only |

---

## Newly discovered gaps / risks

1. **Production private reminders broken twice over:** missing config key **and** missing location-based selection logic on `main`.
2. **Config-only Phase 2 would be a no-op on `main`** until resolver/service are deployed.
3. **`WhatsAppChannel` activation fallback:** if any caller passes empty `contentSid`, channel falls back to `whatsapp_activation_template` — risky given activation SID is invalid on dashboard.
4. **OTP tests gap:** production could ship wrong SID or variable order with no test regression signal.
5. **Login-ready has no rate limit** — low volume path today, but unbounded admin create/resend theoretically possible.
6. **Template body text unverified in repo** for all 5 templates — variable order is documented in env comments/tests but must be confirmed against Twilio Console approved bodies before blaming provider rejections on code.

---

## Phase 2 — Recommended fix list (pending Najdi approval)

Priority order:

| # | Item | Scope | Method |
|---|---|---|---|
| 1 | Port **full appointment private-reminder runtime** from `0f354e17` to `main` | config + resolver + service + provider + tests | Selective file port (not whole commit) |
| 2 | Add `whatsapp_appointment_reminder_private_template` to `main` `config/services.php` | config | Included in #1 |
| 3 | Sync Twilio env example vars/comments from `0f354e17` | `.env.example`, `.env.production.example`, `env/.env.example` | Same PR or follow-up; **exclude** `e8d4cab1` contact hunks unless approved |
| 4 | Deploy + `config:cache` refresh on VPS | ops | Najdi |
| 5 | *(Optional, if approved)* OTP send path test asserting config SID + `variables['1']` | test | New Pest case |
| 6 | *(Optional, if approved)* Login-ready test using dashboard SID `HX8a942f96…` | test | Update placeholder in `UnifiedActivationLifecycleTest` |
| 7 | **Do not fix** activation SID, account lockout template, therapist activation rate limit | — | Separate tasks |

---

## Explicit non-actions (confirmed)

- ❌ No changes to `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID` / `theralink_user_activation`
- ❌ No changes to `whatsapp_account_locked_template`
- ❌ No wholesale `dev` → `main` merge
- ❌ No commits or pushes by Cursor
- ❌ No `.env` / production secret edits

---

**Phase 1 complete. Awaiting explicit approval of items 1–4 (minimum) before Phase 2 implementation.**
