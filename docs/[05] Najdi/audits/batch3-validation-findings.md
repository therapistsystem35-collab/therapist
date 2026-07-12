# Batch 3 — Validation Audit Findings (Phase 0)

**Date:** 2026-07-02  
**Scope:** Admin therapist create/edit, therapist details storage quota, subscription plans CRUD, system settings  
**Status:** Phase 1 complete — all 12 validation fixes implemented  
**Baseline tests (Batch 2):** **1470 passed, 0 failed**  
**Phase 1 final tests:** **1486 passed, 0 failed** (+16 new tests in `Batch3ValidationFixesTest.php`; 2 existing tests updated for stricter domain guards)

---

## Executive Summary

Batch 3 admin surfaces are **more mature than Batches 1–2** at the Livewire layer — therapist create and therapist-details edit already carry substantial inline rules, and subscription plans share a centralized `rules()` + `planFieldConstraints()` pattern with client-side mirrors.

**Highest-risk gaps:**

1. **Therapist edit — phone uniqueness missing** — create uses `UserCredentialGuard::uniquePhoneRule()`; `TherapistDetails` edit rules have E.164 regex only, no unique check. Duplicate phones can be saved on edit.
2. **Domain bypass** — `TherapistService` and `SubscriptionPlanService` are passthrough; direct Action/DTO calls skip Livewire rules (same pattern as Batch 2).
3. **Therapist create — inactive plan allowed** — `exists:subscription_plans,id` but no `is_active` check (subscription assign on details page does check).
4. **Storage quota edit — can set quota below current usage** — `StorageService::updateQuota()` bounds 1024–102400 MB but does not reject values below `storage_used_bytes`; therapist can be stranded over quota.
5. **Subscription plans — no “at least one billing period” rule** — all `has_*_month` flags can be false on create/update; plans become unsellable while appearing valid.
6. **System Settings scope mismatch** — audit brief lists `system_name`, `time_zone`, `session_timeout`, `primary_color`, `email_signature`, `max_upload_size`, `allowed_file_types`, and numeric reminder day counts. **None of these exist in schema, DTOs, or UI.** Implemented settings are three booleans only (`maintenance_mode`, `payment_reminder`, `expiry_reminders`); notification toggles are **disabled “Coming soon”** in the Blade UI while `saveNotifications()` remains callable via Livewire.

**Therapist type / discipline:** `TherapistType` enum and DB `therapist_profiles.type` enum both expose **only** `Physical Therapist` — not the multi-discipline list (Physio/Nutrition/Psychology/OT/SLP) referenced in PRD. UI select is enum-backed and aligned; expanding disciplines is a product/schema decision, not a validation-only fix.

**Typo-column cross-check:** No known Batch 1–2 typo columns (`diagnose`, `eequipment`, etc.) appear on `therapist_profiles` or `subscription_plans`. Column rename note: early migration used `storage_quota_mb`; runtime code uses `max_storage` (subsequent migration — not a silent-validation typo).

---

## Validation Layer Map

| Area | Presentation | Request / Rules | DTO | Action | Service guard |
|------|-------------|-----------------|-----|--------|---------------|
| Therapist create | `Therapists.php` + `AddTherapist.blade.php` + `therapist-create-form.js` | Inline `rules()` + imperative plan/duration/discount checks | `CreateTherapistDTO` | `CreateTherapistAction` | `TherapistService::createTherapist()` — no field validation |
| Therapist edit (details) | `TherapistDetails.php` + `EditTherapist.blade.php` | Inline `rules()` + `validate()` in `updateTherapistData()` | `UpdateTherapistDTO` | `UpdateTherapistAction` | Same — passthrough |
| Therapist edit (list) | `Therapists.php::updateTherapist()` | **None** | `UpdateTherapistDTO` | `UpdateTherapistAction` | Same — **appears unused by frontend** |
| Status toggle | `TherapistDetails::setTherapistActive()` / list toggle | **N/A — boolean action only** | — | `ToggleTherapistStatusAction` | Sets `users.is_active` |
| Storage quota (absolute) | `TherapistDetails::saveStorageQuota()` | **None at Livewire** — casts to int | `UpdateStorageQuotaData` | via `IStorageService` | `StorageService::updateQuota()` — min/max MB only |
| Quota limit increase (relative) | `TherapistDetails::submitQuotaLimit()` | `quotaLimitRules()` | `AddQuotaLimitData` | `AddQuotaLimitAction` | `TherapistQuotaLimitService` — ownership only |
| Subscription plan create/edit | `SubscriptionPlans.php` | Inline `rules()` + `planFieldConstraints()` | Create/Update DTOs | Create/Update Actions | `SubscriptionPlanService` — passthrough |
| Plan details edit | `PlanDetails.php` | Reuses plan rules; discount rules separate | Same | Same | Same |
| System settings — general | `SystemSettings.php` | `generalValidationRules()` | `UpdateGeneralSettingsDTO` | `UpdateGeneralSettingsAction` | `AdminSettingService` — singleton update |
| System settings — notifications | `SystemSettings.php` | `notificationsValidationRules()` | `UpdateNotificationSettingsDTO` | `UpdateNotificationSettingsAction` | Same |
| Admin password change | `SystemSettings.php` | `Password::default()` + confirm | `UpdateAuthenticatedUserPasswordDTO` | `UpdateAuthenticatedUserPasswordAction` | Rate limit via `PasswordChangeGuard` |

