<?php

declare(strict_types=1);

namespace App\Core\Audit\Enums;

use Illuminate\Support\Str;

/**
 * Every action an audit_logs row can carry: the one list that writers, the System Activity filters and
 * its sentences (ActivityPresenterRegistry) share. The value is what is stored, so never rename one.
 * A case marked "Not written by current code" is kept so older rows still read well.
 *
 * Adding an action: add a case here, a label in label() when the headline of the value reads badly, and
 * a sentence in ActivityPresenterRegistry. tests/Unit/Core/Audit/ActivityPresenterRegistryTest.php fails
 * while the sentence is the generic fallback.
 */
enum AuditAction: string
{
    /** Not written by current code; kept for older rows. */
    case AccountLockoutNotificationFailed = 'account.lockout_notification_failed';

    case AdminAnalyticsExported = 'admin.analytics_exported';
    case AdminBroadcastNotificationSent = 'admin.broadcast_notification_sent';
    case AdminContactSubmissionsExported = 'admin.contact_submissions_exported';
    case AdminExportDownloaded = 'admin.export_downloaded';
    case AdminExportExpireFailed = 'admin.export_expire_failed';
    case AdminExportExpired = 'admin.export_expired';
    case AdminExportFailed = 'admin.export_failed';
    case AdminExportRequested = 'admin.export_requested';
    case AdminProfileUpdated = 'admin.profile_updated';
    case AdminUserCreated = 'admin.user_created';
    case AdminUserUpdated = 'admin.user_updated';

    case AppointmentCancelledByPatient = 'appointment.cancelled_by_patient';
    case AppointmentChangedByPatient = 'appointment.changed_by_patient';
    case AppointmentDatetimeChanged = 'appointment.datetime.changed';
    case AppointmentLocationTypeChanged = 'appointment.location_type.changed';
    case AppointmentLocationTypeSet = 'appointment.location_type.set';
    case AppointmentPatientChanged = 'appointment.patient.changed';

    case AuthLoginBlocked = 'auth.login.blocked';
    case AuthLoginFailed = 'auth.login.failed';
    case AuthLoginLocked = 'auth.login.locked';

    case BookingBlockCreated = 'booking_block.created';
    case BookingBlockDeleted = 'booking_block.deleted';

    case BookingBlocklistAdded = 'booking_blocklist.added';
    case BookingBlocklistRemoved = 'booking_blocklist.removed';

    /** Not written by current code; kept for older rows. */
    case BookingLinkReset = 'booking_link.reset';
    case BookingLinkSlugChanged = 'booking_link.slug_changed';

    case BookingRequestAccepted = 'booking_request.accepted';
    case BookingRequestCancelledByPatient = 'booking_request.cancelled_by_patient';
    case BookingRequestConfirmationWhatsappFailed = 'booking_request.confirmation_whatsapp_failed';
    case BookingRequestConfirmationWhatsappSent = 'booking_request.confirmation_whatsapp_sent';
    case BookingRequestConfirmedDirect = 'booking_request.confirmed_direct';
    case BookingRequestCreated = 'booking_request.created';
    case BookingRequestDetailsEdited = 'booking_request.details_edited';
    case BookingRequestExpired = 'booking_request.expired';
    case BookingRequestHolderChanged = 'booking_request.holder_changed';
    case BookingRequestProposalConfirmed = 'booking_request.proposal_confirmed';
    case BookingRequestProposalDeclined = 'booking_request.proposal_declined';
    case BookingRequestProposalExpired = 'booking_request.proposal_expired';
    case BookingRequestProposalSent = 'booking_request.proposal_sent';
    case BookingRequestProposalWithdrawn = 'booking_request.proposal_withdrawn';
    case BookingRequestPurged = 'booking_request.purged';
    case BookingRequestRejected = 'booking_request.rejected';
    case BookingRequestTimeProposed = 'booking_request.time_proposed';
    case BookingRequestVoided = 'booking_request.voided';

    case BookingSettingsUpdated = 'booking_settings.updated';

    case BookingStrikeAdded = 'booking_strike.added';
    case BookingStrikeRemoved = 'booking_strike.removed';
    case BookingStrikeReset = 'booking_strike.reset';

