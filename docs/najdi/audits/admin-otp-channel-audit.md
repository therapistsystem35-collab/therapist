# Admin OTP / Password Recovery Channel Audit

Date: 2026-08-09

Scope: read-only recon for whether Admin password-recovery OTPs can hit the same email-delivery failure mode currently seen for Outlook.com/Hotmail recipients.

## Executive Answer

Yes. If an Admin account has only an email address on file and no phone, and the Admin enters that email on `/forgot-password`, its password-reset OTP goes through the same Laravel mail notification pipeline as other email password-recovery OTPs.

Evidence:

- The forgot-password POST route is handled by `PasswordRecoveryController::sendRecovery()` for all guest users, with no admin-specific route: `routes/web.php:49`, `routes/web.php:53`.
- `sendRecovery()` passes the submitted `input` unchanged into `InitiatePasswordRecoveryAction`: `app/Http/Controllers/Auth/PasswordRecoveryController.php:41`, `app/Http/Controllers/Auth/PasswordRecoveryController.php:45`, `app/Http/Controllers/Auth/PasswordRecoveryController.php:58`, `app/Http/Controllers/Auth/PasswordRecoveryController.php:59`.
- `InitiatePasswordRecoveryAction` delegates directly to `PasswordRecoveryService::initiateRecovery()`: `app/Core/Auth/Actions/InitiatePasswordRecoveryAction.php:16`, `app/Core/Auth/Actions/InitiatePasswordRecoveryAction.php:18`.
- `PasswordRecoveryService::initiateRecovery()` chooses the path from the input string matching a phone regex, not from the user role: `app/Core/Auth/Services/PasswordRecoveryService.php:56`, `app/Core/Auth/Services/PasswordRecoveryService.php:66`, `app/Core/Auth/Services/PasswordRecoveryService.php:68`, `app/Core/Auth/Services/PasswordRecoveryService.php:72`.
- The email path sets `$channel = 'email'` and dispatches `DispatchPasswordResetOtpJob` without a phone: `app/Core/Auth/Services/PasswordRecoveryService.php:181`, `app/Core/Auth/Services/PasswordRecoveryService.php:184`, `app/Core/Auth/Services/PasswordRecoveryService.php:217`, `app/Core/Auth/Services/PasswordRecoveryService.php:218`, `app/Core/Auth/Services/PasswordRecoveryService.php:233`.
- The job sends email by calling `$user->notify(new ResetPasswordNotification(...))`: `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:67`, `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:68`.
- `ResetPasswordNotification` uses only the `mail` channel: `app/Notifications/Auth/ResetPasswordNotification.php:22`, `app/Notifications/Auth/ResetPasswordNotification.php:24`.

## 1. Channel Selection Logic

The password-recovery channel is selected before user lookup by whether the submitted `input` matches `PasswordRecoveryService::PHONE_PATTERN`. A phone-shaped input goes to `initiatePhoneRecovery()`, otherwise the service treats the input as email and goes to `initiateEmailRecovery()`: `app/Core/Auth/Services/PasswordRecoveryService.php:46`, `app/Core/Auth/Services/PasswordRecoveryService.php:56`, `app/Core/Auth/Services/PasswordRecoveryService.php:66`, `app/Core/Auth/Services/PasswordRecoveryService.php:68`, `app/Core/Auth/Services/PasswordRecoveryService.php:72`.

The phone path looks up the user by phone, requires the stored phone to be non-empty, sets `$channel = 'whatsapp'`, stores OTP fields, stores the reset session keys, and dispatches `DispatchPasswordResetOtpJob` with the selected channel and phone: `app/Core/Auth/Services/PasswordRecoveryService.php:126`, `app/Core/Auth/Services/PasswordRecoveryService.php:128`, `app/Core/Auth/Services/PasswordRecoveryService.php:134`, `app/Core/Auth/Services/PasswordRecoveryService.php:136`, `app/Core/Auth/Services/PasswordRecoveryService.php:159`, `app/Core/Auth/Services/PasswordRecoveryService.php:160`, `app/Core/Auth/Services/PasswordRecoveryService.php:162`, `app/Core/Auth/Services/PasswordRecoveryService.php:175`.

