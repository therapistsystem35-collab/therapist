# LogBull / audit_logs Closure Verification

Date: 2026-07-29

## Executive Finding

**This flow is not closed.** The System Activity page is reachable and the new audit writes are reachable, but the LogBull redaction/level tap is not actually applied at runtime.

Runtime inspection in the Docker PHP 8.4 app container returned:

- `config('logging.channels.logbull.tap')`: `App\Core\Logging\TapLogBullChannel`
- `Log::channel('logbull')->getLogger()->getHandlers()`: `Monolog\Handler\StreamHandler`
- `Log::channel('logbull')->getLogger()->getProcessors()`: empty array

Root cause from read-only inspection:

- Laravel's `LogManager::tap(...)` invokes tap classes with `Illuminate\Log\Logger`.
- `app/Core/Logging/TapLogBullChannel.php:13` type-hints `Monolog\Logger`.
- That type mismatch causes logger resolution to fall into Laravel's emergency logger path, so the LogBull channel resolves as a `StreamHandler` with no redaction processor.

Per this task's stop gate, no code was changed to fix it.

## Phase 1: Dead Code / Orphan Findings

| Check | Finding |
| --- | --- |
| Removed `SendPatientCaseReportEmailAction` `Log::info(...)` code | No current app or test code references the removed `Log::info('patient.case_report_email_skipped', ...)` call. |
| Stale docs referencing the removed info log as current behavior | `docs/najdi/audits/missing-email-behavior-audit.md:52` still describes the case-closed patient report path as writing both `Log::info(...)` and audit. Older recon docs also mention it, but those are historical snapshots. |
| Commented-out/dead `Log::` code in changed areas | None found. One unrelated test comment exists at `tests/Unit/Domains/Appointments/Services/AppointmentServiceTest.php:1049` saying "never an inline AuditLog::create()"; not dead logging code. |
| `LogBullRedactionProcessor` / `TapLogBullChannel` wired | Config references the tap at `config/logging.php:129`, but runtime invocation is broken by the tap signature mismatch described above. |
| Redundant call-site redaction conflicting with tap | `LogRedactor::exceptionContext(...)` remains at `app/Core/ExceptionHandling/UncaughtExceptionReporter.php:36` and `app/Filament/Physio/Patients/Concerns/RecordsSessionPayment.php:107,114`. These are not conflicting; they produce already-redacted arrays and would be safe to pass through a working channel redactor. |
| Four new audit calls reachable | Reachable and covered by scoped tests: subscription expiry scheduler, password recovery phone initiation, password recovery email initiation, and OTP sent. |
| SystemActivity page registered/discovered | Confirmed route: `GET|HEAD admin-dashboard/system-activity`, URL `http://localhost:8080/admin-dashboard/system-activity`. AdminPanelProvider discovers `app/Filament/Admin/Pages`. |
| Navigation sort collisions | Confirmed intended ordering: LogBull nav item sort `32`, System Activity `33`, Notifications `34`, Settings `35`. Existing `ContactSubmissions` is also sort `32` in the System group, so LogBull and Contact Submissions share sort `32`; System Activity is still adjacent to LogBull. |
| SystemActivity write actions | No create/edit/delete/bulk actions found in `app/Filament/Admin/Pages/SystemActivity.php` or `resources/views/filament/admin/pages/system-activity.blade.php`. Only filter/apply/clear actions are exposed. |

## Phase 2: Coverage Sweep

Concrete `Action`, `Service`, and `Job` files screened under `app/Core` and `app/Domains`, excluding interfaces/contracts: **221**.

Business-mutating or auth/security-sensitive classes reviewed in the table below: **168**.

Gaps found: **75**.