    case DeviceNewLogin = 'device.new_login';
    case DeviceSessionRevoked = 'device.session_revoked';

    case ExerciseCreated = 'exercise.created';
    case ExerciseDeleted = 'exercise.deleted';
    case ExerciseDocumentDeleted = 'exercise.document_deleted';
    case ExerciseDocumentUploaded = 'exercise.document_uploaded';
    /** Not written by current code; kept for older rows. */
    case ExerciseImageUploaded = 'exercise.image_uploaded';
    case ExerciseUpdated = 'exercise.updated';

    case InjuryClosed = 'injury.closed';
    case InjuryDocumentUploaded = 'injury.document_uploaded';
    case InjuryOpened = 'injury.opened';
    case InjuryPainMapSaved = 'injury.pain_map_saved';
    case InjuryReferralBackgroundUpdated = 'injury.referral_background_updated';

    case PasswordRecoveryInitiatedEmail = 'password_recovery.initiated_email';
    case PasswordRecoveryInitiatedPhone = 'password_recovery.initiated_phone';
    case PasswordRecoveryNoEmailOnFile = 'password_recovery.no_email_on_file';
    case PasswordRecoveryOtpSent = 'password_recovery.otp_sent';
    case PasswordRecoveryWhatsappDeliveryFailed = 'password_recovery.whatsapp_delivery_failed';

    case PatientAccountClaimed = 'patient.account_claimed';
    case PatientAppointmentRemindersUpdated = 'patient.appointment_reminders_updated';
    case PatientBookingCodeRegenerated = 'patient.booking_code_regenerated';
    /** Not written by current code; kept for older rows. */
    case PatientCaseReportDownloaded = 'patient.case_report_downloaded';
    case PatientCaseReportEmailFailed = 'patient.case_report_email_failed';
    /** Not written by current code; kept for older rows. */
    case PatientCaseReportEmailRetry = 'patient.case_report_email_retry';
    case PatientCaseReportEmailSkipped = 'patient.case_report_email_skipped';
    case PatientCaseReportEmailed = 'patient.case_report_emailed';
    case PatientCaseReportViewed = 'patient.case_report_viewed';
    case PatientCreated = 'patient.created';
    case PatientCreatedWithAdminPassword = 'patient.created_with_admin_password';
    case PatientDeactivated = 'patient.deactivated';
    case PatientDocumentUploaded = 'patient.document_uploaded';
    case PatientExportDownloaded = 'patient.export_downloaded';
    case PatientExportFailed = 'patient.export_failed';
    case PatientExportRequested = 'patient.export_requested';
    /** Not written by current code; kept for older rows. */
    case PatientFirstLoginSideEffectsFailed = 'patient.first_login_side_effects_failed';
    case PatientGuardianAccessEndedOnClaim = 'patient.guardian_access_ended_on_claim';
    /** Not written by current code; kept for older rows. */
    case PatientGuardianAccessRevocationFailed = 'patient.guardian_access_revocation_failed';
    case PatientGuardianLinked = 'patient.guardian_linked';
    case PatientGuardianPhoneUpdated = 'patient.guardian_phone_updated';
    case PatientGuardianPortalAccessTransferred = 'patient.guardian_portal_access_transferred';
    case PatientGuardianRelationshipRemoved = 'patient.guardian_relationship_removed';
    case PatientHardDeleted = 'patient.hard_deleted';
    case PatientIdentityFieldUpdated = 'patient.identity_field_updated';
    /** Not written by current code; kept for older rows. */
    case PatientIdentityUpdated = 'patient.identity_updated';
    /** Not written by current code; kept for older rows. */
    case PatientLoginReadyMessageFailed = 'patient.login_ready_message_failed';
    case PatientLoginReadyMessageQueued = 'patient.login_ready_message_queued';
    case PatientLoginReadyMessageSent = 'patient.login_ready_message_sent';
    case PatientLoginReadyMessageSkippedWhatsappDisabled = 'patient.login_ready_message_skipped_whatsapp_disabled';
    case PatientMonthlyNeglectedCasesReportSent = 'patient.monthly_neglected_cases_report_sent';
    case PatientPasswordResetByAdmin = 'patient.password_reset_by_admin';
    case PatientPortalActivated = 'patient.portal_activated';
    case PatientPortalActivationQueued = 'patient.portal_activation_queued';
    case PatientPortalActivationResent = 'patient.portal_activation_resent';
    case PatientPortalActivationSent = 'patient.portal_activation_sent';
    case PatientPracticeSettingChanged = 'patient.practice_setting.changed';
    case PatientReactivated = 'patient.reactivated';
    case PatientReportsAccessApproved = 'patient.reports_access_approved';
    case PatientReportsAccessAutoApproved = 'patient.reports_access_auto_approved';
    case PatientReportsAccessAutoDeclined = 'patient.reports_access_auto_declined';
    case PatientReportsAccessDeclined = 'patient.reports_access_declined';
    case PatientReportsAccessResent = 'patient.reports_access_resent';
    case PatientRestored = 'patient.restored';
    /** Not written by current code; kept for older rows. */
    case PatientSessionReportDownloaded = 'patient.session_report_downloaded';
    case PatientSessionReportViewed = 'patient.session_report_viewed';
    case PatientSleepPatternUpdated = 'patient.sleep_pattern.updated';
    case PatientUnlinked = 'patient.unlinked';
    case PatientUserOrphanCleanup = 'patient.user_orphan_cleanup';

