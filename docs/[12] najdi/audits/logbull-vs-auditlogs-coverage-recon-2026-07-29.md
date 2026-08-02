# LogBull vs audit_logs Coverage Recon

Date: 2026-07-29

## Scope

- Read-only recon only.
- No application code changed.
- `app/` effective LogBull coverage was evaluated as:
  - direct `Log::channel('logbull')` calls
  - plain `Log::...` / `Log::log(...)` calls that route through the default `stack`
  - `config/logging.php` sets `logging.default=stack` and `stack.channels=['single','logbull']`
  - `app/Providers/LogBullServiceProvider.php` removes `logbull` from `stack` only in `testing` or when `LOGBULL_PROJECT_ID` is empty

## Counts

- Effective LogBull-reaching call sites in `app/`: `71`
- Direct `Log::channel('logbull')` call sites in `app/`: `17`
- Stack/default-channel call sites in `app/` that also reach LogBull in normal environments: `54`
- `AuditLogService` write call sites in `app/`: `95`

## Redaction Boundary

- `LogRedactor` is **not** applied at the LogBull channel boundary itself.
- Evidence:
  - `config/logging.php` wires `logbull` through `\LogBull\Handlers\LaravelHandler::class`
  - `vendor/logbull/logbull/src/Handlers/LaravelHandler.php` only builds a Monolog logger and pushes the transport handler
  - there is no LogBull channel `tap`, processor, formatter, or wrapper that injects `LogRedactor`
- Result:
  - redaction is currently **call-site dependent**
  - any LogBull-reaching call that logs raw exception objects, raw exception messages, raw traces, raw URLs, or spread payloads can bypass redaction

## Findings Summary

- Most LogBull usage is correctly technical/operational: exception reporting, queue failures, delivery retries, CSP violations, dependency health, slow queries.
- The clearest business/compliance gap on the LogBull side is `app/Console/Commands/CheckSubscriptionExpiryCommand.php:85`, where subscription expiry state is mutated and only written to stack/LogBull.
- Two auth/recovery success-path events are also only on stack/LogBull and look durable enough to consider auditing:
  - `app/Core/Auth/Services/PasswordRecoveryService.php:142`
  - `app/Core/Auth/Services/PasswordRecoveryService.php:189`
  - `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:107`
- A smaller boundary-stretch exists in the other direction: several `audit_logs` actions are operational failure/lifecycle markers rather than pure user-on-record activity, especially backup failures, export failures, reminder failure/skip states, storage cleanup failures, and post-commit failure cleanup.

## LogBull Call Sites