| Class | Classification | Evidence / notes |
| --- | --- | --- |
| `app/Core/Auth/Actions/AdminResetUserPasswordAction.php:21` | audit-covered | Writes `therapist.password_reset_by_admin` / `patient.password_reset_by_admin` at line 49. |
| `app/Core/Auth/Actions/ClearStaleDeviceFingerprintSessionsAction.php:21` | gap | Deletes stale sessions/device fingerprints; no audit write. |
| `app/Core/Auth/Actions/InitiatePasswordRecoveryAction.php:16` | audit-covered | Delegates to `PasswordRecoveryService`, which now writes initiated phone/email audit events. |
| `app/Core/Auth/Actions/NotifyAccountLockoutAction.php:12` | audit-covered | Dispatches job; job writes `user.account_lockout_notified`. |
| `app/Core/Auth/Actions/RevokeUserSessionsAction.php:20` | gap | Revokes sessions and optionally rotates remember token; no audit write in this action itself. Some callers audit the larger action. |
| `app/Core/Auth/Actions/SendLoginReadyMessageAction.php:22` | audit-covered | Writes `therapist.login_ready_message_sent` / `patient.login_ready_message_sent` at line 62. |
| `app/Core/Auth/Actions/VerifyPasswordResetOtpAction.php:20` | gap | Verifies OTP via service; successful verification/OTP consumption has no audit event. |
| `app/Core/Auth/Jobs/DispatchAccountLockoutNotificationJob.php:38` | audit-covered | Writes `user.account_lockout_notified` at line 79; failures are LogBull technical. |
| `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:42` | audit-covered | Writes failure audit at line 92 and new success audit `password_recovery.otp_sent` at line 113. |
| `app/Core/Auth/Services/CreateNewUser.php:22` | gap | Creates a user; no audit write found. |
| `app/Core/Auth/Services/DeviceDetectionService.php:87` | audit-covered | Writes `device.new_login` at line 149. |
| `app/Core/Auth/Services/LoginAttemptService.php:44` | audit-covered | Login failures/locks/blocks are covered through `RecordLoginAuditLogs` listener; service also emits technical LogBull error for permanent block. |
| `app/Core/Auth/Services/PasswordRecoveryService.php:56` | audit-covered | New initiated phone/email audits at lines 148 and 206; no-email audit at line 286. |
| `app/Core/Auth/Services/ResetUserPassword.php:27` | audit-covered | Writes `user.other_sessions_revoked_on_reset` and `user.password_reset_completed`. |
| `app/Core/Security/Actions/VerifyTurnstileTokenAction.php:27` | LogBull-correctly-scoped | Turnstile missing/failure telemetry only; no business record mutation. |
| `app/Core/Security/Jobs/LogCspViolationJob.php:35` | LogBull-correctly-scoped | CSP violation telemetry only. |
| `app/Domains/AdminAnalytics/Actions/ExportAdminAnalyticsAction.php:19` | audit-covered | Writes `admin.analytics_exported`. |
| `app/Domains/Appointments/Actions/CancelAppointmentAction.php:13` | gap | Mutates appointment status through service; no audit event for cancellation. |
| `app/Domains/Appointments/Actions/CompleteAppointmentAction.php:13` | gap | Mutates appointment status through service; no audit event for completion. |
| `app/Domains/Appointments/Actions/CreateAppointmentAction.php:19` | gap | Creates appointment through service; service only audits initial location type, not appointment creation. |
| `app/Domains/Appointments/Actions/DeleteAppointmentAction.php:20` | gap | Deletes appointment through service; no audit event. |
| `app/Domains/Appointments/Actions/MarkNoShowAction.php:13` | gap | Mutates appointment status through service; no audit event for no-show. |
| `app/Domains/Appointments/Actions/RecordAppointmentReminderFinalFailureAction.php:13` | audit-covered | Delegates to reminder service final-failure audit path. |
| `app/Domains/Appointments/Actions/RescheduleAppointmentAction.php:32` | gap | Mutates appointment schedule through service; only location-type changes are audited. |
| `app/Domains/Appointments/Actions/RescheduleToScheduledAction.php:13` | gap | Mutates appointment status through service; no audit event. |
| `app/Domains/Appointments/Actions/SendAppointmentReminderAction.php:13` | audit-covered | Delegates to reminder service `reminder.sent` / skip/failure audit paths. |
| `app/Domains/Appointments/Jobs/CloseAppointmentAtEndTimeJob.php` | gap | Auto-mutates appointment closure state; no audit event found. |
| `app/Domains/Appointments/Jobs/SendAppointmentReminderJob.php:92` | LogBull-correctly-scoped | Retry/failure telemetry; business reminder outcomes are audited by `AppointmentReminderService`. |
| `app/Domains/Appointments/Services/AppointmentReminderService.php:30` | audit-covered | Writes reminder skip/armed/sent/final-failure audit events. |
| `app/Domains/Appointments/Services/AppointmentService.php:38` | gap | Mutates appointment create/update/status/delete; only location type set/changed is audited at lines 78 and 138. |
| `app/Domains/Automation/Actions/SendPatientActivationMessageAction.php:14` | LogBull-correctly-scoped | Delegates delivery; business send outcome is audited by patient/therapist activation listeners/actions. |
| `app/Domains/Automation/Services/NotificationDispatcher.php:23` | LogBull-correctly-scoped with residual borderline | Delivery/no-phone telemetry only; prior recon explicitly left `notification.skipped_no_phone` as borderline. |
| `app/Domains/Backups/Actions/CreateScheduledDatabaseBackupAction.php:17` | audit-covered | Writes `system.backup_completed`. |
| `app/Domains/Backups/Actions/GenerateManualDatabaseBackupAction.php:19` | audit-covered | Writes `system.backup_manual_downloaded`. |
| `app/Domains/Backups/Services/DatabaseDumpService.php:19` | LogBull-correctly-scoped | Technical dump creation helper; audit occurs in callers. |
| `app/Domains/Contact/Actions/DeleteContactSubmissionAction.php:19` | gap | Deletes contact submission; no audit event found. |
| `app/Domains/Contact/Actions/ExportContactSubmissionsAction.php:18` | audit-covered | Writes `admin.contact_submissions_exported`. |
| `app/Domains/Contact/Actions/SubmitContactFormAction.php` | gap | Public contact submission create path; no audit event. |
| `app/Domains/Contact/Services/ContactSubmissionService.php:23` | LogBull-correctly-scoped | Creates public contact submission; mail delivery failure is technical LogBull. Contact submission itself is not an app business record in the requested taxonomy. |
| `app/Domains/Exercises/Actions/CreateExerciseAction.php:18` | audit-covered | Writes `exercise.created`. |
| `app/Domains/Exercises/Actions/DeleteExerciseAction.php:20` | audit-covered | Writes `exercise.deleted`. |
| `app/Domains/Exercises/Actions/DeleteExerciseDocumentFileAction.php:20` | audit-covered | Writes `exercise.document_deleted`. |
| `app/Domains/Exercises/Actions/UpdateExerciseAction.php:19` | audit-covered | Writes `exercise.updated`. |
| `app/Domains/Exercises/Actions/UploadExerciseDocumentAction.php:17` | audit-covered | Delegates to file action/document service; file action writes `exercise.document_uploaded`. |
| `app/Domains/Exercises/Actions/UploadExerciseDocumentFileAction.php:30` | audit-covered | Writes `exercise.document_uploaded`. |
| `app/Domains/Exercises/Actions/UploadExerciseImageFileAction.php:27` | audit-covered | Writes `exercise.image_uploaded`. |
| `app/Domains/Exercises/Services/ExerciseDocumentService.php:43` | audit-covered by caller | Low-level document create/delete service; audit is in file action/delete action. |
| `app/Domains/Exports/Actions/GenerateTherapistExportAction.php:42` | audit-covered | Writes `therapist.export_generated`; unreadable document warning is LogBull technical. |
| `app/Domains/Exports/Actions/GenerateTherapistExportDownloadUrlAction.php:16` | audit-covered | Writes `therapist.export_downloaded`. |
| `app/Domains/Exports/Actions/RequestTherapistExportAction.php:16` | audit-covered | Writes `therapist.export_requested`. |
| `app/Domains/Exports/Jobs/GenerateTherapistExportJob.php:59` | audit-covered | Writes `therapist.export_failed` on failure; helper logs are technical. |
| `app/Domains/Finance/Actions/CreateCustomCategoryAction.php` | gap | Mutates finance category; no audit event found. |
| `app/Domains/Finance/Actions/CreateTransactionAction.php` | gap | Creates finance transaction; no audit event found. |
| `app/Domains/Finance/Actions/DeleteCustomCategoryAction.php` | gap | Deletes finance category; no audit event found. |
| `app/Domains/Finance/Actions/DeleteTransactionAction.php` | gap | Deletes finance transaction; no audit event found. |
| `app/Domains/Finance/Actions/RecordSessionPaymentAction.php` | gap | Creates/records payment transaction; no audit event found in action. |
| `app/Domains/Finance/Actions/UpdateCustomCategoryAction.php` | gap | Updates finance category; no audit event found. |
| `app/Domains/Finance/Actions/UpdateTransactionAction.php` | gap | Updates finance transaction; no audit event found. |
| `app/Domains/Finance/Services/TransactionCategoryService.php` | gap | Finance category mutations; no audit event found. |
| `app/Domains/Finance/Services/TransactionService.php` | gap | Finance transaction mutations; no audit event found. |
| `app/Domains/Injuries/Actions/CloseCaseAction.php:15` | audit-covered | Writes `injury.closed`. |
| `app/Domains/Injuries/Actions/CreateCaseAction.php:16` | audit-covered | Writes `injury.opened`. |
| `app/Domains/Injuries/Actions/DeleteCaseAction.php:18` | gap | Deletes case; no audit event found. |
| `app/Domains/Injuries/Actions/DeleteInjuryDocumentAction.php` | gap | Deletes injury document; no audit event found. |
| `app/Domains/Injuries/Actions/SavePhysicalAssessmentAction.php` | gap | Mutates physical assessment; no audit event found. |
| `app/Domains/Injuries/Actions/UpdateCaseAction.php:17` | gap | Updates case fields; no audit event found. |
| `app/Domains/Injuries/Actions/UploadInjuryDocumentAction.php` | audit-covered | Delegates to file action; file action writes `injury.document_uploaded`. |
| `app/Domains/Injuries/Actions/UploadInjuryDocumentFileAction.php:33` | audit-covered | Writes `injury.document_uploaded`. |
| `app/Domains/Injuries/Services/InjuryDocumentService.php` | audit-covered by caller for upload / gap for delete | Upload path is audited by action; delete path has no audit event found. |
| `app/Domains/Injuries/Services/InjuryService.php` | mixed | Create/close covered by wrapper actions; update/delete/physical-assessment mutations have gaps. |
| `app/Domains/Notifications/Actions/BroadcastNotificationAction.php:24` | audit-covered | Writes `admin.broadcast_notification_sent`. |
| `app/Domains/Notifications/Jobs/BroadcastNotificationsJob.php:62` | LogBull-correctly-scoped | Per-recipient creation failure telemetry; broadcast intent is audited by action. |
| `app/Domains/Notifications/Services/NotificationService.php` | audit-covered by caller / technical | Notification creation service; business broadcasts/activation sends are audited by calling actions/listeners. |
| `app/Domains/PatientPortal/Actions/ActivateAccountAction.php:21` | gap | Activates account via service; no direct activation audit at action/service level found. First-login claim later has audit in `LoginResponse`. |
| `app/Domains/PatientPortal/Actions/NotifyPatientTherapistLinkedAction.php` | gap | Sends link notification; no audit event found. |
| `app/Domains/PatientPortal/Actions/QueuePatientCaseReportEmailAction.php:24` | audit-covered | Writes skipped/failed audit outcomes at line 129. |
| `app/Domains/PatientPortal/Actions/ResendDuePatientActivationLinksAction.php` | audit-covered by send action/listeners | Resend execution goes through activation send paths that audit portal activation sent/resent. |
| `app/Domains/PatientPortal/Actions/SendPatientActivationAction.php:25` | audit-covered | Writes `patient.portal_activation_resent`. |
| `app/Domains/PatientPortal/Actions/SendPatientCaseReportEmailAction.php:21` | audit-covered | Writes `patient.case_report_emailed` / `patient.case_report_email_skipped`. |
| `app/Domains/PatientPortal/Jobs/AutoDeclineStalePendingReportsAccessJob.php:22` | audit-covered | Writes `AuditLog::create(...)` for auto-decline. |
| `app/Domains/PatientPortal/Jobs/ResendDuePatientActivationLinksJob.php` | audit-covered by action | Delegates to resend action. |
| `app/Domains/PatientPortal/Jobs/SendPatientCaseReportEmailJob.php:42` | audit-covered | Retry log is technical; final failure writes audit at line 78. |
| `app/Domains/PatientPortal/Services/AccountActivationService.php:197` | gap | Consumes activation token and sets password; no direct audit event found. |
| `app/Domains/PatientPortal/Services/PatientPortalService.php:36` | audit-covered | Writes reports access approved/declined/resent. |
| `app/Domains/PatientPortal/Services/PatientReportViewService.php:22` | audit-covered | Writes case/session report viewed. |
| `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php:46` | audit-covered | Writes patient created, auto-approved, admin-password, guardian-linked events. |
| `app/Domains/Patients/Actions/DeletePatientDocumentAction.php:20` | gap | Deletes patient document; no audit event found. |
| `app/Domains/Patients/Actions/MedicalHistory/CreateMedicalHistoryAction.php` | gap | Creates medical history; no audit event found. |
| `app/Domains/Patients/Actions/MedicalHistory/DeleteMedicalHistoryAction.php` | gap | Deletes medical history; no audit event found. |
| `app/Domains/Patients/Actions/MedicalHistory/UpdateMedicalHistoryAction.php` | gap | Updates medical history; no audit event found. |
| `app/Domains/Patients/Actions/Medication/CreateMedicationAction.php` | gap | Creates medication history; no audit event found. |
| `app/Domains/Patients/Actions/Medication/DeleteMedicationAction.php` | gap | Deletes medication history; no audit event found. |
| `app/Domains/Patients/Actions/Medication/UpdateMedicationAction.php` | gap | Updates medication history; no audit event found. |
| `app/Domains/Patients/Actions/Patient/CleanupOrphanedPatientUserAction.php:24` | audit-covered | Writes `patient.user_orphan_cleanup`. |
| `app/Domains/Patients/Actions/Patient/CreatePatientAction.php` | audit-covered by service | Delegates to `PatientService`, which writes `patient.created` / reports access events. |
| `app/Domains/Patients/Actions/Patient/UnlinkPatientFromTherapistAction.php:29` | audit-covered | Writes `patient.unlinked`. |
| `app/Domains/Patients/Actions/Patient/UpdatePatientDocumentAction.php` | gap | Updates patient document metadata; no audit event found. |
| `app/Domains/Patients/Actions/Patient/UpdatePatientProfileDetailsAction.php` | gap | Updates patient profile details; no audit event found. |
| `app/Domains/Patients/Actions/Rehabilitation/CreateRehabilitationAction.php` | gap | Creates rehab history; no audit event found. |
| `app/Domains/Patients/Actions/Rehabilitation/DeleteRehabilitationAction.php` | gap | Deletes rehab history; no audit event found. |
| `app/Domains/Patients/Actions/Rehabilitation/UpdateRehabilitationAction.php` | gap | Updates rehab history; no audit event found. |
| `app/Domains/Patients/Actions/RemoveGuardianRelationshipAction.php:17` | audit-covered | Writes `patient.guardian_relationship_removed`. |
| `app/Domains/Patients/Actions/SurgicalHistory/CreateSurgicalHistoryAction.php` | gap | Creates surgical history; no audit event found. |
| `app/Domains/Patients/Actions/SurgicalHistory/DeleteSurgicalHistoryAction.php` | gap | Deletes surgical history; no audit event found. |
| `app/Domains/Patients/Actions/SurgicalHistory/UpdateSurgicalHistoryAction.php` | gap | Updates surgical history; no audit event found. |
| `app/Domains/Patients/Actions/TransferGuardianPortalAccessAction.php:28` | audit-covered | Writes `patient.guardian_portal_access_transferred`. |
| `app/Domains/Patients/Actions/UpdateSharedPatientIdentityAction.php` | audit-covered | Delegates to identity service, which writes `patient.identity_field_updated`. |
| `app/Domains/Patients/Actions/UploadPatientDocumentAction.php` | audit-covered | Delegates to file action; file action writes `patient.document_uploaded`. |
| `app/Domains/Patients/Actions/UploadPatientDocumentFileAction.php:30` | audit-covered | Writes `patient.document_uploaded`. |
| `app/Domains/Patients/Services/AdminPatientService.php:135` | audit-covered | Writes `patient.identity_updated`. |
| `app/Domains/Patients/Services/MedicalHistoryService.php` | gap | Medical history create/update/delete service; no audit event found. |
| `app/Domains/Patients/Services/MedicationService.php` | gap | Medication create/update/delete service; no audit event found. |
| `app/Domains/Patients/Services/MonthlyNeglectedCasesReportService.php:36` | audit-covered | Writes `patient.monthly_neglected_cases_report_sent`; failures are technical. |
| `app/Domains/Patients/Services/PatientDocumentService.php` | gap | Document delete service; no audit event found for delete. |
| `app/Domains/Patients/Services/PatientIdentityService.php:44` | audit-covered | Writes per-field identity audit. |
| `app/Domains/Patients/Services/PatientService.php:48` | mixed | Create/deactivate/reactivate/guardian-link covered; profile details/profile attribute updates have no audit event found. |
| `app/Domains/Patients/Services/RehabilitationService.php` | gap | Rehab create/update/delete service; no audit event found. |
| `app/Domains/Patients/Services/SurgicalHistoryService.php` | gap | Surgical history create/update/delete service; no audit event found. |
| `app/Domains/Sessions/Actions/AddExerciseToSessionAction.php` | gap | Mutates session exercises; no audit event found. |
| `app/Domains/Sessions/Actions/CreateSessionAction.php` | gap | Creates workout/session record; no audit event found. |
| `app/Domains/Sessions/Actions/DeleteSessionAction.php` | gap | Deletes session; no audit event found. |
| `app/Domains/Sessions/Actions/RemoveExerciseFromSessionAction.php` | gap | Removes session exercise; no audit event found. |
| `app/Domains/Sessions/Actions/UpdateExerciseInSessionAction.php` | gap | Updates session exercise; no audit event found. |
| `app/Domains/Sessions/Actions/UpdateSessionAction.php` | gap | Updates session; no audit event found. |
| `app/Domains/Sessions/Services/SessionExerciseService.php` | gap | Session exercise mutations; no audit event found. |
| `app/Domains/Sessions/Services/SessionService.php` | gap | Session create/update/delete; no audit event found. |
| `app/Domains/Settings/Actions/UpdateGeneralSettingsAction.php` | audit-covered | Delegates to `AdminSettingService`, which writes `settings.updated`. |
| `app/Domains/Settings/Actions/UpdateNotificationSettingsAction.php` | audit-covered | Delegates to `AdminSettingService`, which writes `settings.updated`. |
| `app/Domains/Settings/Services/AdminSettingService.php:19` | audit-covered | Writes `settings.updated`. |
| `app/Domains/Storage/Services/R2ObjectCleanupService.php:38` | audit-covered | Writes `storage.r2_delete_failed`; audit-write failure is technical LogBull. |
| `app/Domains/Storage/Services/StorageService.php:69` | audit-covered | Writes `therapist.storage_quota_changed`; threshold warning is technical. |
| `app/Domains/Subscriptions/Actions/AssignManualDaysToTherapistAction.php` | audit-covered | Delegates to assignment service; writes manual-days audit. |
| `app/Domains/Subscriptions/Actions/AssignPlanSubscriptionToTherapistAction.php` | audit-covered | Delegates to assignment service; writes assignment audit. |
| `app/Domains/Subscriptions/Actions/CancelTherapistSubscriptionAction.php` | audit-covered | Delegates to cancellation service; writes cancellation audit. |
| `app/Domains/Subscriptions/Actions/CreateDiscountSubscriptionPlanAction.php` | gap | Mutates discount plan; no audit event found. |
| `app/Domains/Subscriptions/Actions/CreateSubscriptionPlanAction.php` | audit-covered | Plan listeners write subscription-plan audit events. |
| `app/Domains/Subscriptions/Actions/DeleteSubscriptionPlanAction.php` | audit-covered | Plan listeners write subscription-plan audit events. |
| `app/Domains/Subscriptions/Actions/GrantReferralGiftToTherapistAction.php` | gap | Mutates subscription/add validity state; no audit event found. |
| `app/Domains/Subscriptions/Actions/SubscribeTherapistToPlanAction.php` | audit-covered | Delegates to self-subscription service; writes demo subscription audit. |
| `app/Domains/Subscriptions/Actions/UpdateDiscountSubscriptionPlanStatusAction.php` | gap | Mutates discount status; no audit event found. |
| `app/Domains/Subscriptions/Actions/UpdateSubscriptionPlanAction.php` | audit-covered | Plan listeners write subscription-plan audit events. |
| `app/Domains/Subscriptions/Addons/Actions/CancelTherapistAddonAction.php` | gap | Mutates therapist addon; no audit event found. |
| `app/Domains/Subscriptions/Addons/Actions/MarkAddonPaymentPaidAction.php` | gap | Mutates addon payment; no audit event found. |
| `app/Domains/Subscriptions/Addons/Actions/PurchaseTherapistAddonAction.php` | gap | Creates therapist addon/payment; no audit event found. |
| `app/Domains/Subscriptions/Addons/Actions/UpdateAddonCatalogAction.php` | gap | Mutates addon catalog; no audit event found. |
| `app/Domains/Subscriptions/Jobs/SendSubscriptionExpiryWhatsAppJob.php` | audit-covered | Writes sent audit; failures are technical LogBull. |
| `app/Domains/Subscriptions/Services/TherapistSelfSubscriptionService.php` | audit-covered | Writes `therapist.subscription_subscribed_demo`. |
| `app/Domains/Subscriptions/Services/TherapistSubscriptionAssignmentService.php` | audit-covered | Writes subscription assigned/manual-days audit events. |
| `app/Domains/Subscriptions/Services/TherapistSubscriptionCancellationService.php` | audit-covered | Writes `therapist.subscription_cancelled`. |
| `app/Domains/Templates/Actions/CreateAdminTemplateAction.php` | gap | Creates admin template; no audit event found. |
| `app/Domains/Templates/Actions/CreateCustomTemplateAction.php` | gap | Creates custom template; no audit event found. |
| `app/Domains/Templates/Actions/CreateFormEntryAction.php` | gap | Creates form entry/answers; no audit event found. |
| `app/Domains/Templates/Actions/DeleteCustomTemplateAction.php` | gap | Deletes custom template; no audit event found. |
| `app/Domains/Templates/Actions/UpdateAdminTemplateAction.php` | gap | Updates admin template; no audit event found. |
| `app/Domains/Templates/Services/FormEntryService.php` | gap | Creates form entries/answers; no audit event found. |
| `app/Domains/Templates/Services/TemplateService.php` | gap | Template create/update/delete operations; no audit event found. |
| `app/Domains/Therapists/Actions/AddQuotaLimitAction.php` | audit-covered | Delegates to quota limit service; writes quota audit. |
| `app/Domains/Therapists/Actions/CreateTherapistAction.php` | audit-covered | Delegates to service; writes therapist creation audits. |
| `app/Domains/Therapists/Actions/DeleteTherapistAction.php` | audit-covered | Delegates to service; writes `therapist.deleted`. |
| `app/Domains/Therapists/Actions/ResendTherapistActivationAction.php` | audit-covered | Writes therapist activation sent/resent. |
| `app/Domains/Therapists/Actions/ToggleTherapistStatusAction.php` | audit-covered | Delegates to service; writes suspended/reactivated. |
| `app/Domains/Therapists/Actions/UpdateTherapistAction.php` | audit-covered | Delegates to service; writes plan/status/profile-related events where supported. |
| `app/Domains/Therapists/Devices/Actions/RevokeDeviceSessionAction.php` | audit-covered | Writes `device.session_revoked`. |
| `app/Domains/Therapists/Services/PatientLimitNotificationService.php` | LogBull-correctly-scoped | Notification creation failure telemetry. |
| `app/Domains/Therapists/Services/TherapistQuotaLimitService.php` | audit-covered | Writes quota limit audit. |
| `app/Domains/Therapists/Services/TherapistService.php` | audit-covered | Writes therapist create/password/post-commit/status/delete/plan-change audits. |
| `app/Domains/Users/Actions/UpdateAuthenticatedUserPasswordAction.php` | gap | Mutates current user's password; no audit event found. |
| `app/Domains/Users/Actions/UpdateAuthenticatedUserProfileAction.php` | gap | Mutates current user's profile; no audit event found. |