---

## Findings Table

Severity key: **High** = bad data, uniqueness bypass, or security-relevant. **Medium** = business-rule gaps. **Low** = minor / UX / doc drift.

### 1. Therapist Creation (`Therapists.php`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `Therapists.php` | `createData.email` | `required`, `email:rfc`, `UserCredentialGuard::uniqueEmailRule()` | ✅ Matches Batch 1 admin patient pattern | — |
| `Therapists.php` | `createData.first_name` / `last_name` | `required`, `min:1`, `max:100` | Client JS adds `NAME_PATTERN`; **server has no character whitelist** | Low |
| `Therapists.php` | `createData.middle_name` | `nullable`, `max:100` | Same name-pattern gap | Low |
| `Therapists.php` | `createData.phone` | `required`, E.164 regex, `UserCredentialGuard::uniquePhoneRule()` | **No `PhoneE164Normalizer`** — spaces/formatting not normalized before persist (Batch 1 locked E.164 everywhere) | Medium |
| `Therapists.php` | `createData.date_of_birth` | `required`, `date`, `before:today`, `after:1900-01-01` | ✅ Matches Batch 1 admin patient DOB pattern | — |
| `Therapists.php` | `createData.type` | `required`, `Rule::in(TherapistType::cases())` | Enum-backed; **only `Physical Therapist` today** (DB enum matches) | — |
| `Therapists.php` | `createData.license_nb` | `nullable`, `max:50` | HTML `pattern=[A-Za-z0-9\-]+` on create; **no server pattern rule**; not required | Low |
| `Therapists.php` | `createData.clinic_address` | `nullable`, `max:255` | OK | — |
| `Therapists.php` | `createData.plan_id` | `required`, `integer`, `exists:subscription_plans,id` | **No check that plan `is_active`** — inactive plan assignable at create | Medium |
| `Therapists.php` | `createData.duration_months` | `required`, `integer`, `in:1,3,6,12` | Whitelist ✅; imperative re-check vs plan flags in `submitNewTherapist()` ✅ | — |
| `Therapists.php` | `createData.password` | `nullable`, `min:8`, `confirmed` | OK — blank password triggers activation flow | — |
| `Therapists.php` | `createData.discount_id` | Cleared server-side; resolved from plan | ✅ Client cannot inject arbitrary discount id | — |
| `TherapistService.php` | All create fields | Passthrough | Direct `CreateTherapistAction` bypasses Livewire rules | **High** (bypass) |
| `CreateTherapistDTO` | `type` | `TherapistType::from()` | Throws on invalid enum value | — |