| File:Line | Level | Trigger | Message / payload shape | Identifying context | PHI risk | Business-event flag |
| --- | --- | --- | --- | --- | --- | --- |
| `app/Domains/Backups/Console/RunDatabaseBackupCommand.php:72` | `error` | scheduled backup failure path when failure notification cannot be sent | masked notification error string | none | Low | No |
| `app/Domains/Backups/Console/RunDatabaseBackupCommand.php:77` | `error` | scheduled backup command failure | `exception_class`, masked error | none | Low | No |
| `app/Domains/Exports/Actions/GenerateTherapistExportAction.php:338` | `warning` | export action skips unreadable patient document | `patient_document_id`, `exception_class`, masked error | patient document id | Medium | No |
| `app/Domains/Exports/Jobs/GenerateTherapistExportJob.php:169` | dynamic via `Log::log` | export job helper for failed status/audit/notification/generation logging | `therapist_export_request_id`, `exception_class`, masked error | export request id | Low | No |
| `app/Domains/PatientPortal/Services/AccountActivationService.php:206` | `warning` | invalid/expired activation token path | `token_hash`, requester IP | token hash, IP | Medium | No |
| `app/Domains/PatientPortal/Services/AccountActivationService.php:215` | `warning` | invalid/expired activation token path | `token_hash`, requester IP | token hash, IP | Medium | No |
| `app/Domains/PatientPortal/Services/AccountActivationService.php:224` | `warning` | invalid/expired activation token path | `token_hash`, requester IP | token hash, IP | Medium | No |
| `app/Domains/PatientPortal/Services/AccountActivationService.php:242` | `error` | account activation exception path | `user_id`, masked contact, raw exception message | user id | High | No |
| `app/Domains/PatientPortal/Actions/SendPatientCaseReportEmailAction.php:121` | `info` | queued case-report delivery skipped | `injury_id`, `reason` | injury id | Low | Duplicate with audit |
| `app/Domains/PatientPortal/Actions/QueuePatientCaseReportEmailAction.php:117` | `error` | case-report email coordination/dispatch failure | `injury_id`, `trigger`, `stage`, `exception_class`, masked error | injury id | Low | Duplicate with audit |
| `app/Domains/PatientPortal/Jobs/SendPatientCaseReportEmailJob.php:48` | `warning` | queued case-report retry path | `injury_id`, `attempt`, `exception_class`, masked error | injury id | Low | No |
| `app/Domains/Appointments/Jobs/SendAppointmentReminderJob.php:92` | dynamic via `Log::log` | reminder retry/permanent-failure helper | `appointment_id`, attempt metadata, `exception_class`, masked error | appointment id | Low | No |
| `app/Domains/Automation/Services/NotificationDispatcher.php:29` | `warning` | patient activation message skipped because no phone was resolvable | `user_id`, raw request URL | user id, URL | Medium | Yes, borderline |
| `app/Domains/Automation/Services/NotificationDispatcher.php:51` | `error` | activation message delivery exception | `exception_class`, masked message, `user_id` | actor user id | Low | No |
| `app/Domains/Automation/Channels/WhatsAppChannel.php:51` | `error` | Twilio WhatsApp send failure | `exception_class`, masked message, raw request URL, `user_id` | URL, actor user id | Medium | No |
| `app/Domains/Notifications/Jobs/BroadcastNotificationsJob.php:62` | `warning` | admin broadcast recipient creation failure | `from_user_id`, `to_user_id`, `exception_class` | sender/recipient ids | Low | No |
| `app/Domains/Notifications/Jobs/BroadcastNotificationsJob.php:69` | `warning` | same recipient failure mirrored directly to `logbull` | `from_user_id`, `to_user_id`, `exception_class` | sender/recipient ids | Low | No |
| `app/Domains/Subscriptions/Jobs/SendSubscriptionExpiryWhatsAppJob.php:159` | `error` | subscription expiry WhatsApp failure / audit-failure helper | `delivery_id`, `exception_class`, masked error | delivery id | Low | No |
| `app/Domains/Storage/Services/R2ObjectCleanupService.php:131` | `error` | R2 delete failure recorder | `source_type`, `source_id`, `path_hash`, `reason`, `exception_class`, masked error | source id, path hash | Low | Duplicate with audit |
| `app/Domains/Storage/Services/R2ObjectCleanupService.php:148` | `error` | audit-write failure while recording R2 delete failure | `source_type`, `source_id`, `path_hash`, `exception_class`, masked error | source id, path hash | Low | No |
| `app/Domains/Storage/Services/StorageService.php:183` | `warning` | quota threshold crossed after upload | `therapist_id`, used bytes, quota, percent | therapist profile id | Low | No |
| `app/Domains/Storage/Support/UploadGuard.php:98` | `warning` | upload blocked because quota exceeded | `therapist_id`, quota MB, file size | therapist profile id | Low | Yes, borderline |
| `app/Domains/Patients/Services/MonthlyNeglectedCasesReportService.php:101` | `warning` | monthly neglected-cases report skipped because therapist email missing | `therapist_profile_id`, `therapist_user_id`, report month | therapist ids | Low | No |
| `app/Domains/Patients/Services/MonthlyNeglectedCasesReportService.php:134` | `error` | report state update failure after delivery problem | `therapist_user_id`, report month, exception type | therapist user id | Low | No |
| `app/Domains/Patients/Services/MonthlyNeglectedCasesReportService.php:142` | `error` | report delivery failure | `therapist_profile_id`, `therapist_user_id`, month, exception type, masked message | therapist ids | Low | No |
| `app/Domains/Patients/Services/MonthlyNeglectedCasesReportService.php:168` | `error` | audit-write failure for monthly report send | `therapist_user_id`, report month, exception type | therapist user id | Low | No |
| `app/Domains/Therapists/Services/PatientLimitNotificationService.php:119` | `warning` | patient-limit notification creation failure | `therapist_user_id`, current count, max patients | therapist user id | Low | No |
| `app/Domains/Therapists/Listeners/SendTherapistActivationMessageListener.php:72` | `error` | therapist activation WhatsApp failure | `user_id`, raw error message | user id | High | No |
| `app/Domains/Contact/Services/ContactSubmissionService.php:29` | `error` | contact-submission mail delivery failure | `submission_id`, exception type, mailer | submission id | Low | No |
| `app/Console/Commands/SendSubscriptionExpiryWhatsAppCommand.php:112` | `error` | command-layer subscription expiry WhatsApp dispatch failure | `delivery_id`, `exception_class`, masked error | delivery id | Low | No |
| `app/Console/Commands/CheckSubscriptionExpiryCommand.php:85` | `warning` | command marks latest subscription expired and notifies | `therapist_user_id`, `plan_id` | therapist user id, plan id | Low | **Yes** |
| `app/Filament/Physio/Pages/Settings.php:154` | `error` | therapist self-service currency save failure | raw exception object | implicit current therapist context | High | No |
| `app/Filament/Physio/Pages/Settings.php:321` | `error` | device revoke UI failure | raw exception object | implicit current therapist context | High | No |
| `app/Filament/Physio/Pages/Settings.php:477` | `error` | therapist self-service profile save failure | raw exception object | implicit current therapist context | High | No |
| `app/Filament/Physio/Pages/Settings.php:488` | `error` | therapist self-service password change failure | raw exception object | implicit current therapist context | High | No |
| `app/Filament/Physio/Pages/Finance/IncomeStatement.php:356` | `error` | display currency persist failure | raw exception object | implicit finance UI context | High | No |
| `app/Filament/Physio/Pages/Finance/IncomeStatement.php:459` | `error` | transaction create failure | raw exception object | implicit finance record context | High | No |
| `app/Filament/Physio/Pages/Finance/IncomeStatement.php:688` | `error` | transaction update failure | raw exception object | implicit finance record context | High | No |
| `app/Filament/Physio/Pages/Finance/IncomeStatement.php:730` | `error` | transaction delete failure | raw exception object | implicit finance record context | High | No |
| `app/Filament/Physio/Patients/Concerns/RecordsSessionPayment.php:106` | `error` | session payment failed because system category missing | `LogRedactor::exceptionContext(...)` with file/line/trace/url/user_id | current user id, URL | High | No |
| `app/Filament/Physio/Patients/Concerns/RecordsSessionPayment.php:113` | `error` | session payment failure | `LogRedactor::exceptionContext(...)` with file/line/trace/url/user_id | current user id, URL | High | No |
| `app/Filament/Admin/Pages/SystemSettings.php:227` | `error` | admin-triggered manual DB backup failure | masked error string | implicit admin actor | Low | No |
| `app/Filament/Admin/Pages/SystemSettings.php:239` | `error` | admin-triggered manual DB backup failure | masked error string | implicit admin actor | Low | No |
| `app/Filament/Admin/Pages/SystemSettings.php:332` | `error` | admin settings save failure | raw exception object | implicit admin actor | High | No |
| `app/Core/Security/Actions/VerifyTurnstileTokenAction.php:39` | `warning` | missing Turnstile token threshold reached | IP, hit count | IP | Low | No |
| `app/Core/Security/Actions/VerifyTurnstileTokenAction.php:54` | `warning` | Turnstile verification failure | error codes, IP | IP | Low | No |
| `app/Core/Security/Jobs/LogCspViolationJob.php:38` | `warning` | CSP violation report job | `document_uri`, `violated_directive`, `blocked_uri` | URIs | Medium | No |
| `app/Core/Logging/FilterApplyDebugLogger.php:35` | `warning` | filter-apply slow query logger | spread payload with `screen`, filter conditions, queries, returned data | potential query/result context | High | No |
| `app/Core/Logging/FilterApplyDebugLogger.php:58` | `error` | filter-apply exception logger | same spread payload plus `exception_class`, masked message | potential query/result context | High | No |
| `app/Core/Auth/Services/PasswordRecoveryService.php:142` | `debug` | phone-based password recovery initiated | `user_id`, masked contact, IP | user id, masked contact, IP | Low | **Yes** |
| `app/Core/Auth/Services/PasswordRecoveryService.php:189` | `debug` | email-based password recovery initiated | `user_id`, masked contact, IP | user id, masked contact, IP | Low | **Yes** |
| `app/Core/Auth/Services/LoginAttemptService.php:95` | `error` | account permanently blocked after failed-login threshold | `user_id`, masked contact, IP | user id, masked contact, IP | Low | Duplicate with audit |
| `app/Core/Auth/Actions/SendLoginReadyMessageAction.php:41` | `error` | login-ready WhatsApp delivery failure | `user_id`, raw error message | user id | High | No |
| `app/Core/Auth/Middleware/EnsureUserIsPatient.php:25` | `warning` | unauthorized route access | `user_id`, masked contact, URL, middleware | user id, URL | Medium | No |
| `app/Core/Auth/Middleware/EnsureUserIsAdmin.php:23` | `warning` | unauthorized route access | `user_id`, masked contact, URL, middleware | user id, URL | Medium | No |
| `app/Core/Auth/Middleware/EnsureUserIsPhysioTherapist.php:25` | `warning` | unauthorized route access | `user_id`, masked contact, URL, middleware | user id, URL | Medium | No |
| `app/Core/Auth/Middleware/FilamentRedirectToLogin.php:84` | `warning` | unauthorized Filament access path | `user_id`, masked contact, URL, middleware | user id, URL | Medium | No |
| `app/Core/Auth/Middleware/FilamentRedirectToLogin.php:99` | `warning` | unauthorized Filament access path | `user_id`, masked contact, URL, middleware | user id, URL | Medium | No |
| `app/Core/Auth/Jobs/DispatchAccountLockoutNotificationJob.php:74` | `debug` | lockout notification sent | `user_id`, delivery channel | user id | Low | Duplicate with audit |
| `app/Core/Auth/Jobs/DispatchAccountLockoutNotificationJob.php:93` | `error` | lockout notification delivery failure on default stack | `user_id`, channel, raw exception message | user id | High | No |
| `app/Core/Auth/Jobs/DispatchAccountLockoutNotificationJob.php:101` | `error` | fallback direct-LogBull lockout notification failure | `user_id`, channel, raw error message | user id | High | No |
| `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:79` | `error` | OTP delivery failure | `user_id`, masked contact, channel, raw exception message | user id | High | No |
| `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:86` | `error` | reset flow failure after OTP delivery exception | `user_id`, masked contact, raw exception message | user id | High | No |
| `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:107` | `debug` | OTP generated and dispatched successfully | `user_id`, masked contact, channel | user id | Low | **Yes** |
| `app/Core/Auth/Http/Controllers/ResetPasswordController.php:44` | `warning` | reset-submit rate limit exceeded | masked contact, IP | masked contact, IP | Low | No |
| `app/Core/Health/Listeners/CheckDependencyHealth.php:26` | `error` | DB health check failure | raw exception object | none | High | No |
| `app/Core/Health/Listeners/CheckDependencyHealth.php:47` | `error` | Redis health check failure | raw exception object | none | High | No |
| `app/Core/ExceptionHandling/UncaughtExceptionReporter.php:34` | `error` | uncaught exception reporter | redacted exception context with message/file/line/trace/url/user_id | URL, user id | High | No |
| `app/Providers/AppServiceProvider.php:374` | `warning` | global DB listener for slow queries | SQL text, binding count/types, elapsed time | SQL text | Medium | No |
| `app/Providers/AppServiceProvider.php:382` | `error` | queue failure listener | job name, connection, queue, raw exception message, raw trace | queue/job names, trace | High | No |
| `app/Http/Controllers/PublicSite/ContactController.php:56` | `error` | contact submission persistence failure | exception type and class-name string | none | Low | No |