## Remaining Misclassified LogBull Call Sites

Remaining LogBull-reaching call sites found by full `app/` grep: **70**.

Semantic classification:

- **Hard blocker:** all remaining LogBull call sites are currently not protected by the intended `TapLogBullChannel` runtime redaction because the tap is not invoked successfully.
- **Residual borderline business-event items:** `app/Domains/Automation/Services/NotificationDispatcher.php:29` (`notification.skipped_no_phone`) and `app/Domains/Storage/Support/UploadGuard.php:98` (`Storage: quota exceeded, upload blocked`) still have business-event character. These were explicitly left undecided in the prior task, so they remain known residual items rather than new regressions.
- **No newly misclassified LogBull business mutation found among the Phase 2-added paths:** the password-recovery and subscription-expiry paths now have paired audit writes, although the LogBull tap blocker still affects their technical logs.

## Redaction Runtime Verification

Result: **failed / not confirmed**.

Command used:

```bash
docker exec myproject-app-1 php artisan tinker --execute='$logger = Log::channel("logbull")->getLogger(); dump(array_map(fn ($p) => is_object($p) ? $p::class : get_debug_type($p), $logger->getProcessors())); dump(array_map(fn ($h) => $h::class, $logger->getHandlers()));'
```

Observed:

- Processors: `[]`
- Handlers: `["Monolog\\Handler\\StreamHandler"]`