### 2. Therapist Edit (`TherapistDetails.php` + `EditTherapist.blade.php`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `TherapistDetails.php` | `editData.email` | `required`, `email:rfc`, `Rule::unique('users','email')->ignore($therapistUserId)` | Functionally similar to `UserCredentialGuard::uniqueEmailRule($id)` but **not the shared helper**; table-level unique may differ from `emailIsReserved()` soft-delete semantics | Low |
| `TherapistDetails.php` | `editData.phone` | `required`, E.164 regex | **Missing `UserCredentialGuard::uniquePhoneRule($therapistUserId)`** — duplicate phone on edit | **High** |
| `TherapistDetails.php` | `editData.date_of_birth` | Same as create | OK | — |
| `TherapistDetails.php` | `editData.type` | `required`, enum `in:` | OK | — |
| `TherapistDetails.php` | `editData.license_nb` | `nullable`, `max:50` | No pattern rule; optional | Low |
| `TherapistDetails.php` | `editData.clinic_address` | `nullable`, `max:255` | OK | — |
| `TherapistDetails.php` | `editData.password` | `nullable`, `min:8`, `confirmed` | Password applied only when non-blank via `AdminResetUserPasswordAction` ✅ — blank does not overwrite | — |
| `TherapistDetails.php` | Required fields on edit | All core fields `required` in rules | **Cannot blank email/name/phone/DOB/type** through normal validate path ✅ | — |
| `TherapistDetails.php` | Phone normalization | None | No `PhoneE164Normalizer` on save | Medium |
| `Therapists.php` | `updateTherapist()` | **No `validate()`** | Dead frontend path today, but **direct Livewire/API call bypasses all edit rules** | Medium |
| `TherapistService.php` | `updateTherapist()` | `array_filter` on user fields; optional DTO fields | No enum/date/phone/email guards; accepts arbitrary values from Action | **High** (bypass) |

### 3. Status Toggle

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `TherapistDetails.php` / `Therapists.php` | `setTherapistActive(bool)` | Boolean parameter only | **N/A — no user-text fields**; toggles `users.is_active` via `ToggleTherapistStatusAction` | — |
| UI labels | Active / Suspended | Display strings | Subscription “Expired” is derived from `subscription_ends_at`, not this toggle | — |

### 4. Storage Quota Edit (`TherapistDetails::saveStorageQuota()`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `TherapistDetails.php` | `adjustQuotaInput` | **None at Livewire** — `(int)` cast | Non-numeric strings become `0` → service rejects with error message (tested) | Low |
| `StorageService.php` | `quotaMb` | `MIN_QUOTA_MB=1024`, `MAX_QUOTA_MB=102400` | ✅ Positive bounded range | — |
| `StorageService.php` | vs current usage | None | **Can set quota below `storage_used_bytes`** — no guard; therapist over quota with no upload path fix | **High** |
| `StorageService.php` | vs plan allowance | None | **Independent admin override by design** on details page (PRD: editable quota); not validated against plan `max_storage_mb` | — (by design) |
| `TherapistDetails.php` | Quota limit modal (`quotaLimitData`) | `type` enum, `nb` min/max (storage max 102400) | Separate “add MB” flow — validated ✅; out of absolute-quota scope but related | — |

### 5. Subscription Plans CRUD (`SubscriptionPlans.php` + `PlanDetails.php`)

**Actual form fields:** `name`, `price`, `max_patients`, `max_storage_mb`, `desc`, `is_active`, `has_1_month`, `has_3_month`, `has_6_month`, `has_12_month`.  
(`PlanDetails.php` also has discount create — validated separately; not part of core plan field list.)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `SubscriptionPlans.php` | `name` | `required`, `min:3`, `max:120`, `unique:subscription_plans,name` | OK at Livewire | — |
| `SubscriptionPlans.php` | `price` | `required`, `numeric`, `min:0`, `lt:5000` | Non-negative ✅ | — |
| `SubscriptionPlans.php` | `max_patients` | `required`, `integer`, `min:0`, `lt:5000` | OK | — |
| `SubscriptionPlans.php` | `max_storage_mb` | `required`, `integer`, `min:0`, `max:102400` | OK | — |
| `SubscriptionPlans.php` | `desc` | `nullable`, `max:1000` | OK | — |
| `SubscriptionPlans.php` | `is_active` | `boolean` | OK | — |
| `SubscriptionPlans.php` | `has_1/3/6/12_month` | `boolean` each | **No rule requiring ≥1 period true** — plan with all flags false passes validation | **High** |
| `SubscriptionPlans.php` | Edit `name` unique | `unique:subscription_plans,name,{id}` | OK | — |
| `PlanDetails.php` | Plan edit rules | Mirrors `SubscriptionPlans` constraints | Same billing-period gap | **High** |
| `SubscriptionPlanService.php` | All fields | Passthrough | Direct Action calls skip rules | **High** (bypass) |
| DB `subscription_plans` | `name` | UNIQUE | Livewire + DB ✅ | — |