The email path looks up the user by email, requires a deliverable email, checks `canRequestPasswordReset()`, sets `$channel = 'email'`, stores OTP fields, stores the reset session keys, and dispatches `DispatchPasswordResetOtpJob` with the selected channel: `app/Core/Auth/Services/PasswordRecoveryService.php:181`, `app/Core/Auth/Services/PasswordRecoveryService.php:183`, `app/Core/Auth/Services/PasswordRecoveryService.php:184`, `app/Core/Auth/Services/PasswordRecoveryService.php:190`, `app/Core/Auth/Services/PasswordRecoveryService.php:194`, `app/Core/Auth/Services/PasswordRecoveryService.php:217`, `app/Core/Auth/Services/PasswordRecoveryService.php:218`, `app/Core/Auth/Services/PasswordRecoveryService.php:220`, `app/Core/Auth/Services/PasswordRecoveryService.php:233`.

There is no role-based channel branch in `PasswordRecoveryService`; the only role-sensitive call in the initiation paths is the shared `canRequestPasswordReset()` gate: `app/Core/Auth/Services/PasswordRecoveryService.php:136`, `app/Core/Auth/Services/PasswordRecoveryService.php:194`.

No Admin special-case exists in `PasswordRecoveryController`; it validates the single `input` field, runs Turnstile, calls the same action, and redirects to the OTP form: `app/Http/Controllers/Auth/PasswordRecoveryController.php:39`, `app/Http/Controllers/Auth/PasswordRecoveryController.php:41`, `app/Http/Controllers/Auth/PasswordRecoveryController.php:48`, `app/Http/Controllers/Auth/PasswordRecoveryController.php:59`, `app/Http/Controllers/Auth/PasswordRecoveryController.php:74`.

## 2. `canRequestPasswordReset()`

`User::canRequestPasswordReset()` applies this role gating:

- Admin: always returns `true`: `app/Domains/Users/Models/User.php:213`, `app/Domains/Users/Models/User.php:215`, `app/Domains/Users/Models/User.php:216`.
- Any role with `account_claimed_at` set: returns `true`: `app/Domains/Users/Models/User.php:219`, `app/Domains/Users/Models/User.php:220`.
- Any role that `wasProvisionedWithAdminPassword()`: returns `true`: `app/Domains/Users/Models/User.php:223`, `app/Domains/Users/Models/User.php:224`.
- Therapist with neither claimed account nor admin-password provisioning: returns `false`: `app/Domains/Users/Models/User.php:227`, `app/Domains/Users/Models/User.php:228`.
- Patient, after the checks above, passes only if an activation token for the user has `consumed_at` set: `app/Domains/Users/Models/User.php:231`, `app/Domains/Users/Models/User.php:233`, `app/Domains/Users/Models/User.php:234`.

Supporting definitions:

- `account_claimed_at` is cast as datetime and exposed in fillable fields: `app/Domains/Users/Models/User.php:59`, `app/Domains/Users/Models/User.php:90`.
- `wasProvisionedWithAdminPassword()` returns true only when the account is unclaimed, `portal_enabled_at` is present, and the user has no activation token rows: `app/Domains/Users/Models/User.php:176`, `app/Domains/Users/Models/User.php:178`, `app/Domains/Users/Models/User.php:182`.
- The method comment says unactivated token-path accounts should use activation WhatsApp instead of password recovery: `app/Domains/Users/Models/User.php:207`, `app/Domains/Users/Models/User.php:210`, `app/Domains/Users/Models/User.php:211`.

Conclusion: Admin is not insulated by a stricter onboarding gate. Admin can request password reset regardless of `account_claimed_at`, activation tokens, or phone presence.

## 3. Admin Seeding / Provisioning

The canonical database seeder calls `AdminAccountSeeder` before demo therapist/patient data: `database/seeders/DatabaseSeeder.php:25`, `database/seeders/DatabaseSeeder.php:33`.

`AdminAccountSeeder` defines three demo admin emails and uses `User::factory()->admin()->raw(...)` in `updateOrCreate()`, overriding names and email, then explicitly setting role and active status: `database/seeders/AdminAccountSeeder.php:25`, `database/seeders/AdminAccountSeeder.php:27`, `database/seeders/AdminAccountSeeder.php:45`, `database/seeders/AdminAccountSeeder.php:46`, `database/seeders/AdminAccountSeeder.php:49`, `database/seeders/AdminAccountSeeder.php:53`, `database/seeders/AdminAccountSeeder.php:55`, `database/seeders/AdminAccountSeeder.php:56`.

