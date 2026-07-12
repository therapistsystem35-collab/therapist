# TheraLink Full-System Security Recon Report

**Date:** 2026-07-11  
**Mode:** Investigation only (no fixes applied)  
**Scope:** All public/auth routes, Admin / Physio / Patient Filament panels, cross-cutting APIs, jobs, storage, deps, CI  
**Method:** Code review against the 100 checks in `docs/SKILLS/security-audit.md` (12 areas), with `file:line` evidence  

**Stack context:** Laravel 12, Filament v4.5.2, Livewire 3, Fortify (login + 2FA + email verify; registration/reset disabled in favor of custom flows), session cookie auth (no JWT/Sanctum API), R2 private document storage, Twilio WhatsApp outbound only.

---

## Legend

| Severity | Meaning |
|---|---|
| Critical | Immediate risk to clinical data confidentiality, account takeover, or production key compromise |
| High | Exploitable with authenticated attacker or realistic conditions; clinical/PII impact |
| Medium | Meaningful gap; needs remediating in gated follow-ups |
| Low | Defense-in-depth / hygiene |
| Clean | Confirmed present and adequate |
| Accepted | Known tracked tradeoff — do not re-open as new bug |
| Tracked | Known race/issue already identified — confirm status only |
| N/A | Check does not apply to this surface |

---

## Shared baselines (apply to all authenticated panels unless overridden)

These controls are panel-wide. Page sections below only restate deltas.

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 1 Auth | Passwords use Laravel `hashed` cast (bcrypt, rounds 12) | Clean | `app/Domains/Users/Models/User.php:89`; `config/hashing.php`; `.env.example:36` | No transparent `needsRehash()` upgrade path |
| 1 Auth | Fortify MFA (TOTP + recovery codes) enabled | Clean | `config/fortify.php:164-167`; `User.php` `TwoFactorAuthenticatable` | Opt-in; recovery-code CVE in Filament dep — see Cross-Cutting |
| 2 Sessions | Session driver `database`; lifetime 120m; `http_only` true; `same_site` lax | Partial | `config/session.php:21,35,185,202` | Idle only — no absolute timeout |
| 2 Sessions | `SESSION_SECURE_COOKIE` env-gated, not forced | Medium | `config/session.php:172`; `.env.example:59-61` | Must be `true` in HTTPS prod |
| 2 Sessions | Logout invalidates session + revokes **all** device sessions | Clean | Fortify logout + `AppServiceProvider.php:273-281` → `RevokeUserSessionsAction` | Aggressive but secure |
| 3 AuthZ | Panel role middleware + `User::canAccessPanel` default-deny | Clean | `EnsureUserIsAdmin/Physio/Patient`; `User.php:244-252` | Single `web` guard for all roles |
| 5 XSS | No CSP headers in app or nginx | Medium | `docker/nginx/default.conf:9-10` (XFO + nosniff only) | Missing CSP / HSTS |
| 6 CSRF | Framework CSRF on mutations; no custom `$except` | Clean | Panel providers; `bootstrap/app.php` | Livewire/Filament covered |
| 6 Clickjacking | `X-Frame-Options: SAMEORIGIN` | Clean | `docker/nginx/default.conf:9` | No CSP `frame-ancestors` |
| 8 Secrets | `.env` gitignored; secrets via `env()` | Clean | `.gitignore:4-6`; `config/services.php` | See APP_KEY notes |
| 9 Crypto | No app-level ForceHttps / HSTS | High | `docker/nginx/default.conf:1-10` listens :80 only; `bootstrap/app.php` no forceScheme | Prod must terminate TLS upstream or add HSTS |
| 9 Cache | No `Cache-Control: no-store` on authenticated pages | Medium | Grep: no matches in app responses | Browser/proxy cache risk on shared devices |
| 12 Logging | Audit logs for login fail/lock/block; no structured LogBull security taxonomy for denials | Partial | `RecordLoginAuditLogs.php:15-19`; `AppServiceProvider.php:269-271` | Access denials (403) not systematically logged |

---

# 1. Public / Auth surface

### [Public] GET `/` → redirect login (`routes/web.php`)

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 AuthZ | Root only redirects to `/login` | Clean | `routes/web.php:12-14` | No data exposure |
| 6 Open redirect | Hardcoded path | Clean | same | N/A for user-controlled next |