### 6. System Settings (`SystemSettings.php`)

**Schema reality (`admin_settings`):** `id`, `maintenance_mode`, `payment_reminder`, `expiry_reminders`, timestamps — **only these columns exist.**

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `SystemSettings.php` | `formGeneral.maintenance_mode` | `boolean` | OK — only general field in UI | — |
| `SystemSettings.php` | `formNotifications.payment_reminder` | `boolean` | **UI toggle disabled (“Coming soon”)** but Livewire `saveNotifications()` still persists if called | Low |
| `SystemSettings.php` | `formNotifications.expiry_reminders` | `boolean` | Same | Low |
| — | `system_name` | **Not in schema/UI** | Audit-spec field **not implemented** | Deferred |
| — | `time_zone` | **Not in schema/UI** | Not implemented | Deferred |
| — | `session_timeout` | **Not in schema/UI** | Not implemented | Deferred |
| — | `primary_color` | **Not in schema/UI** | Not implemented | Deferred |
| — | `email_signature` | **Not in schema/UI** | Not implemented | Deferred |
| — | `max_upload_size` | **Not in schema/UI** | Upload limit enforced in `DocumentUploadValidator` at **25 MB hard-coded** — disconnected from any admin setting | Deferred |
| — | `allowed_file_types` | **Not in schema/UI** | Enforced in storage domain (`DocumentUploadValidator`) — not admin-configurable | Deferred |
| — | `brand_logo_url` | **Not in schema/UI** | Not implemented — feature gap, not validation fix | Deferred |
| `SystemSettings.php` | `formPassword.*` | Admin’s own password change (`Password::default()`, confirm) | In scope as account security on same page; OK | — |
| `AdminSettingRepository.php` | Singleton | `find(1)` or create with `id = 1` | ✅ Respects singleton pattern | — |

---

## Cross-Cutting Checks

| Check | Finding |
|-------|---------|
| Email dedup vs Batch 1 | Therapist **create** uses `UserCredentialGuard::uniqueEmailRule()` ✅. Therapist **edit** uses raw `Rule::unique` with ignore — should align to shared helper for consistency. |
| Phone dedup vs Batch 1 | **Create** uses `uniquePhoneRule()` ✅. **Edit** missing unique rule ❌. Neither path uses `PhoneE164Normalizer`. |
| `AdminSetting` singleton | `AdminSettingRepository::getOrCreateDefaults()` always uses `id = 1` ✅. No path creates a second row unless manual DB insert. |
| Typo columns | None from known list on in-scope tables. |
| `Therapists.php::updateTherapist()` | No validation; appears **unused** by current Blade/JS (edit lives on `TherapistDetails::updateTherapistData()`). Still a bypass if invoked. |

---

## Requires Migration (Do Not Fix in Phase 1)

| Item | Reason |
|------|--------|
| Additional therapist disciplines (Nutrition, Psychology, OT, SLP) | DB `therapist_profiles.type` is enum with single value; expanding requires schema + enum update |
| System settings fields from PRD (`system_name`, `time_zone`, `session_timeout`, `primary_color`, `email_signature`, `max_upload_size`, `allowed_file_types`, numeric reminder days) | Columns do not exist — feature build, not validation-only |
| `brand_logo_url` | Not in schema; user explicitly excluded from UI work |

---

## Deferred — Product Decision Needed

| Item | Notes |
|------|-------|
| Multi-discipline `TherapistType` | PRD implies multiple disciplines; code/DB support only `Physical Therapist` |
| Full System Settings panel | Audit brief fields absent from schema/UI; current page is maintenance + disabled notification placeholders + admin password |
| `max_upload_size` / `allowed_file_types` admin configurability | Hard-coded in `DocumentUploadValidator` (25 MB); wiring to settings would be feature + migration |
| Storage quota vs plan default | Create copies plan `max_storage_mb`; details edit is independent override — confirm product intent when quota < plan allowance |
| Notification reminder semantics | Spec assumes day-count fields; implementation uses boolean flags |

---

## Suggested Phase 1 Fix Order (Pending Sign-Off)