    case PaymentAmountUpdated = 'payment.amount_updated';

    case PhysioExerciseProgramDownloaded = 'physio.exercise_program_downloaded';
    case PhysioExportDownloaded = 'physio.export_downloaded';
    case PhysioExportExpireFailed = 'physio.export_expire_failed';
    case PhysioExportExpired = 'physio.export_expired';
    case PhysioExportFailed = 'physio.export_failed';
    case PhysioExportRequested = 'physio.export_requested';

    case ReminderArmed = 'reminder.armed';
    case ReminderArmedImmediateFixedTimeFallback = 'reminder.armed_immediate_fixed_time_fallback';
    case ReminderDeliveryFailed = 'reminder.delivery_failed';
    case ReminderFailedFinal = 'reminder.failed_final';
    case ReminderMarkFailedAfterDelivery = 'reminder.mark_failed_after_delivery';
    case ReminderPlanChangeCancelled = 'reminder.plan_change_cancelled';
    case ReminderPlanChangeRearmed = 'reminder.plan_change_rearmed';
    case ReminderResendSuppressedSameWindow = 'reminder.resend_suppressed_same_window';
    case ReminderResendSuppressedTimezoneChange = 'reminder.resend_suppressed_timezone_change';
    case ReminderSent = 'reminder.sent';
    case ReminderSkippedDeferredPastStart = 'reminder.skipped_deferred_past_start';
    case ReminderSkippedFeatureGate = 'reminder.skipped_feature_gate';
    case ReminderSkippedFixedTimeMissing = 'reminder.skipped_fixed_time_missing';
    case ReminderSkippedFixedTimePassed = 'reminder.skipped_fixed_time_passed';
    case ReminderSkippedNoContact = 'reminder.skipped_no_contact';
    case ReminderSkippedPatientOptedOut = 'reminder.skipped_patient_opted_out';
    case ReminderSkippedSubscriptionLockout = 'reminder.skipped_subscription_lockout';
    case ReminderSkippedWhatsappRemindersDisabled = 'reminder.skipped_whatsapp_reminders_disabled';
    case ReminderStuckClaimForceClearedBySweep = 'reminder.stuck_claim_force_cleared_by_sweep';
    case ReminderStuckClaimResolvedBySweep = 'reminder.stuck_claim_resolved_by_sweep';
    case ReminderTimezoneChangeRearmed = 'reminder.timezone_change_rearmed';

    case SettingsUpdated = 'settings.updated';

    case StorageR2DeleteFailed = 'storage.r2_delete_failed';
    case StorageUploadBlockedQuota = 'storage.upload_blocked_quota';

    case SubscriptionExpiredByScheduler = 'subscription.expired_by_scheduler';
    /** Not written by current code; kept for older rows. */
    case SubscriptionFulfilled = 'subscription.fulfilled';