### [Public] Login — GET/POST `/login` (Fortify + `resources/views/auth/login.blade.php`)

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 1 Password hashing | bcrypt via `hashed` + `Hash::check` | Clean | `User.php:89`; `FortifyServiceProvider.php:74` | |
| 1 Rate limit | 10/min per IP + 60/min per username\|IP | Clean | `FortifyServiceProvider.php:119-156`; `config/fortify.php:121-123` | |
| 1 Account lockout | Staged 5→5m, 8→10m, 9→permanent block | Partial / Tracked | `LoginAttemptService.php:16-20,57-163` | **Non-atomic** RMW (no `lockForUpdate`) — tracked race |
| 1 Lockout phone gap | Failed listener looks up by `email` only | High | `LoginAttemptService.php:33-35` | Phone-login patients may bypass account lock counters |
| 1 Enumeration | Generic Fortify fail; lock messages reveal account state | Medium | `LoginAttemptService.php:127,161,214-225` | Lock/block wording enumerates |
| 1 Session regen | Fortify regenerates session on login | Clean | Fortify `PrepareAuthenticatedSession` | |
| 1 MFA | Fortify 2FA challenge + 5/min limiter | Clean | `config/fortify.php:164-167`; `FortifyServiceProvider.php:115-117` | |
| 1 Constant-time | Password via `Hash::check` | Clean | Fortify path | |
| 1 Remember-me | Not exposed on live login form | Clean / N/A | `resources/views/auth/login.blade.php:37-94` | Dead Livewire login has checkbox |
| 1 Bot protection | None (no honeypot/captcha/Turnstile) | Medium | `resources/views/auth/*` | Relies on rate limits only |
| 1 Password strength | Effective min 8 via `Password::default()` | Medium | `PasswordValidationRules.php:18-26` | No `uncompromised()` / complexity defaults set in AppServiceProvider |
| 7 Validation | Fortify validates credentials server-side | Clean | Fortify + custom authenticator | |
| 10 Idempotency | Login idempotency cache key includes password material in hash | Low | `LoginIdempotency.php:17-29` | 10s TTL; prefer omit password from key material |

### [Public] Password recovery — `/forgot-password`, `/verify-reset-otp`, `/reset-password`

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 1 Reset tokens | OTP hashed (`Hash::make`); broker tokens hashed; 10m OTP / 60m broker | Clean | `PasswordRecoveryService.php:32,152,224`; `config/auth.php:97` | 6-digit OTP (~20 bits) mitigated by rate limits |
| 1 Single-use / invalidate | OTP cleared; sessions revoked on successful reset | Clean | `PasswordRecoveryService.php:108,261-267`; `ResetUserPassword.php:38-41` | |
| 1 Enumeration | Redirect to OTP when `password_reset_user_id` set; else `back()` | Medium | `PasswordRecoveryController.php:59-66` | Response path leaks account existence |
| 1 Throttle emails/SMS | 3 OTP/hour; submit 5/15min; broker 60s | Clean | `PasswordRecoveryService.php:28-30,113-121`; `PasswordResetSubmitGuard.php:12-14` | |
| 1 Bot protection | None on forgot-password form | Medium | `resources/views/auth/forgot-password.blade.php` | |
| 9 Token hashing | OTP + broker tokens stored hashed | Clean | above | |

### [Public] Account activation — GET/POST `/activate/{token}`

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 1 Token strength | `Str::random` + SHA-256 stored; 48h expiry; `lockForUpdate` on consume | Clean | `AccountActivationService.php:35,103-108,189-191,256-258` | |
| 1 Throttle | 1 activation send/hour | Clean | `AccountActivationService.php:27-29,161-169` | |
| 1 Bot protection | None | Low | Public activate form | Token entropy is primary control |
| 7 Validation | Password validated on store | Clean | `ActivateAccountController` | |

### [Public] Email verification / confirm-password / 2FA Fortify routes

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 1 Email verify | Fortify signed URL + throttle on resend | Clean | Fortify features + `config/fortify.php` | |
| 1 MFA challenge | Present | Clean | `/two-factor-challenge` | See Filament CVE-2026-48505 on recovery codes (Cross-Cutting) |
| 4 Registration | Disabled | N/A | `config/fortify.php:156-158` | Users provisioned by admin/physio + WhatsApp |

### [Public] Health `GET /up`

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 8 Info disclosure | Laravel health endpoint | Low | `bootstrap/app.php:14` | No secrets; confirm not exposing internals in prod |