The factory default includes both an email and a phone; the admin factory hook assigns the Admin role after creation, while `AdminAccountSeeder` also sets the role value explicitly in the raw attributes: `database/factories/UserFactory.php:31`, `database/factories/UserFactory.php:32`, `database/factories/UserFactory.php:68`, `database/factories/UserFactory.php:70`, `database/factories/UserFactory.php:71`, `database/seeders/AdminAccountSeeder.php:55`.

The users table itself permits both `email` and `phone` to be nullable, so the schema does not require phone-on-file for admins: `database/migrations/0001_01_01_000000_create_users_table.php:24`, `database/migrations/0001_01_01_000000_create_users_table.php:25`, `database/migrations/0001_01_01_000000_create_users_table.php:31`.

The optional full demo seeder provisions the canonical `admin@example.com` with a fixed phone and then updates its role to Admin: `database/seeders/FullDemoDatasetSeeder.php:183`, `database/seeders/FullDemoDatasetSeeder.php:185`, `database/seeders/FullDemoDatasetSeeder.php:186`, `database/seeders/FullDemoDatasetSeeder.php:191`, `database/seeders/FullDemoDatasetSeeder.php:198`.

Conclusion: By convention, seeded Admin accounts have both email and phone. By schema and recovery logic, Admin accounts can still be email-only.

## 4. Current Admin Account(s) In Database

Read-only query used:

```sql
select
  id,
  case when nullif(trim(email),'') is null then 'null' else 'set' end as email,
  case when nullif(trim(phone),'') is null then 'null' else 'set' end as phone
from users
where role = 'admin'
order by id;
```

Masked output:

| id | email | phone |
| --- | --- | --- |
| 1 | set | set |
| 2 | set | set |
| 3 | set | set |
| 13 | set | set |
| 14 | set | set |
| 15 | set | set |

The role enum value is `admin`: `app/Domains/Users/Enums/UserRole.php:7`, `app/Domains/Users/Enums/UserRole.php:9`.

## 5. Fallback Behavior

The channel is fixed when `DispatchPasswordResetOtpJob` is created. Phone recovery dispatches the job with `$channel = 'whatsapp'` and the phone: `app/Core/Auth/Services/PasswordRecoveryService.php:159`, `app/Core/Auth/Services/PasswordRecoveryService.php:160`, `app/Core/Auth/Services/PasswordRecoveryService.php:175`. Email recovery dispatches the job with `$channel = 'email'`: `app/Core/Auth/Services/PasswordRecoveryService.php:217`, `app/Core/Auth/Services/PasswordRecoveryService.php:218`, `app/Core/Auth/Services/PasswordRecoveryService.php:233`.

The job branches only on `$this->channel === 'whatsapp'`; WhatsApp sends through `IMessageChannel`, while the else branch sends `ResetPasswordNotification` by mail: `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:53`, `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:54`, `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:61`, `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:67`, `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:68`.

If a WhatsApp send throws `MessageDeliveryException`, the job clears the rate limiter and OTP fields, logs failure, writes an audit log, and returns. It does not fall back to email: `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:70`, `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:71`, `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:73`, `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:79`, `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:92`, `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:104`.

If WhatsApp is selected but the resolved phone is empty inside the job, it returns without sending and without falling back: `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:54`, `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:55`, `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:57`, `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:58`.

`NotificationDispatcher` is for activation messages, not this password-reset OTP job. Its activation send also has no email fallback: no phone logs `notification.skipped_no_phone` and returns; delivery exceptions are swallowed after logging: `app/Domains/Automation/Services/NotificationDispatcher.php:23`, `app/Domains/Automation/Services/NotificationDispatcher.php:25`, `app/Domains/Automation/Services/NotificationDispatcher.php:27`, `app/Domains/Automation/Services/NotificationDispatcher.php:37`, `app/Domains/Automation/Services/NotificationDispatcher.php:49`, `app/Domains/Automation/Services/NotificationDispatcher.php:59`.

Conclusion: No channel fallback exists in the password-recovery OTP flow. The selected channel is fixed per request/resend.

## 6. Admin-Specific Bypass Search

No public Admin-specific password-recovery bypass was found in the routed forgot/reset flow. The guest recovery routes are the shared OTP flow and then Fortify's reset-password form/store: `routes/web.php:49`, `routes/web.php:53`, `routes/web.php:56`, `routes/web.php:62`, `routes/web.php:65`, `routes/web.php:68`.