Expected:

- Processors should include `App\Core\Logging\LogBullRedactionProcessor`
- Handlers should include a `Monolog\Handler\FilterHandler` wrapping the LogBull handler

## Phase 3: Scoped Test Coverage Confirmation

Scoped Phase 2 test run contained **34** tests. The table maps each test to whether it actually asserts one of the three requested areas.

| Test | Redaction asserted | Audit writes asserted | SystemActivity asserted |
| --- | --- | --- | --- |
| `Tests\Unit\Core\Logging\LogBullRedactionProcessorTest::it redacts LogBull record messages, nested context, and exception objects` | yes | no | no |
| `Tests\Feature\Console\CheckSubscriptionExpiryCommandTest::it marks the latest plan subscription expired when the profile end date has passed` | no | yes | no |
| `Tests\Feature\Console\CheckSubscriptionExpiryCommandTest::it does not mark active subscriptions that are still within the profile end date` | no | no | no |
| `Tests\Feature\Console\CheckSubscriptionExpiryCommandTest::it notifies admin to renew plan when subscription expires in 7 days` | no | no | no |
| `Tests\Feature\Console\CheckSubscriptionExpiryCommandTest::it sends separate admin renewal reminders for each expiring therapist` | no | no | no |
| `Tests\Feature\Auth\PasswordResetTest::reset password link screen can be rendered` | no | no | no |
| `Tests\Feature\Auth\PasswordResetTest::reset password link can be requested` | no | yes | no |
| `Tests\Feature\Auth\PasswordResetTest::reset password screen can be rendered` | no | no | no |
| `Tests\Feature\Auth\PasswordResetTest::password can be reset with valid token` | no | no | no |
| `Tests\Feature\Auth\PasswordResetTest::phone recovery redirects to otp when WhatsApp delivery fails asynchronously` | no | yes | no |
| `Tests\Feature\Auth\PasswordResetTest::whatsapp delivery failure response matches unknown phone response shape` | no | no | no |
| `Tests\Feature\Auth\PasswordResetTest::unknown phone returns generic otp redirect without otp session` | no | no | no |
| `Tests\Feature\Auth\PasswordResetTest::unknown email returns generic otp redirect without otp session` | no | no | no |
| `Tests\Feature\Auth\PasswordResetTest::valid and invalid forgot-password contacts return identical redirect and message` | no | no | no |
| `Tests\Feature\Auth\PasswordResetTest::email recovery with no deliverable email on file matches unknown email response` | no | no | no |
| `Tests\Feature\Auth\PasswordResetTest::forgot password never surfaces account-existence-revealing no email linked message` | no | no | no |
| `Tests\Feature\Auth\PasswordResetTest::email recovery with no deliverable email on file does not send whatsapp fallback` | no | no | no |
| `Tests\Feature\Auth\PasswordResetTest::verify otp without session shows generic invalid code on otp screen` | no | no | no |
| `Tests\Feature\Auth\PasswordResetTest::verify otp page is reachable without reset session` | no | no | no |
| `Tests\Feature\Auth\PasswordResetTest::unactivated therapist receives generic response without revealing activation status` | no | no | no |
| `Tests\Feature\Auth\PasswordResetTest::activated therapist can request password recovery by phone` | no | yes | no |
| `Tests\Feature\Auth\PasswordResetTest::unactivated patient receives generic response without revealing activation status` | no | no | no |
| `Tests\Feature\Auth\PasswordResetTest::password reset revokes other active sessions for the user` | no | yes | no |
| `Tests\Feature\Auth\PasswordResetTest::password reset completes without mid-flow logout for the guest reset session` | no | no | no |
| `Tests\Feature\Auth\PasswordResetTest::submit password reset is throttled after five attempts within fifteen minutes` | no | no | no |
| `Tests\Feature\Auth\PasswordResetTest::legitimate user can recover from password confirmation typos within submit rate limit` | no | no | no |
| `Tests\Feature\Auth\PasswordResetTest::submit rate limit response is identical for valid and invalid token states` | no | no | no |
| `Tests\Feature\Auth\PasswordResetTest::successful password reset clears submit rate limit for a future reset` | no | no | no |
| `Tests\Feature\Filament\Admin\SystemActivityPageTest::it renders system activity and filters by panel category, action, actor, and entity type` | no | no | yes |
| `Tests\Feature\Filament\Admin\LogsAccessTest::it registers the Logs sidebar link directly to LogBull in a new tab` | no | no | no |
| `Tests\Feature\Filament\Admin\LogsAccessTest::it does not register the old internal logs launcher route` | no | no | no |
| `Tests\Feature\Filament\Admin\LogsAccessTest::it renders the admin sidebar Logs link directly to LogBull with target blank` | no | no | no |
| `Tests\Feature\Filament\Admin\LogsAccessTest::it renders the dashboard quick link directly to LogBull with target blank` | no | no | no |
| `Tests\Feature\Filament\Admin\LogsAccessTest::it uses the fallback LogBull ui url when LOGBULL_UI_URL is unset` | no | no | no |