### [Orphan] `routes/settings.php` (Volt settings — **not loaded**)

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 AuthZ | Profile/password/2FA Volt routes defined but not registered in `bootstrap/app.php` | Clean (dead) | `routes/settings.php:7-24` | Not attack surface unless loaded later |

---

# 2. Admin panel (`/admin-dashboard`)

**Gate:** `FilamentRedirectToLogin` + `EnsureUserIsAdmin` (`AdminPanelProvider.php:77-80`).  
**No Filament Resources** — custom Pages only. External nav: Logs → `http://localhost:4005` (LogBull UI).

### [Admin] Dashboard (`app/Filament/Admin/Pages/Dashboard.php`)

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 AuthZ | Panel middleware only; no `$this->authorize()` | Low | Dashboard page | Aggregate metrics; admin-only OK |
| 10 Over-exposure | Dashboard widgets may aggregate cross-tenant | Clean (by design) | Admin role | Intentional |

### [Admin] Therapists / TherapistDetails

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 AuthZ | No per-page Policy authorize; panel gate only | Low | `Therapists.php`, `TherapistDetails.php` | Acceptable for admin-only |
| 1 Admin password reset | Sets password **without** revoking sessions | High | `AdminResetUserPasswordAction.php:20-35` | Compromised session survives admin reset |
| 1 Password policy | Admin paths use `min:8` | Medium | `TherapistValidationRules.php:116` | Weaker than industry 12+ |
| 7 Validation | Server-side rules present | Clean | Therapist validation rules | |
| 12 Audit | Password reset by admin logged | Clean | `AdminResetUserPasswordAction.php:43-49` | |

### [Admin] Patients / PatientDetail

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 AuthZ | Panel middleware; cross-tenant by design | Clean | Admin patient search | |
| 3 Mass assignment | `User::$fillable` includes `role`, lock fields | Medium | `User.php:51-70` | Blast radius if any admin path ever mass-assigns request |
| 1 Admin password reset | Same session-revoke gap | High | `PatientDetail.php:266` → `AdminResetUserPasswordAction` | |
| 4 Formula injection | Patient name/phone exports unsanitized for Excel | Medium | `InactivePatientsExport` / `SimpleXlsxWriter` (no formula prefix strip) | `=CMD()` style names |
| 9 Encryption | Clinical patient fields largely plaintext (diagnosis, clinical_note, etc.) | High | `Patient.php:28-70` — only `family_tel` encrypted | See Cross-Cutting crypto inventory |
| 10 Idempotency / race | `generateFileNo()` non-atomic | Tracked | `AdminCreatePatientAction.php:274+`; unique on `file_no` | Tracked race — unique constraint backstop |

### [Admin] Exercises / ExerciseDetails

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 AuthZ | Uses `ExercisePolicy` / authorize | Clean | Admin exercise pages | Admin can manage all |
| 11 Uploads | Exercise media if any — follow shared upload rules | — | | Confirm per-action validators |

### [Admin] Templates

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 AuthZ | `TemplatePolicy` admin-only | Clean | Policy registration `AppServiceProvider.php:215-248` | |

### [Admin] SubscriptionPlans / PlanDetails / SubscriptionPlansViewMode / Billing

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 AuthZ | `SubscriptionPlanPolicy` admin | Clean | Policies | |
| 12 Audit | Plan CRUD audited via events | Clean | `RecordSubscriptionPlanAuditLogs` | |
| 5 XSS | Plan details embeds JSON with `JSON_HEX_*` | Clean | `plan-details.blade.php:114` | Safe encoding |

### [Admin] Storage (`StoragePage`)

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 AuthZ | Panel middleware only | Low | `StoragePage.php` | Admin storage ops |
| 11 Uploads | Quota/reconcile via command | Clean | `theralink:reconcile-storage` | |
| 10 Race | UploadGuard TOCTOU still open (physio path; admin views usage) | Tracked | `UploadGuard.php:44-57` | |

### [Admin] SystemSettings

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 AuthZ | `AdminSettingPolicy` | Clean | authorize on page | |
| 8 Hardening | Settings can affect system behavior — confirm no secret display | — | Review UI for raw secrets | |

### [Admin] Notifications

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 AuthZ | Panel gate | Clean | | |
| 5 XSS | Notification body escaped with `{{ }}` | Clean | `notification-item.blade.php:45-50` | |