## audit_logs Call Sites

| File:Line | Action type | Trigger | Recorded fields | Boundary fit |
| --- | --- | --- | --- | --- |
| `app/Domains/Backups/Actions/GenerateManualDatabaseBackupAction.php:46` | `system.backup_manual_downloaded` | admin manually downloads encrypted backup | `filename`, `size_bytes`, `type=manual`, entity type `database_backup` | Operational/admin |
| `app/Domains/Backups/Actions/CreateScheduledDatabaseBackupAction.php:39` | `system.backup_completed` | scheduled backup generation/upload succeeds | `filename`, `disk_path`, `size_bytes`, `type=scheduled`, entity type `database_backup` | Operational |
| `app/Domains/Backups/Console/RunDatabaseBackupCommand.php:44` | `system.backup_failed` | scheduled backup command catches failure | `exception_class`, masked `error`, `type=scheduled`, entity type `database_backup` | Operational |
| `app/Domains/Exports/Actions/GenerateTherapistExportAction.php:153` | `therapist.export_generated` | export ZIP generation succeeds | `therapist_id`, `patient_count` | Business/admin |
| `app/Domains/Exports/Actions/GenerateTherapistExportDownloadUrlAction.php:42` | `therapist.export_downloaded` | admin requests export download URL | `therapist_id` | Business/admin |
| `app/Domains/Exports/Actions/RequestTherapistExportAction.php:44` | `therapist.export_requested` | admin requests therapist export | `therapist_id` | Business/admin |
| `app/Domains/Exports/Jobs/GenerateTherapistExportJob.php:136` | `therapist.export_failed` | queued export job marks request failed | `therapist_id`, `exception_class` | Mixed |
| `app/Domains/PatientPortal/Services/PatientReportViewService.php:50` | `patient.case_report_viewed` | patient/guardian views case report | no extra `new_values` | Business/patient |
| `app/Domains/PatientPortal/Services/PatientReportViewService.php:80` | `patient.session_report_viewed` | patient/guardian views session report | no extra `new_values` | Business/patient |
| `app/Domains/PatientPortal/Services/PatientPortalService.php:50` | `patient.reports_access_approved` | reports access approval | no extra `new_values` | Business/patient |
| `app/Domains/PatientPortal/Services/PatientPortalService.php:76` | `patient.reports_access_declined` | reports access decline | no extra `new_values` | Business/patient |
| `app/Domains/PatientPortal/Services/PatientPortalService.php:207` | `patient.reports_access_resent` | reports access invitation resent | no extra `new_values` | Business/patient |
| `app/Domains/PatientPortal/Actions/SendPatientCaseReportEmailAction.php:147` | dynamic: `patient.case_report_emailed` / `patient.case_report_email_skipped` | queued case-report send success or skip | success: `channel`, `recipient_kind`, `recipient_user_id`; skip: `reason` | Business/patient |
| `app/Domains/PatientPortal/Actions/QueuePatientCaseReportEmailAction.php:129` | dynamic: `patient.case_report_email_skipped` / `patient.case_report_email_failed` | queue orchestration skip/failure | skip: `reason`, `trigger`; failure: `injury_id`, `trigger`, `stage`, `exception_class`, masked `error` | Mixed |
| `app/Domains/PatientPortal/Actions/SendPatientActivationAction.php:54` | `patient.portal_activation_resent` | admin re-sends patient portal activation | `patient_id`, `actor_user_id` | Business/patient |
| `app/Domains/PatientPortal/Jobs/SendPatientCaseReportEmailJob.php:78` | `patient.case_report_email_failed` | queued job exhausts retries | `stage=delivery`, `attempts`, `exception_class`, masked `error` | Mixed |
| `app/Domains/PatientPortal/Listeners/SendActivationMessageListener.php:36` | `patient.portal_activation_sent` | patient portal account created event sends activation | no extra `new_values` | Business/patient |
| `app/Domains/Appointments/Services/AppointmentReminderService.php:40` | `reminder.skipped_feature_gate` | reminder arm blocked by feature gate | `appointment_id`, `trigger`, `therapist_id` | Mixed |
| `app/Domains/Appointments/Services/AppointmentReminderService.php:58` | `reminder.skipped_subscription_lockout` | reminder arm blocked by subscription lockout | `appointment_id`, `trigger`, `therapist_id` | Mixed |
| `app/Domains/Appointments/Services/AppointmentReminderService.php:94` | `reminder.skipped_less_than_24h` | reminder arm skipped because start < 24h | `appointment_id`, `trigger`, `appointment_start` | Mixed |
| `app/Domains/Appointments/Services/AppointmentReminderService.php:125` | `reminder.armed` | reminder job scheduled | `appointment_id`, `remind_at`, `trigger` | Business/automation |
| `app/Domains/Appointments/Services/AppointmentReminderService.php:183` | `reminder.skipped_no_contact` | reminder send skipped because no recipient resolved | `appointment_id` | Mixed |
| `app/Domains/Appointments/Services/AppointmentReminderService.php:216` | `reminder.sent` | reminder send succeeds | `appointment_id`, `channel`, `recipient_kind`, `attempt`, `template` | Business/automation |
| `app/Domains/Appointments/Services/AppointmentReminderService.php:243` | `reminder.failed_final` | reminder send permanently fails | `appointment_id`, `attempts`, `exception_class`, masked `error` | Mixed |
| `app/Domains/Appointments/Services/AppointmentService.php:78` | `appointment.location_type.set` | initial location type set | new `location_type` | Business |
| `app/Domains/Appointments/Services/AppointmentService.php:138` | `appointment.location_type.changed` | location type updated | old/new `location_type` | Business |
| `app/Domains/Exercises/Actions/UpdateExerciseAction.php:53` | `exercise.updated` | exercise update action | no extra `new_values` | Business |
| `app/Domains/Exercises/Actions/CreateExerciseAction.php:46` | `exercise.created` | exercise create action | `scope=therapist|admin` | Business |
| `app/Domains/Exercises/Actions/UploadExerciseDocumentFileAction.php:150` | `exercise.document_uploaded` | exercise document upload | `exercise_id`, `file_name`, `file_size`, `category` | Business |
| `app/Domains/Exercises/Actions/UploadExerciseImageFileAction.php:113` | `exercise.image_uploaded` | exercise image upload | `exercise_id`, `image_id`, `file_size`, `path` | Business |
| `app/Domains/Exercises/Actions/DeleteExerciseAction.php:49` | `exercise.deleted` | exercise delete action | `exercise_id` | Business |
| `app/Domains/Exercises/Actions/DeleteExerciseDocumentFileAction.php:58` | `exercise.document_deleted` | exercise document delete action | `exercise_id`, `file_name`, `category` | Business |
| `app/Domains/Notifications/Actions/BroadcastNotificationAction.php:65` | `admin.broadcast_notification_sent` | admin broadcasts system notification | `audience`, `recipient_count`, `title`, truncated `body`, optional `specific_user_ids`, entity type `admin_broadcast` | Business/admin |
| `app/Domains/Subscriptions/Services/TherapistSubscriptionAssignmentService.php:125` | `therapist.subscription_assigned` | admin/service assigns subscription | `subscription_id`, `plan_id`, durations, `subscription_ends_at` | Business/subscription |
| `app/Domains/Subscriptions/Services/TherapistSubscriptionAssignmentService.php:186` | `therapist.subscription_manual_days` | manual subscription days added | `subscription_id`, `days_added`, `subscription_ends_at` | Business/subscription |
| `app/Domains/Subscriptions/Services/TherapistSelfSubscriptionService.php:101` | `therapist.subscription_subscribed_demo` | therapist self-subscription demo flow | `subscription_id`, `plan_id`, duration, `total_price`, `subscription_ends_at` | Business/subscription |
| `app/Domains/Subscriptions/Services/TherapistSubscriptionCancellationService.php:96` | `therapist.subscription_cancelled` | cancellation service | old `subscription_ends_at`; new `subscription_id`, reset/new end dates, `cancelled_at`, `days_added`, `add_validity_day_id` | Business/subscription |
| `app/Domains/Subscriptions/Jobs/SendSubscriptionExpiryWhatsAppJob.php:113` | `therapist.subscription_expiry_whatsapp_sent` | expiry WhatsApp sent | `subscription_ends_at`, `channel`, `template`, `phone_last4` | Business/subscription |
| `app/Domains/Storage/Services/R2ObjectCleanupService.php:137` | `storage.r2_delete_failed` | unreferenced-object cleanup failure | `source_type`, `source_id`, `path_hash`, `reason`, `exception_class`, masked `error` | Operational |
| `app/Domains/Storage/Services/StorageService.php:99` | `therapist.storage_quota_changed` | admin changes therapist storage quota | old/new `quota_mb` | Business/admin |
| `app/Domains/System_Loggings/Listeners/RecordLoginAuditLogs.php:49` | `auth.login.failed` | auth failed event listener | masked login identifier | Security/business |
| `app/Domains/System_Loggings/Listeners/RecordLoginAuditLogs.php:62` | `auth.login.locked` | auth account lock event listener | masked login identifier, `locked_until`, `lock_duration_minutes`, `attempts` | Security/business |
| `app/Domains/System_Loggings/Listeners/RecordLoginAuditLogs.php:80` | `auth.login.blocked` | auth account blocked event listener | masked login identifier, `attempts` | Security/business |
| `app/Domains/System_Loggings/Listeners/RecordSubscriptionPlanAuditLogs.php:30` | `subscription.plan.created` (constant-backed) | subscription plan created event | serialized plan snapshot | Business/admin |
| `app/Domains/System_Loggings/Listeners/RecordSubscriptionPlanAuditLogs.php:41` | `subscription.plan.updated` (constant-backed) | subscription plan updated event | `previousAttributes`, `currentAttributes` | Business/admin |
| `app/Domains/System_Loggings/Listeners/RecordSubscriptionPlanAuditLogs.php:54` | `subscription.plan.deleted` (constant-backed) | subscription plan deleted event | deleted attributes | Business/admin |
| `app/Domains/Patients/Services/PatientService.php:209` | `patient.created` | patient create flow | `file_no`, `therapist_profile_id` | Business/patient |
| `app/Domains/Patients/Services/PatientService.php:221` | `patient.reports_access_auto_approved` | patient create flow auto-approves report access | no extra `new_values` | Business/patient |
| `app/Domains/Patients/Services/PatientService.php:421` | `patient.deactivated` | patient deactivation | `revoked_session_count` | Business/patient |
| `app/Domains/Patients/Services/PatientService.php:441` | `patient.reactivated` | patient reactivation | no extra `new_values` | Business/patient |
| `app/Domains/Patients/Services/PatientService.php:553` | `patient.guardian_linked` | guardian linked to patient | `patient_id`, `guardian_user_id`, `relationship`, `guardian_was_existing` | Business/patient |
| `app/Domains/Patients/Services/MonthlyNeglectedCasesReportService.php:155` | `patient.monthly_neglected_cases_report_sent` | neglected-cases XLSX emailed | `report_month`, `row_count`, `format`, `channel` | Mixed |
| `app/Domains/Patients/Services/AdminPatientService.php:168` | `patient.identity_updated` | admin patient identity update wrapper | no extra `new_values` | Business/patient |
| `app/Domains/Patients/Services/PatientIdentityService.php:108` | `patient.identity_field_updated` | per-field patient identity change | old/new `field`, serialized `value`, `actor_role` | Business/patient |
| `app/Domains/Patients/Actions/UploadPatientDocumentFileAction.php:130` | `patient.document_uploaded` | patient document upload | `patient_id`, `file_name`, `file_size`, `category` | Business/patient |
| `app/Domains/Patients/Actions/TransferGuardianPortalAccessAction.php:97` | `patient.guardian_portal_access_transferred` | guardian portal access transfer | old snapshot; new masked patient/guardian phone, `revoked_session_count` | Business/patient |
| `app/Domains/Patients/Actions/RemoveGuardianRelationshipAction.php:42` | `patient.guardian_relationship_removed` | guardian relationship removal | prior relationship snapshot in `old_values` | Business/patient |
| `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php:218` | `patient.created` | admin patient create flow | `file_no`, `therapist_profile_id` | Business/patient |
| `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php:230` | `patient.reports_access_auto_approved` | admin patient create flow auto-approves reports access | no extra `new_values` | Business/patient |
| `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php:262` | `patient.created_with_admin_password` | admin create flow sets explicit password | `user_id` | Business/patient |
| `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php:379` | `patient.guardian_linked` | admin patient create flow links guardian | `patient_id`, `guardian_user_id`, `relationship`, `guardian_was_existing` | Business/patient |
| `app/Domains/Patients/Actions/Patient/UnlinkPatientFromTherapistAction.php:71` | `patient.unlinked` | unlink/soft-delete patient from therapist | old values snapshot; new `outcome=soft_deleted`, `therapist_profile_id` | Business/patient |
| `app/Domains/Patients/Actions/Patient/CleanupOrphanedPatientUserAction.php:53` | `patient.user_orphan_cleanup` | orphaned patient user cleanup | identity snapshot, `reason=no_remaining_patient_or_guardian_links` | Mixed |
| `app/Domains/AdminAnalytics/Actions/ExportAdminAnalyticsAction.php:26` | `admin.analytics_exported` | admin analytics CSV export | `period`, `from`, `to`, `format`, entity type `admin_analytics` | Business/admin |
| `app/Domains/Settings/Services/AdminSettingService.php:56` | `settings.updated` | admin settings update service | diff array | Business/admin |
| `app/Domains/Injuries/Actions/CloseCaseAction.php:22` | `injury.closed` | case close action | `user_id`, `therapist_id` | Business/patient |
| `app/Domains/Injuries/Actions/UploadInjuryDocumentFileAction.php:144` | `injury.document_uploaded` | injury document upload | `injury_id`, `file_name`, `file_size`, `category` | Business/patient |
| `app/Domains/Injuries/Actions/CreateCaseAction.php:23` | `injury.opened` | case creation | `user_id`, `therapist_id` | Business/patient |
| `app/Domains/Therapists/Services/TherapistQuotaLimitService.php:63` | `therapist.quota_limit_added` | quota limit record created | old/new values plus `quota_limit_id`, `type`, `nb` | Business/admin |
| `app/Domains/Therapists/Services/TherapistService.php:143` | `therapist.created` | therapist create flow | `type`, `license_nb` | Business/admin |
| `app/Domains/Therapists/Services/TherapistService.php:171` | `therapist.created_with_admin_password` | therapist create flow with explicit password | `user_id` | Business/admin |
| `app/Domains/Therapists/Services/TherapistService.php:204` | `therapist.creation_post_commit_failed` | post-commit create follow-up failed | `failed_step`, `exception_class` | Operational |
| `app/Domains/Therapists/Services/TherapistService.php:375` | dynamic: `therapist.reactivated` / `therapist.suspended` | therapist status toggle | suspend path includes `revoked_session_count` | Business/admin |
| `app/Domains/Therapists/Services/TherapistService.php:425` | `therapist.deleted` | therapist delete flow | `therapist_user_id` | Business/admin |
| `app/Domains/Therapists/Services/TherapistService.php:641` | `therapist.plan_changed` | therapist plan changed | old values; new `plan_id`, `plan_name` | Business/admin |
| `app/Domains/Therapists/Actions/ResendTherapistActivationAction.php:58` | dynamic: `therapist.activation_message_sent` / `therapist.activation_message_resent` | resend therapist activation | `phone_last4` | Business/admin |
| `app/Domains/Therapists/Devices/Actions/RevokeDeviceSessionAction.php:49` | `device.session_revoked` | actor revokes device session | old fingerprint/browser/os/IP/session snapshot; new `revoked_at` | Security/business |
| `app/Domains/Therapists/Listeners/SendTherapistActivationMessageListener.php:60` | `therapist.activation_message_sent` | therapist account created event sends activation | `phone_last4` | Business/admin |
| `app/Domains/Contact/Actions/ExportContactSubmissionsAction.php:50` | `admin.contact_submissions_exported` | admin contact-submissions CSV export | filter summary, result count, `format`, entity type `contact_submissions` | Business/admin |
| `app/Console/Commands/CleanTherapistExports.php:51` | `therapist.export_expire_failed` | export cleanup expiry write failed | `therapist_id`, `exception_class`, masked `error` | Operational |
| `app/Console/Commands/CleanTherapistExports.php:72` | `therapist.export_expired` | export cleanup marks request expired | `therapist_id` | Mixed |
| `app/Console/Commands/ReconcileStuckTherapistExports.php:52` | `therapist.export_failed` | stuck export reconciler marks request failed | `therapist_id`, `source=reconciliation` | Mixed |
| `app/Core/Auth/Services/PasswordRecoveryService.php:264` | `password_recovery.no_email_on_file` | email recovery requested but user has no deliverable email | `user_id` | Mixed |
| `app/Core/Auth/Services/ResetUserPassword.php:42` | `user.other_sessions_revoked_on_reset` | user password reset revokes sessions | `user_id`, `revoked_session_count` | Security/business |
| `app/Core/Auth/Services/ResetUserPassword.php:53` | `user.password_reset_completed` | user password reset completes | `user_id`, `revoked_session_count` | Security/business |
| `app/Core/Auth/Services/DeviceDetectionService.php:149` | `device.new_login` | therapist logs in from new device | `browser_name`, `os_name`, `ip_address` | Security/business |
| `app/Core/Auth/Actions/SendLoginReadyMessageAction.php:62` | dynamic: `therapist.login_ready_message_sent` / `patient.login_ready_message_sent` | login-ready WhatsApp send succeeds | `user_id` | Business/admin |
| `app/Core/Auth/Actions/AdminResetUserPasswordAction.php:49` | dynamic: `therapist.password_reset_by_admin` / `patient.password_reset_by_admin` | admin resets patient/therapist password | `user_id`, `revoked_session_count` | Security/business |
| `app/Core/Auth/Responses/LoginResponse.php:172` | `patient.account_claimed` | first successful patient login claims portal account | old/new `account_claimed_at` | Business/patient |
| `app/Core/Auth/Responses/LoginResponse.php:180` | `patient.portal_activated` | same first-login claim path | old/new `account_claimed_at` | Business/patient |
| `app/Core/Auth/Responses/LoginResponse.php:219` | `patient.guardian_access_ended_on_claim` | patient claim ends guardian access | old guardian link snapshot; new `account_claimed_at` | Business/patient |
| `app/Core/Auth/Jobs/DispatchAccountLockoutNotificationJob.php:79` | `user.account_lockout_notified` | lockout notification sent | `user_id`, `channel` | Security/business |
| `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:92` | `password_recovery.whatsapp_delivery_failed` | OTP delivery exception path | `user_id`, `channel`, raw `exception` string | Operational/security |
| `app/Http/Controllers/Exports/PatientExportController.php:51` | `patient.case_report_downloaded` | patient case-report export download | no extra `new_values` | Business/patient |
| `app/Http/Controllers/Exports/PatientExportController.php:86` | `patient.session_report_downloaded` | patient session-report export download | no extra `new_values` | Business/patient |