Coverage verdict:

- Redaction processor PHI scrubbing: covered by 1 test.
- New audit writes with action strings/fields: covered by 4 relevant tests, plus existing reset/session tests.
- SystemActivity render/filter/no-write surface: covered by 1 test.
- Missing test gap: no test currently verifies the configured `logbull` channel runtime processor stack. This gap would have caught the tap signature blocker.

## Final Verdict

**No, this flow is not closed.**

Specific blockers:

1. `TapLogBullChannel` is configured but not applied at runtime because its `__invoke()` signature expects `Monolog\Logger` while Laravel passes `Illuminate\Log\Logger`.
2. Runtime LogBull inspection resolves to Laravel's emergency `StreamHandler` with no processors, so channel-boundary redaction and exact-level filtering are not active.
3. The full business-event sweep found **75** additional audit coverage gaps, mostly in older appointment, session, finance, template, clinical-history, patient-profile, addon, and document-delete mutation paths.
4. Two previously acknowledged borderline LogBull-only items remain: `NotificationDispatcher.php:29` and `UploadGuard.php:98`.

Positive confirmations:

1. The removed case-report skip `Log::info(...)` is gone from app/test code.
2. The four Phase 2 audit additions are reachable and covered by scoped tests.
3. The System Activity page is registered, reachable, read-only, and sorted beside LogBull as intended.