### [Admin] Errors page `/admin-dashboard/errors`

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 12 Monitoring | **Page not implemented** despite docs/`SystemError` model | Medium | No Filament Errors page under `app/Filament`; model exists under `System_Loggings` | Ops gap: exceptions persisted but no admin UI consumer in code |
| 8 Stack traces | Persisted to DB for admin only (by design) | Clean (design) | `bootstrap/app.php` SystemErrorReporter; architecture rules | Must never expose outside admin |

### [Admin] LogBull external link

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 8 Config | Nav points to `http://localhost:4005` | Medium | `AdminPanelProvider.php:58-64` | Hardcoded localhost; ensure prod LogBull is auth-gated + HTTPS |
| 9 Log masking | Slow-query bindings (PHI) + emails logged | High | `AppServiceProvider.php:285-305`; activation/recovery Log statements | PII/PHI in LogBull |

---

# 3. Physio panel (`/physio-dashboard`)

**Gate:** `EnsureUserIsPhysioTherapist` (`PhysioPanelProvider.php:88-90`).  
**Ownership standard:** `EncryptedId` decrypt + `AuthorizesPhysioPatientAccess::authorizePatientOwnership` (`AuthorizesPhysioPatientAccess.php:17-27`).

### Ownership pattern audit (patient sub-pages)

| Page | Ownership in `mount()` | Status |
|---|---|---|
| PatientFolder, PatientProfile, PatientFiles, PatientMedicalHistory, PatientSurgicalHistory, PatientRehabilitation, PatientCases, PatientCaseDetail, PatientSessionDetail, PatientAssessments | HAVE decrypt + `authorizePatientOwnership` | Clean |
| PatientTemplates | No patient id | N/A |
| Appointments mutations | `AppointmentService::guardOwnership` | Clean |
| PatientsList / Dashboard / Analysis / Billing / Finance / Settings / Notifications | No patient-id mount | N/A (scoped queries expected) |

### [Physio] Dashboard / PatientsList / Analysis / Billing / Subscription / IncomeStatement / Settings / Notifications

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 AuthZ | Role middleware; list pages lack Policy authorize | Low | e.g. `PatientsList`, `Analysis` | Isolation via therapist-scoped queries — verify each query |
| 5 XSS / CDN | Chart.js / Tabler from CDN **without SRI** | Medium | `analysis.blade.php:444`; `billing.blade.php:178`; `income-statement.blade.php:728` | Supply-chain XSS |
| 10 Pagination | Filament tables use fixed page sizes | Clean | Typical `paginated([10,25,50])` | Cap present |

### [Physio] Appointments (FullCalendar)

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 IDOR | Status actions pass int id; service `guardOwnership` | Clean | `AppointmentService.php:132-248` | Must keep guard on all mutations |
| 5 Alpine | `addslashes($result['name'])` in `wire:click` | Low | `appointments.blade.php:193` | Prefer `@js()` |
| 7 Validation | Domain actions validate | Clean | Appointment actions | |

### [Physio] Patient clinical pages (Profile, Cases, CaseDetail, Session, Medical/Surgical/Rehab history, Files, Assessments, Folder)

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 IDOR mount | EncryptedId + ownership | Clean | Trait + each page mount | Established standard followed |
| 3 IDOR FormEntry | `viewEntry(int $entryId)` loads unscoped entry | **High** | `PatientAssessments.php:138-142`; `FormEntryRepository.php:45-49` | Cross-therapist clinical form answers |
| 3 Re-verify | Many mutators re-`authorize('update', $patient)` | Clean | Patient pages | Some `ensurePatient()` helpers weaker |
| 9 Encryption gaps | Allergies, session notes, form answers, many assessment fields plaintext | High | `MedicalHistory.php:24-37`; `WorkoutSession.php:24-42`; `FormAnswer.php:13-17`; `InjuryPhysicalAssessment.php:21-42` | Partial encryption elsewhere |
| 9 Accepted | `users.phone` plaintext for search | Accepted | Project flows docs; `User` casts omit phone | Do not re-flag as bug |
| 11 Uploads | Content MIME via finfo + allowlist; 25MB; R2 UUID paths | Clean / Partial | `DocumentUploadValidator.php:12-38`; `R2PathBuilder.php:17-37` | Client MIME fallback if finfo fails |
| 11 UploadGuard TOCTOU | Quota check then write then increment — no lock | Tracked | `UploadGuard.php:44-57`; `UploadPatientDocumentFileAction.php:54-114` | Tracked race |
| 11 Serving | Signed URL + `Content-Disposition: attachment`; 5m expiry | Partial | `PatientDocumentService.php:60-67` | No explicit nosniff on R2 response (nginx has global nosniff for app) |
| 11 Livewire temp | Temp rules `file`+`max` only; preview_mimes includes `svg` | Medium | `config/livewire.php:66-74` | SVG preview XSS risk if served |
| 4 Formula injection | Exports of patient data | Medium | Same export writers as admin | |
| 10 generateFileNo | Non-atomic max+1 | Tracked | `PatientService.php:402-422` | Unique constraint backstop |
| 10 Patient idempotency | Check-then-insert; DB unique `(user_id, therapist_id)` | Tracked | `PatientService.php:94-110` | Partially mitigated |