| # | Fix | Severity | Status | Test reference |
|---|-----|----------|--------|----------------|
| 1 | Therapist edit — add `UserCredentialGuard::uniquePhoneRule($therapistUserId)` | High | **Done** | `Batch3ValidationFixesTest` → duplicate phone on edit |
| 2 | Therapist create/edit — apply `PhoneE164Normalizer` before persist (match Batch 1) | Medium | **Done** | `Batch3ValidationFixesTest` → phone normalization create/edit |
| 3 | `TherapistService` domain guards for create/update (email, phone E.164, DOB, type enum, name required) | High | **Done** | `Batch3ValidationFixesTest` → domain guards; `TherapistActivationMessageTest` → empty phone rejected |
| 4 | Storage quota — reject `quotaMb` below current used bytes in `StorageService` | High | **Done** | `Batch3ValidationFixesTest` → storage quota below usage |
| 5 | Therapist create — reject inactive `plan_id` (match subscription assign path) | Medium | **Done** | `Batch3ValidationFixesTest` → inactive plan on create |
| 6 | Subscription plans — require ≥1 `has_*_month` true on create/update (Livewire + service) | High | **Done** | `Batch3ValidationFixesTest` → billing periods Livewire + domain |
| 7 | `SubscriptionPlanService` domain guards mirroring `planFieldConstraints()` | High | **Done** | `Batch3ValidationFixesTest` → direct service billing-period guard; `SubscriptionPlanWorkflowTest` updated |
| 8 | `Therapists.php::updateTherapist()` — add same rules as details edit (locked: do not delete) | Medium | **Done** | `Batch3ValidationFixesTest` → list `updateTherapist()` validation |
| 9 | Therapist create — optional `license_nb` regex server rule (match HTML/JS) | Low | **Done** | `Batch3ValidationFixesTest` → invalid `license_nb` |
| 10 | Therapist names — optional server `NAME_PATTERN` (match JS) | Low | **Done** | `Batch3ValidationFixesTest` → invalid `first_name` |
| 11 | Align edit email rule to `UserCredentialGuard::uniqueEmailRule($id)` | Low | **Done** | Via shared `TherapistValidationRules` — **no behavioral change**: `uniqueEmailRule()` wraps `Rule::unique('users','email')` without `withTrashed()`, same as prior raw `Rule::unique` on edit |
| 12 | Storage quota — add Livewire numeric rules on `adjustQuotaInput` (mirror service bounds) | Low | **Done** | `TherapistDetailsStorageTest` → below-min; `Batch3ValidationFixesTest` → below usage |

**Implementation notes:**
- Shared presentation rules: `App\Domains\Therapists\Support\TherapistValidationRules`
- Domain guards: `TherapistFieldGuard`, `SubscriptionPlanFieldGuard`
- Exceptions: `InvalidTherapistDataException`, `InvalidSubscriptionPlanDataException`, `QuotaBelowCurrentUsageException`
- `StorageService::MIN_QUOTA_MB` / `MAX_QUOTA_MB` are now public for Livewire rule reference

**Deferred (not Phase 1 validation-only):** System settings PRD fields, `brand_logo_url`, multi-discipline enum expansion, admin-configurable upload limits.

---

## Test Coverage Notes (Phase 0)

| Area | Existing tests | Gaps |
|------|----------------|------|
| Therapist create (Livewire) | **None found** for `submitNewTherapist` / `Therapists::class` | No feature tests for duplicate email/phone, future DOB, invalid plan |
| Therapist edit | `TherapistDetailsEditTest.php` — happy path | No duplicate-phone rejection, blank required field, weak password tests |
| Storage quota | `TherapistDetailsStorageTest.php` — happy path + below-min | No “quota below used bytes” test |
| Subscription plans | `SubscriptionPlansPageTest.php` — create/update, duplicate name, negative limits | No “all billing periods false” rejection |
| System settings | `SystemSettingsPageTest.php` — singleton, maintenance, notifications, password | Matches implemented fields only |
| Domain Actions | `CreateTherapistActionTest`, `UpdateTherapistActionTest` — happy path | No invalid-field rejection tests |

---

**Phase 1 complete. All 12 fixes implemented; full suite: 1486 passed, 0 failed (baseline 1470).**