OTP verification is required to create the password reset token in this custom flow: `PasswordRecoveryController::verifyOtp()` reads `password_reset_user_id` from session, calls `VerifyPasswordResetOtpAction`, and only then redirects to the reset route with the token: `app/Http/Controllers/Auth/PasswordRecoveryController.php:109`, `app/Http/Controllers/Auth/PasswordRecoveryController.php:115`, `app/Http/Controllers/Auth/PasswordRecoveryController.php:123`, `app/Http/Controllers/Auth/PasswordRecoveryController.php:124`, `app/Http/Controllers/Auth/PasswordRecoveryController.php:129`, `app/Http/Controllers/Auth/PasswordRecoveryController.php:133`.

`VerifyPasswordResetOtpAction` delegates to `PasswordRecoveryService::verifyOtp()`, which validates the OTP, requires active OTP fields, checks expiry, increments attempts, verifies the hash, clears OTP fields, and then creates a password broker token: `app/Core/Auth/Actions/VerifyPasswordResetOtpAction.php:20`, `app/Core/Auth/Actions/VerifyPasswordResetOtpAction.php:22`, `app/Core/Auth/Services/PasswordRecoveryService.php:75`, `app/Core/Auth/Services/PasswordRecoveryService.php:77`, `app/Core/Auth/Services/PasswordRecoveryService.php:86`, `app/Core/Auth/Services/PasswordRecoveryService.php:90`, `app/Core/Auth/Services/PasswordRecoveryService.php:96`, `app/Core/Auth/Services/PasswordRecoveryService.php:104`, `app/Core/Auth/Services/PasswordRecoveryService.php:110`, `app/Core/Auth/Services/PasswordRecoveryService.php:112`.

The final reset form submission uses the password broker token and `ResetUserPassword`: `app/Core/Auth/Http/Controllers/ResetPasswordController.php:30`, `app/Core/Auth/Http/Controllers/ResetPasswordController.php:32`, `app/Core/Auth/Http/Controllers/ResetPasswordController.php:54`, `app/Core/Auth/Http/Controllers/ResetPasswordController.php:57`, `app/Core/Auth/Http/Controllers/ResetPasswordController.php:65`; Fortify is configured to use `ResetUserPassword`: `app/Providers/FortifyServiceProvider.php:56`, `app/Providers/FortifyServiceProvider.php:58`.

There is an admin-panel action named `AdminResetUserPasswordAction`, but it is explicitly for admins resetting Therapist or Patient accounts, not Admin accounts. Its role match only supports `UserRole::Therapist` and `UserRole::Patient`; the default branch throws: `app/Core/Auth/Actions/AdminResetUserPasswordAction.php:21`, `app/Core/Auth/Actions/AdminResetUserPasswordAction.php:43`, `app/Core/Auth/Actions/AdminResetUserPasswordAction.php:44`, `app/Core/Auth/Actions/AdminResetUserPasswordAction.php:45`, `app/Core/Auth/Actions/AdminResetUserPasswordAction.php:46`. The call sites are patient and therapist admin pages: `app/Filament/Admin/Pages/PatientDetail.php:267`, `app/Filament/Admin/Pages/PatientDetail.php:270`, `app/Filament/Admin/Pages/Therapist/TherapistDetails.php:1139`, `app/Filament/Admin/Pages/Therapist/TherapistDetails.php:1143`.

Fortify's built-in reset-password feature is disabled in config, with a comment stating password recovery is handled by `PasswordRecoveryController`: `config/fortify.php:157`, `config/fortify.php:160`, `config/fortify.php:161`.

Conclusion: I found no code path where Admin skips OTP for self-service password recovery, no Admin magic-link path, and no direct Admin self-reset bypass in the audited routes/actions.

## Stop-Gate Summary

- Admin is not role-routed to WhatsApp by default.
- Admin is allowed through `canRequestPasswordReset()` unconditionally.
- The recovery channel depends on what the user submits: phone-shaped input means WhatsApp; email-shaped input means mail.
- Seeded/current Admin accounts have both email and phone, but the schema allows email-only admins.
- If an email-only Admin requests reset by email, the OTP uses `ResetPasswordNotification` over the `mail` notification channel, which is the same email pipeline exposed to Outlook/Hotmail silent-drop risk.
- No password-recovery fallback from WhatsApp to email, or email to WhatsApp, was found.
- No Admin-specific OTP bypass was found.