## Recommended Moves

Only LogBull-side call sites are listed here, per Phase 1 output rules.

1. `app/Console/Commands/CheckSubscriptionExpiryCommand.php:85`
   Reason: this path is not just observability. It mutates real subscription state by marking the latest plan subscription expired, then notifies users/admins. That answers “what business record changed” more than “what happened to the code,” so it should arguably also write a durable `audit_logs` event such as a subscription-expired action.

2. `app/Core/Auth/Services/PasswordRecoveryService.php:142`
   Reason: phone-based password recovery initiation is a security-sensitive user/account event. Today it is only a stack/LogBull debug entry with masked contact and IP, and there is no durable record of the recovery request itself.

3. `app/Core/Auth/Services/PasswordRecoveryService.php:189`
   Reason: same as above for email-based password recovery initiation.

4. `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:107`
   Reason: successful OTP issuance/delivery is part of the password-recovery security trail. There is an audit entry for one failure mode (`password_recovery.whatsapp_delivery_failed`), but no matching durable success-path event.

5. `app/Domains/Storage/Support/UploadGuard.php:98`
   Reason: this is a borderline case, but it records a concrete user action being blocked against a business asset flow (document/file upload) rather than a mere system fault. If quota-blocked uploads matter for support/compliance disputes, a durable audit record would be more appropriate than LogBull-only visibility.