### [Physio] Exercises / ExerciseDetails / Templates (Edit/Details/Preview)

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 AuthZ | `ExercisePolicy` physio own/non-default; templates mostly catalog | Clean | Policies + dummy catalog keys | |
| 3 Default deny | Panel + Gate on JSON API | Clean | below | |

### [Physio API] GET `/physio-api/exercises`

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 AuthZ | `auth` + `EnsureUserIsPhysioTherapist` + Gate | Clean | `routes/web.php:46-50`; `ExerciseLibraryJsonController.php:17-27` | Only JSON API outside panels |
| 10 Over-exposure | Exercise library fields | Low | Controller | Review returned columns |
| 10 Rate limit | Relies on session auth; no dedicated API limiter | Low | | |
| 85-86 GraphQL | Not used | N/A | | |

---

# 4. Patient portal (`/patient-dashboard`)

**Gate:** `EnsureUserIsPatient` (`PatientPanelProvider.php:58-60`).

### [Patient] Reports (Home) (`Patient/Pages/Reports.php`)

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 AuthZ | `isPatient` + owns patient links via repository | Clean | `Reports.php:36-38,61+` | |
| 3 Isolation | Injuries scoped to owned patient/therapist pairs | Clean | `Reports.php:120-132` | |

### [Patient] CaseDetail (`Patient/Pages/CaseDetail.php`) — `/case/{injuryId}`

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 IDOR | Ownership via `userOwnsPatient` + reports_access Approved | Clean | `CaseDetail.php:39-61` | Sequential integer `injuryId` (enumerable) but access-checked |
| 3 Download | Case/session PDF gated; session tied to injury | Clean | `CaseDetail.php:93-120` | Session download re-checks injury match |
| 12 Audit | Downloads logged | Clean | `CaseDetail.php:104,124` | |
| 9 Cache | PDF stream without no-store | Medium | streamDownload responses | Shared-device residual |

### [Patient] PDF view routes (`PatientPanelProvider` authenticatedRoutes)

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 IDOR | `PatientReportViewService` ownership + Approved + closed report | Clean | `PatientReportViewService.php:27-46,58-76` | Strong server checks |
| 9 Headers | `Content-Disposition: inline` PDF | Low | `PatientPanelProvider.php:67-79` | Inline OK for PDF; ensure no HTML uploads |

### [Patient] TherapistDetail (`/therapist/{patientId}`)

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 IDOR | `userOwnsPatient` on mount | Clean | `TherapistDetail.php:30-42` | Integer patientId — ownership required |

### [Patient] Profile

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 AuthZ | Patient role + guardian link checks | Clean | `Profile.php:75-77,195,208` | |
| 3 Privilege escalation | Profile update does not set `role` | Clean | `UpdateAuthenticatedUserProfileAction.php:14-21` | |
| 1 Password change | Rate-limited via `PasswordChangeGuard` | Clean | Password change guard | |
| 28 Privilege | `role` still fillable on User model | Medium | `User.php:59` | Residual mass-assignment risk |

### [Patient] Notifications

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 AuthZ | Patient mount check | Clean | `Notifications.php:24-28` | |
| 5 XSS | Escaped Blade | Clean | shared notification partial | |

### Messaging

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| — | No in-app patient messaging module found | N/A | | WhatsApp is outbound system messaging only |

---

# 5. Cross-Cutting Findings

### API routes

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 10 | No `routes/api.php`; no Sanctum/Passport/JWT | N/A / Clean | `composer.json`; `config/auth.php` | Session-only |
| 16-22 JWT | N/A | N/A | | |
| 85-86 GraphQL | N/A | N/A | | |

### Webhooks (Twilio / WhatsApp)

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 89 Signature verify | **No inbound webhook routes** — outbound SDK only | N/A today | `WhatsAppChannel.php`; `config/services.php:38-46` | If inbound added later, must verify Twilio signatures |
| 8 Secrets | Twilio creds from env | Clean | `config/services.php` | |