    case SubscriptionPlanCreated = 'subscription_plan.created';
    case SubscriptionPlanDeleted = 'subscription_plan.deleted';
    case SubscriptionPlanUpdated = 'subscription_plan.updated';

    case SystemBackupCompleted = 'system.backup_completed';
    case SystemBackupFailed = 'system.backup_failed';
    case SystemBackupManualDownloaded = 'system.backup_manual_downloaded';
    case SystemCatalogSeederRun = 'system.catalog_seeder_run';

    case TemplateActivated = 'template.activated';
    case TemplateAnswerDeleted = 'template.answer.deleted';
    case TemplateAssignmentReactivated = 'template.assignment.reactivated';
    case TemplateAssignmentUnassigned = 'template.assignment.unassigned';
    case TemplateDeactivated = 'template.deactivated';
    case TemplateDeleted = 'template.deleted';
    case TemplateHiddenForTherapist = 'template.hidden_for_therapist';
    case TemplateResponseDeleted = 'template.response.deleted';
    case TemplateSplit = 'template.split';
    case TemplateSplitRolledBack = 'template.split_rolled_back';
    case TemplateUnhiddenForTherapist = 'template.unhidden_for_therapist';
    case TemplateUpdated = 'template.updated';

    /** Not written by current code; kept for older rows. */
    case TherapistActivationMessageFailed = 'therapist.activation_message_failed';
    case TherapistActivationMessageQueued = 'therapist.activation_message_queued';
    case TherapistActivationMessageResent = 'therapist.activation_message_resent';
    case TherapistActivationMessageSent = 'therapist.activation_message_sent';
    case TherapistActivationMessageSkippedWhatsappDisabled = 'therapist.activation_message_skipped_whatsapp_disabled';
    case TherapistCreated = 'therapist.created';
    case TherapistCreatedWithAdminPassword = 'therapist.created_with_admin_password';
    case TherapistCreationPostCommitFailed = 'therapist.creation_post_commit_failed';
    case TherapistDeleted = 'therapist.deleted';
    case TherapistExportDownloaded = 'therapist.export_downloaded';
    case TherapistExportExpireFailed = 'therapist.export_expire_failed';
    case TherapistExportExpired = 'therapist.export_expired';
    case TherapistExportFailed = 'therapist.export_failed';
    case TherapistExportGenerated = 'therapist.export_generated';
    case TherapistExportRequested = 'therapist.export_requested';
    case TherapistLoginReadyMessageQueued = 'therapist.login_ready_message_queued';
    case TherapistLoginReadyMessageSent = 'therapist.login_ready_message_sent';
    case TherapistLoginReadyMessageSkippedWhatsappDisabled = 'therapist.login_ready_message_skipped_whatsapp_disabled';
    case TherapistPanelThemeUpdated = 'therapist.panel_theme_updated';
    case TherapistPasswordResetByAdmin = 'therapist.password_reset_by_admin';
    case TherapistPatientIdentityPermissionUpdated = 'therapist.patient_identity_permission_updated';
    case TherapistPhotoRemoved = 'therapist.photo_removed';
    case TherapistPhotoUpdated = 'therapist.photo_updated';
    case TherapistPlanChanged = 'therapist.plan_changed';
    /** Not written by current code; kept for older rows. */
    case TherapistProfileUpdated = 'therapist.profile_updated';
    case TherapistQuotaLimitAdded = 'therapist.quota_limit_added';
    case TherapistQuotaLimitRemoved = 'therapist.quota_limit_removed';
    case TherapistReactivated = 'therapist.reactivated';
    case TherapistReminderDisplayNameUpdated = 'therapist.reminder_display_name_updated';
    case TherapistReminderTimingUpdated = 'therapist.reminder_timing_updated';
    case TherapistStorageQuotaChanged = 'therapist.storage_quota_changed';
    case TherapistSubscriptionAssigned = 'therapist.subscription_assigned';
    case TherapistSubscriptionCancelled = 'therapist.subscription_cancelled';
    case TherapistSubscriptionExpiredNotified = 'therapist.subscription_expired_notified';
    case TherapistSubscriptionExpiringNotified = 'therapist.subscription_expiring_notified';
    case TherapistSubscriptionExpiryWhatsappSent = 'therapist.subscription_expiry_whatsapp_sent';
    case TherapistSubscriptionExpiryWhatsappSkippedRemindersDisabled = 'therapist.subscription_expiry_whatsapp_skipped_reminders_disabled';
    case TherapistSubscriptionManualDays = 'therapist.subscription_manual_days';
    case TherapistSubscriptionSubscribedDemo = 'therapist.subscription_subscribed_demo';
    case TherapistSubscriptionSubscribedWhish = 'therapist.subscription_subscribed_whish';
    case TherapistSuspended = 'therapist.suspended';
    case TherapistTimezoneUpdated = 'therapist.timezone_updated';
    /** Not written by current code; kept for older rows. */
    case TherapistTitleUpdated = 'therapist.title_updated';