6. `app/Domains/Automation/Services/NotificationDispatcher.php:29`
   Reason: also borderline. It captures failure to deliver patient portal activation because no patient/guardian phone is resolvable. Since activation delivery is part of the patient-access lifecycle, a durable audit trail for “activation could not be sent because contact path was missing” may be valuable.

## No Action Needed

- `app/Core/ExceptionHandling/UncaughtExceptionReporter.php:34`, `app/Providers/AppServiceProvider.php:374`, `app/Providers/AppServiceProvider.php:382`, `app/Core/Security/Jobs/LogCspViolationJob.php:38`, `app/Core/Security/Actions/VerifyTurnstileTokenAction.php:39`, `app/Core/Security/Actions/VerifyTurnstileTokenAction.php:54`, `app/Core/Health/Listeners/CheckDependencyHealth.php:26`, and `app/Core/Health/Listeners/CheckDependencyHealth.php:47` are correctly technical/operational LogBull events.
- Delivery retry/failure logging that already has a paired durable business audit outcome looks correctly split, especially:
  - case-report email paths in `app/Domains/PatientPortal/...`
  - appointment reminder paths in `app/Domains/Appointments/...`
  - export/storage failure pairs in `app/Domains/Exports/...` and `app/Domains/Storage/...`
  - login block/lockout paths in `app/Core/Auth/...` plus `app/Domains/System_Loggings/Listeners/RecordLoginAuditLogs.php`