### Background jobs / console

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 3 Isolation | Jobs use IDs + domain services | Clean | `CloseAppointmentAtEndTimeJob`; `AutoDeclineStalePendingReportsAccessJob` | |
| 9 Encrypt command | `theralink:encrypt-existing-data` covers subset of fields | Partial | `EncryptExistingPatientData.php:26-39` | Gaps remain (allergies, session notes, form answers, patient diagnosis, etc.) |
| 8 Console | Sensitive commands require shell access | Clean | `app/Console/Commands/*` | Ops ACL required |

### R2 / file storage

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 11 Outside webroot | Private R2 disk; not public webroot | Clean | `config/filesystems.php:64-74`; `PatientDocumentStorage` | |
| 11 Filename | UUID storage keys; original name as metadata | Clean | `R2PathBuilder.php:17-37` | |
| 93 Executable | Not web-executable | Clean | Object storage | |
| 61 Path traversal | UUID paths; not user path concatenation | Clean | | |

### Sessions / cookies / tokens (global)

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 14 Absolute timeout | Missing | Medium | `config/session.php:35` idle 120 only | |
| 20 Token rotation | OTP regenerated; remember cycled on logout/reset | Clean | Recovery + `RevokeUserSessionsAction` | |
| 22 Revocation | Session table delete; admin password reset **skips** revoke | High | `AdminResetUserPasswordAction.php` vs `ResetUserPassword.php` | |

### Secrets & configuration

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 66 Hardcoded secrets | None in app PHP (env-driven) | Clean | Grep | |
| 67 Git history | Not fully purged in this recon | Medium | Manual `git log` of `.env` recommended ops | `.env` currently gitignored |
| 68 Client bundles | No API secrets in Vite app code | Clean | | CDN libs without SRI separate issue |
| 69 Dev/prod | Compose defaults `APP_DEBUG=true`, DB password `secret` | Medium | `docker-compose.yml:13,20` | Footgun if used as prod |
| 71 Stack traces | Debug gated by `APP_DEBUG`; SystemError stores traces for admin | Clean (design) | `bootstrap/app.php` | Ensure `APP_DEBUG=false` in prod |
| 72 Headers | `X-Powered-By` hidden; Server may still leak via upstream | Low | `docker/nginx/default.conf:27` | |
| 73 Directory listing | Dotfiles denied; no autoindex | Clean | `default.conf:16-17,31-33` | |
| 17 APP_KEY | Known-critical: never regenerate/log/commit | Accepted / Clean ops | `.gitignore`; `APP_PREVIOUS_KEYS` in `config/app.php:100-106`; CI `key:generate` only on ephemeral `.env.example` copy | Confirm no committed `.env`; rotate if ever leaked |

### Cryptography & data protection (field inventory)

| Data | Status | Evidence |
|---|---|---|
| `users.password` | hashed (bcrypt) | `User.php:89` |
| `users.address` | encrypted | `User.php:89-101` |
| `users.phone` | **plaintext — Accepted** | Intentional for search |
| `patients.family_tel` | encrypted | `Patient.php:66` |
| `patients.diagnosis`, `clinical_note`, `note`, `pmh`, `family_history`, insurance/emergency | **plaintext** | `Patient.php:28-57` |
| Injury diagnose/notes/cause | encrypted | `Injury.php:50-52` |
| MedicalHistory allergies | **plaintext** | `MedicalHistory.php:24-37` |
| WorkoutSession notes / pain | **plaintext** | `WorkoutSession.php:24-42` |
| FormAnswer.value | **plaintext** | `FormAnswer.php:13-17` |
| Assessment free-text (ROM/strength/etc.) | **partial / plaintext** | `InjuryPhysicalAssessment.php:21-42` |
| Activation tokens | SHA-256 hashed | `AccountActivationService.php:256-258` |
| OTP | Hash::make | `PasswordRecoveryService.php:152` |
| Weak crypto | `md5` device fingerprint only | `DeviceDetectionService.php:22-26` | Low — not password storage |

### CORS / OAuth / SSRF

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 52 CORS | No `config/cors.php`; Vite `cors: true` (dev only) | Clean / Low | `vite.config.js:20` | No public CORS API |
| 55 Open redirects | `redirect()->away` only for storage signed URLs | Clean | `PatientFiles.php:278` | Not user-supplied URL |
| 57 OAuth | No social login | N/A | | |
| 62 SSRF | No user-URL fetchers found | N/A / Clean | | |