    case TherapistLeadsBulkDeleted = 'therapist_leads.bulk_deleted';
    case TherapistLeadsBulkUpdated = 'therapist_leads.bulk_updated';
    case TherapistLeadsDeleted = 'therapist_leads.deleted';
    case TherapistLeadsExported = 'therapist_leads.exported';
    case TherapistLeadsImported = 'therapist_leads.imported';

    case UserAccountLockoutNotified = 'user.account_lockout_notified';
    case UserOtherSessionsRevokedOnReset = 'user.other_sessions_revoked_on_reset';
    case UserPasswordResetCompleted = 'user.password_reset_completed';
    /** Not written by current code; kept for older rows. */
    case UserPhoneLeadingZeroBackfilled = 'user.phone_leading_zero_backfilled';

    case WhatsappInboundAutoreplied = 'whatsapp.inbound_autoreplied';

    /** The short label of the System Activity badge and action filter. */
    public function label(): string
    {
        return match ($this) {
            self::AdminAnalyticsExported => 'Analytics Exported',
            self::AdminBroadcastNotificationSent => 'Broadcast Notification Sent',
            self::AdminContactSubmissionsExported => 'Contact Submissions Exported',
            self::AdminExportDownloaded => 'Admin Export Downloaded',
            self::AdminExportExpireFailed => 'Admin Export Expire Failed',
            self::AdminExportExpired => 'Admin Export Expired',
            self::AdminExportFailed => 'Admin Export Failed',
            self::AdminExportRequested => 'Admin Export Requested',
            self::AdminUserCreated => 'Admin User Created',
            self::AdminUserUpdated => 'Admin User Updated',
            self::AppointmentCancelledByPatient => 'Appointment Cancelled By Patient',
            self::AppointmentDatetimeChanged => 'Appointment Date/Time Changed',
            self::AppointmentLocationTypeChanged => 'Appointment Location Changed',
            self::AppointmentLocationTypeSet => 'Appointment Location Set',
            self::AuthLoginBlocked => 'Login Blocked',
            self::AuthLoginFailed => 'Login Failed',
            self::AuthLoginLocked => 'Login Locked',
            self::BookingBlockCreated => 'Booking Block Created',
            self::BookingBlockDeleted => 'Booking Block Deleted',
            self::BookingBlocklistAdded => 'Number Blocked From Online Booking',
            self::BookingBlocklistRemoved => 'Number Unblocked For Online Booking',
            self::BookingLinkReset => 'Booking Link Reset',
            self::BookingLinkSlugChanged => 'Booking Link Changed',
            self::BookingRequestAccepted => 'Online Booking Accepted',
            self::BookingRequestCancelledByPatient => 'Online Booking Cancelled By Patient',
            self::BookingRequestConfirmationWhatsappFailed => 'Booking Confirmation Not Delivered',
            self::BookingRequestConfirmationWhatsappSent => 'Booking Confirmation Sent',
            self::BookingRequestConfirmedDirect => 'Online Booking Confirmed',
            self::BookingRequestCreated => 'Online Booking Requested',
            self::BookingRequestDetailsEdited => 'Online Booking Details Edited',
            self::BookingRequestExpired => 'Online Booking Request Expired',
            self::BookingRequestHolderChanged => 'Online Booking Patient Changed',
            self::BookingRequestProposalConfirmed => 'Online Booking Proposal Confirmed',
            self::BookingRequestProposalDeclined => 'Online Booking Proposal Declined',
            self::BookingRequestProposalExpired => 'Online Booking Proposal Expired',
            self::BookingRequestProposalWithdrawn => 'Online Booking Proposal Withdrawn',
            self::BookingRequestPurged => 'Online Booking Data Purged',
            self::BookingRequestRejected => 'Online Booking Rejected',
            self::BookingRequestTimeProposed => 'Online Booking Time Proposed',
            self::BookingRequestVoided => 'Online Booking Request Closed',
            self::BookingSettingsUpdated => 'Booking Settings Updated',
            self::BookingStrikeAdded => 'No-show Recorded',
            self::BookingStrikeRemoved => 'No-show Removed',
            self::BookingStrikeReset => 'No-shows Reset',
            self::DeviceNewLogin => 'New Device Login',
            self::DeviceSessionRevoked => 'Device Session Revoked',
            self::ExerciseCreated => 'Exercise Created',
            self::ExerciseDeleted => 'Exercise Deleted',
            self::ExerciseDocumentDeleted => 'Exercise Document Deleted',
            self::ExerciseDocumentUploaded => 'Exercise Document Uploaded',
            self::ExerciseImageUploaded => 'Exercise Image Uploaded',
            self::ExerciseUpdated => 'Exercise Updated',
            self::InjuryClosed => 'Case Closed',
            self::InjuryDocumentUploaded => 'Case Document Uploaded',
            self::InjuryOpened => 'Case Opened',
            self::InjuryReferralBackgroundUpdated => 'Case Referral Background Updated',
            self::PasswordRecoveryInitiatedEmail => 'Password Recovery Email Started',
            self::PasswordRecoveryInitiatedPhone => 'Password Recovery Phone Started',
            self::PasswordRecoveryNoEmailOnFile => 'No Recovery Email On File',
            self::PasswordRecoveryOtpSent => 'Password Recovery Code Sent',
            self::PatientAppointmentRemindersUpdated => 'Appointment Reminders Updated',
            self::PatientBookingCodeRegenerated => 'Booking Code Regenerated',
            self::PatientCaseReportEmailFailed => 'Case Report Email Failed',
            self::PatientCaseReportEmailSkipped => 'Case Report Email Skipped',
            self::PatientCaseReportEmailed => 'Case Report Emailed',
            self::PatientCaseReportViewed => 'Case Report Viewed',
            self::PatientCreated => 'Patient Created',
            self::PatientDocumentUploaded => 'Patient Document Uploaded',
            self::PatientExportDownloaded => 'Patient Export Downloaded',
            self::PatientExportFailed => 'Patient Export Failed',
            self::PatientExportRequested => 'Patient Export Requested',
            self::PatientGuardianPhoneUpdated => 'Guardian Phone Updated',
            self::PatientGuardianPortalAccessTransferred => 'Guardian Portal Access Transferred',
            self::PatientGuardianRelationshipRemoved => 'Guardian Relationship Removed',
            self::PatientIdentityFieldUpdated => 'Patient Identity Updated',
            self::PatientIdentityUpdated => 'Patient Profile Updated',
            self::PatientMonthlyNeglectedCasesReportSent => 'Monthly Neglected Cases Report Sent',
            self::PatientPortalActivationQueued => 'Portal Activation Queued',
            self::PatientPortalActivationResent => 'Portal Activation Resent',
            self::PatientPortalActivationSent => 'Portal Activation Sent',
            self::PatientPracticeSettingChanged => 'Patient Practice Setting Changed',
            self::PatientReportsAccessApproved => 'Reports Access Approved',
            self::PatientReportsAccessAutoApproved => 'Reports Access Auto-approved',
            self::PatientReportsAccessAutoDeclined => 'Reports Access Auto-declined',
            self::PatientReportsAccessDeclined => 'Reports Access Declined',
            self::PatientReportsAccessResent => 'Reports Access Request Resent',
            self::PatientRestored => 'Patient File Restored',
            self::PatientSessionReportViewed => 'Session Report Viewed',
            self::PatientUnlinked => 'Patient Unlinked',
            self::PatientUserOrphanCleanup => 'Patient User Cleanup',
            self::PhysioExerciseProgramDownloaded => 'Exercise Program Downloaded',
            self::PhysioExportDownloaded => 'Physio Export Downloaded',
            self::PhysioExportExpireFailed => 'Physio Export Expire Failed',
            self::PhysioExportExpired => 'Physio Export Expired',
            self::PhysioExportFailed => 'Physio Export Failed',
            self::PhysioExportRequested => 'Physio Export Requested',
            self::ReminderDeliveryFailed => 'Reminder Not Delivered',
            self::ReminderSkippedDeferredPastStart => 'Reminder Skipped, Session Started',
            self::ReminderSkippedPatientOptedOut => 'Reminder Skipped, Patient Opted Out',
            self::SettingsUpdated => 'Settings Updated',
            self::StorageR2DeleteFailed => 'Storage Delete Failed',
            self::StorageUploadBlockedQuota => 'Upload Blocked By Quota',
            self::SystemBackupCompleted => 'Backup Completed',
            self::SystemBackupManualDownloaded => 'Manual Backup Downloaded',
            self::SystemCatalogSeederRun => 'Catalog Seeder Run',
            self::TherapistActivationMessageFailed => 'Therapist Activation Message Failed',
            self::TherapistActivationMessageQueued => 'Therapist Activation Queued',
            self::TherapistActivationMessageResent => 'Therapist Activation Resent',
            self::TherapistActivationMessageSent => 'Therapist Activation Sent',
            self::TherapistActivationMessageSkippedWhatsappDisabled => 'Therapist Activation Skipped',
            self::TherapistCreated => 'Therapist Created',
            self::TherapistDeleted => 'Therapist Deleted',
            self::TherapistExportDownloaded => 'Therapist Export Downloaded',
            self::TherapistExportFailed => 'Therapist Export Failed',
            self::TherapistExportGenerated => 'Therapist Export Generated',
            self::TherapistExportRequested => 'Therapist Export Requested',
            self::TherapistLoginReadyMessageQueued => 'Login-ready Message Queued',
            self::TherapistLoginReadyMessageSent => 'Login-ready Message Sent',
            self::TherapistPanelThemeUpdated => 'Panel Theme Updated',
            self::TherapistPasswordResetByAdmin => 'Password Reset By Admin',
            self::TherapistPatientIdentityPermissionUpdated => 'Patient Identity Permission Updated',
            self::TherapistPhotoRemoved => 'Photo Removed',
            self::TherapistPhotoUpdated => 'Photo Updated',
            self::TherapistProfileUpdated => 'Therapist Profile Updated',
            self::TherapistQuotaLimitAdded => 'Therapist Quota Added',
            self::TherapistReminderDisplayNameUpdated => 'Reminder Display Name Updated',
            self::TherapistReminderTimingUpdated => 'Reminder Timing Updated',
            self::TherapistStorageQuotaChanged => 'Storage Quota Changed',
            self::TherapistSubscriptionAssigned => 'Subscription Assigned',
            self::TherapistSubscriptionCancelled => 'Subscription Cancelled',
            self::TherapistSubscriptionManualDays => 'Manual Validity Days Added',
            self::TherapistSubscriptionSubscribedDemo => 'Demo Subscription Started',
            self::TherapistTitleUpdated => 'Title Updated',
            self::TherapistLeadsBulkDeleted => 'Leads Deleted In Bulk',
            self::TherapistLeadsBulkUpdated => 'Leads Updated In Bulk',
            self::TherapistLeadsDeleted => 'Lead Deleted',
            self::TherapistLeadsExported => 'Leads Exported',
            self::TherapistLeadsImported => 'Leads Imported',
            self::UserAccountLockoutNotified => 'Account Lockout Notified',
            self::UserOtherSessionsRevokedOnReset => 'Other Sessions Revoked',
            self::UserPasswordResetCompleted => 'Password Reset Completed',
            self::WhatsappInboundAutoreplied => 'WhatsApp Auto Reply Sent',
            default => Str::headline(str_replace('.', ' ', $this->value)),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