- Most `audit_logs` entries are appropriately business/compliance-oriented: patient lifecycle, therapist lifecycle, subscription assignment/cancellation, report downloads/views, portal access, document uploads, and admin exports/settings changes.
- Reverse-boundary items exist in `audit_logs`, but I would treat them as “worth reviewing later” rather than immediate misplacements in this phase. The strongest operational-leaning examples are:
  - `system.backup_completed`
  - `system.backup_failed`
  - `storage.r2_delete_failed`
  - `therapist.creation_post_commit_failed`
  - `password_recovery.whatsapp_delivery_failed`
  - `reminder.failed_final`
- PHI-risk note: the more urgent issue than reclassification is that LogBull redaction is not guaranteed centrally. Any LogBull-reaching call that logs raw exceptions, traces, URLs, or spread payloads should be treated as an independent privacy review item even when its destination classification is otherwise correct.

## Highest-Risk LogBull Call Sites For Privacy Review

These are not “move to audit_logs” recommendations; they are redaction-risk notes because they reach LogBull without guaranteed channel-level scrubbing.

- Raw exception object writes on the default stack:
  - `app/Filament/Physio/Pages/Settings.php:154`
  - `app/Filament/Physio/Pages/Settings.php:321`
  - `app/Filament/Physio/Pages/Settings.php:477`
  - `app/Filament/Physio/Pages/Settings.php:488`
  - `app/Filament/Physio/Pages/Finance/IncomeStatement.php:356`
  - `app/Filament/Physio/Pages/Finance/IncomeStatement.php:459`
  - `app/Filament/Physio/Pages/Finance/IncomeStatement.php:688`
  - `app/Filament/Physio/Pages/Finance/IncomeStatement.php:730`
  - `app/Core/Health/Listeners/CheckDependencyHealth.php:26`
  - `app/Core/Health/Listeners/CheckDependencyHealth.php:47`