### Injection (global)

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 33-36 SQL | Raw fragments mostly static or bound; enum interpolation in analytics | Low | `AnalyticsRepository.php:145-146` | Not user input |
| 35 OS command | None in `app/` | N/A | | |
| 37 LDAP | N/A | N/A | | |
| 40 Prototype pollution | N/A (PHP primary) | N/A | | |
| 41 XXE | No untrusted XML parse | N/A | | |
| 42 Formula injection | Exports missing neutralization | Medium | Export writers | |

### XSS (global)

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 43-49 | Only two `{!! !!}`: TOTP QR SVG (trusted); hex-escaped JSON | Clean | `two-factor.blade.php:328`; `plan-details.blade.php:114` | |
| 45 CSP | Missing | Medium | nginx/app | |
| 50 Email XSS | No HTML mail templates with user HTML; WhatsApp content vars | N/A / Clean | | |

### Dependencies (`composer audit` / `npm audit` — 2026-07-11)

**Composer:** Filament **v4.5.2** is inside multiple advisory ranges. Notable:

| Severity | Package | CVE / ID | Title | Relevance |
|---|---|---|---|---|
| High | filament/filament | CVE-2026-48505 | MFA recovery codes reusable via concurrent submit | **Relevant** — Fortify/Filament 2FA enabled |
| High | filament/tables | CVE-2026-33080 | Summarizer XSS | Relevant if summarizers used |
| Medium | filament/filament | CVE-2026-48500 | Unauthenticated temp upload on auth pages | Relevant — Livewire temp uploads |
| Medium | filament/filament | CVE-2026-48166 | Timing user enumeration on login | Relevant |
| Medium | filament/* | CVE-2026-48167, CVE-2026-48067 | Image XSS / AttachAction scope | Partially relevant (limited Resources) |
| High | laravel/framework | email rule CRLF | Framework advisory | Medium relevance |
| High | phpunit/phpunit | CVE-2026-24765 | Unsafe deserialization | Dev/CI — keep out of prod |
| Medium+ | guzzle, psr7, symfony/* | Multiple | CRLF, proxy, sanitizer | Context-dependent |

**npm:** 10 vulnerabilities (1 critical, 7 high, 2 moderate) including **axios** SSRF/prototype issues, **vite** path traversal (dev server), **tar**, **shell-quote**. Vite/tar mainly affect build/dev; axios if used server-side or in browser HTTP needs review.

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 96 Dep audit | Multiple High advisories on Filament 4.5.2 | High | `composer audit`; lock `filament/filament` v4.5.2 | Upgrade path required (gated task) |
| 97 Lockfiles | `composer.lock` + `package-lock.json` committed | Clean | Repo root | |
| 98 SRI | CDN Chart.js / Tabler without integrity | Medium | Physio Blade views | |
| 99 Security events | Login fail/lock/block + domain audit actions; not full denial taxonomy | Partial | `RecordLoginAuditLogs`; `IAuditLogService` usages | |
| 100 Log injection | Structured context arrays mostly; emails in logs | Medium | Recovery/activation logging | Prefer redact; newlines less critical with structured logs |

### CI / deploy

| Area | Finding | Severity | Evidence | Notes |
|---|---|---|---|---|
| 96 CI audits | No `composer audit` / `npm audit` in workflows | Medium | `.github/workflows/tests.yml`, `lint.yml` | |
| 8 CI keys | `key:generate` on copied `.env.example` for tests | Clean | `tests.yml:63-67` | Ephemeral |
| 75 HTTPS | Docker nginx HTTP-only | High | `docker/nginx/default.conf:1-3` | Expect TLS terminator in real prod; document requirement |

---

## Known / Accepted / Tracked (do not re-open as new)

| Item | Status | Where noted |
|---|---|---|
| `users.phone` plaintext for search | **Accepted** | Area 9 |
| `generateFileNo()` race | **Tracked — still open** | Areas 3/10; unique DB backstop |
| UploadGuard quota TOCTOU | **Tracked — still open** | Areas 3/10/11 |
| Patient create idempotency race | **Tracked — partially mitigated** | Area 10; unique constraint |
| Login lockout atomicity | **Tracked — still open** | Area 1; plus phone bypass gap |
| `APP_KEY` never regenerate/log/commit | **Confirmed ops posture** | Area 8/17 |

---

## Prioritized summary

### Counts (distinct actionable findings; not counting Clean/N/A/Accepted)

| Severity | Approx. count | Themes |
|---|---|---|
| Critical | 0 | None confirmed as immediate unauthenticated RCE/key-in-repo |
| High | 10 | FormEntry IDOR; clinical plaintext gaps; no HSTS/HTTPS enforce; admin reset without session revoke; phone lockout bypass; LogBull PHI; Filament MFA recovery CVE; Filament dep High CVEs |
| Medium | 18 | Enumeration on reset/login; password policy min-8; no bot protection; no absolute session timeout / secure cookie default; no CSP; Excel formula injection; Livewire temp MIME/SVG; CDN SRI; APP_DEBUG compose defaults; CI missing audits; Errors admin UI missing |
| Low | 8 | Login idempotency key material; health endpoint; analytics raw enum SQL; appointment Alpine escaping; GraphQL N/A noise avoided |

### Top 10 by real-world impact (Lebanese physio SaaS, clinical data)

| # | Finding | Severity | Why it matters |
|---|---|---|---|
| 1 | **FormEntry IDOR** (`PatientAssessments::viewEntry` → unscoped `findWithAnswers`) | High | Authenticated therapist can read another therapist’s clinical form answers — direct multi-tenant PHI breach |
| 2 | **Clinical fields still plaintext** (patient diagnosis/notes, allergies, session notes, form answers) | High | DB/backup/R2-metadata breach exposes medical content despite partial `encrypted` casts |
| 3 | **No HTTPS/HSTS enforcement** in app nginx | High | Session cookies and clinical pages over cleartext if TLS not guaranteed upstream |
| 4 | **Admin password reset does not revoke sessions** | High | Stolen session survives admin remediation; patients/therapists stay logged in on attacker device |
| 5 | **Login lockout non-atomic + phone-login bypass** | High | Brute-force defense weaker for phone auth (common for patients) |
| 6 | **LogBull / slow-query bindings leak PHI + emails** | High | Central log store becomes a second copy of medical/PII data |
| 7 | **Filament CVE-2026-48505** (MFA recovery codes concurrent reuse) | High | MFA bypass if recovery codes used — package on current 4.5.2 |
| 8 | **Password-reset redirect enumeration** | Medium | Account discovery for targeted WhatsApp/SMS OTP harassment |
| 9 | **UploadGuard TOCTOU + Livewire temp MIME gap** | Medium / Tracked | Storage quota abuse; dangerous temp types (SVG) before final validator |
| 10 | **CDN scripts without SRI + missing CSP** | Medium | Compromised Chart.js/Tabler CDN → XSS in physio finance/analysis views |

### Suggested gated follow-up order (do not execute in this recon)

1. Fix FormEntry ownership scope  
2. Harden admin password reset → call `RevokeUserSessionsAction`  
3. Atomic lockout + phone-aware failure recording  
4. Encrypt remaining clinical fields (or document explicit exceptions)  
5. Prod TLS/HSTS + `SESSION_SECURE_COOKIE=true` + `APP_DEBUG=false` checklist  
6. Redact LogBull/slow-query bindings; avoid logging emails  
7. Bump Filament/Laravel deps per `composer audit`  
8. Neutralize Excel formula injection; add CSP + SRI  
9. Bot protection + reset enumeration equalize  
10. Close tracked races (`generateFileNo`, UploadGuard) under concurrency tests  

---

## Coverage checklist (100 prompts → recon status)

| #s | Area | Recon status |
|---|---|---|
| 1–12 | Authentication | Covered on public/auth + panel password paths |
| 13–22 | Sessions / tokens | Covered; JWT N/A |
| 23–32 | Authorization | Covered page-by-page; FormEntry gap highlighted |
| 33–42 | Injection | Covered; LDAP/NoSQL/XXE N/A |
| 43–50 | XSS | Covered |
| 51–57 | CSRF / CORS / redirects | Covered; OAuth N/A |
| 58–65 | Input validation | Covered on sampled forms + upload path |
| 66–74 | Secrets / config | Covered |
| 75–83 | Crypto / data protection | Covered + field inventory |
| 84–90 | API / rate limit / webhooks | Covered; GraphQL N/A; Twilio inbound N/A |
| 91–95 | File uploads | Covered |
| 96–100 | Deps / logging | Covered with live `composer audit` / `npm audit` |

---

*End of recon. Fixes deferred to separate gated tasks. This file is the sole deliverable of Task 0.*