- Raw exception message / trace writes:
  - `app/Providers/AppServiceProvider.php:382`
  - `app/Core/Auth/Jobs/DispatchAccountLockoutNotificationJob.php:93`
  - `app/Core/Auth/Jobs/DispatchAccountLockoutNotificationJob.php:101`
  - `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:79`
  - `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:86`
  - `app/Core/Auth/Actions/SendLoginReadyMessageAction.php:41`
  - `app/Domains/Therapists/Listeners/SendTherapistActivationMessageListener.php:72`
  - `app/Domains/PatientPortal/Services/AccountActivationService.php:242`
- Spread payloads or request URLs that can carry sensitive context:
  - `app/Core/Logging/FilterApplyDebugLogger.php:35`
  - `app/Core/Logging/FilterApplyDebugLogger.php:58`
  - `app/Domains/Automation/Channels/WhatsAppChannel.php:51`
  - `app/Domains/Automation/Services/NotificationDispatcher.php:29`
  - `app/Core/Auth/Middleware/EnsureUserIsPatient.php:25`
  - `app/Core/Auth/Middleware/EnsureUserIsAdmin.php:23`
  - `app/Core/Auth/Middleware/EnsureUserIsPhysioTherapist.php:25`
  - `app/Core/Auth/Middleware/FilamentRedirectToLogin.php:84`
  - `app/Core/Auth/Middleware/FilamentRedirectToLogin.php:99`
