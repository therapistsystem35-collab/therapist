<?php

declare(strict_types=1);

namespace App\Core\Audit\Support;

use Illuminate\Support\Str;

final class ActivityLabels
{
    /** @var array<string, string> */
    private const ACTION_LABELS = [
        'admin.analytics_exported' => 'Analytics Exported',
        'admin.broadcast_notification_sent' => 'Broadcast Notification Sent',
        'admin.contact_submissions_exported' => 'Contact Submissions Exported',
        'admin.export_downloaded' => 'Admin Export Downloaded',
        'admin.export_expired' => 'Admin Export Expired',
        'admin.export_expire_failed' => 'Admin Export Expire Failed',
        'admin.export_failed' => 'Admin Export Failed',
        'admin.export_requested' => 'Admin Export Requested',
        'admin.user_created' => 'Admin User Created',
        'admin.user_updated' => 'Admin User Updated',
        'appointment.cancelled_by_patient' => 'Appointment Cancelled By Patient',
        'appointment.datetime.changed' => 'Appointment Date/Time Changed',
        'appointment.location_type.changed' => 'Appointment Location Changed',
        'appointment.location_type.set' => 'Appointment Location Set',
        'auth.login.blocked' => 'Login Blocked',
        'auth.login.failed' => 'Login Failed',
        'auth.login.locked' => 'Login Locked',
        'booking_block.created' => 'Booking Block Created',
        'booking_block.deleted' => 'Booking Block Deleted',
        'booking_link.reset' => 'Booking Link Reset',
        'booking_link.slug_changed' => 'Booking Link Changed',
        'booking_request.accepted' => 'Online Booking Accepted',
        'booking_request.confirmation_whatsapp_failed' => 'Booking Confirmation Not Delivered',
        'booking_request.confirmation_whatsapp_sent' => 'Booking Confirmation Sent',
        'booking_request.confirmed_direct' => 'Online Booking Confirmed',
        'booking_request.cancelled_by_patient' => 'Online Booking Cancelled By Patient',
        'booking_request.created' => 'Online Booking Requested',
        'booking_request.expired' => 'Online Booking Request Expired',
        'booking_request.holder_changed' => 'Online Booking Patient Changed',
        'booking_request.purged' => 'Online Booking Data Purged',
        'booking_request.voided' => 'Online Booking Request Closed',
        'booking_request.rejected' => 'Online Booking Rejected',
        'booking_request.details_edited' => 'Online Booking Details Edited',
        'booking_request.time_proposed' => 'Online Booking Time Proposed',
        'booking_request.proposal_withdrawn' => 'Online Booking Proposal Withdrawn',
        'booking_request.proposal_confirmed' => 'Online Booking Proposal Confirmed',
        'booking_request.proposal_declined' => 'Online Booking Proposal Declined',
        'booking_request.proposal_expired' => 'Online Booking Proposal Expired',
        'booking_strike.added' => 'No-show Recorded',
        'booking_strike.removed' => 'No-show Removed',
        'booking_strike.reset' => 'No-shows Reset',
        'booking_blocklist.added' => 'Number Blocked From Online Booking',
        'booking_blocklist.removed' => 'Number Unblocked For Online Booking',
        'booking_settings.updated' => 'Booking Settings Updated',
        'device.new_login' => 'New Device Login',
        'device.session_revoked' => 'Device Session Revoked',
        'exercise.created' => 'Exercise Created',
        'exercise.deleted' => 'Exercise Deleted',
        'exercise.document_deleted' => 'Exercise Document Deleted',
        'exercise.document_uploaded' => 'Exercise Document Uploaded',
        'exercise.image_uploaded' => 'Exercise Image Uploaded',
        'exercise.updated' => 'Exercise Updated',
        'injury.closed' => 'Case Closed',
        'injury.document_uploaded' => 'Case Document Uploaded',
        'injury.opened' => 'Case Opened',
        'injury.referral_background_updated' => 'Case Referral Background Updated',
        'password_recovery.initiated_email' => 'Password Recovery Email Started',
        'password_recovery.no_email_on_file' => 'No Recovery Email On File',
        'password_recovery.otp_sent' => 'Password Recovery Code Sent',
        'password_recovery.initiated_phone' => 'Password Recovery Phone Started',
        'patient.appointment_reminders_updated' => 'Appointment Reminders Updated',
        'patient.case_report_email_failed' => 'Case Report Email Failed',
        'patient.case_report_email_skipped' => 'Case Report Email Skipped',
        'patient.case_report_emailed' => 'Case Report Emailed',
        'patient.case_report_viewed' => 'Case Report Viewed',
        'patient.created' => 'Patient Created',
        'patient.document_uploaded' => 'Patient Document Uploaded',
        'patient.export_downloaded' => 'Patient Export Downloaded',
        'patient.export_failed' => 'Patient Export Failed',
        'patient.export_requested' => 'Patient Export Requested',
        'patient.guardian_portal_access_transferred' => 'Guardian Portal Access Transferred',
        'patient.guardian_phone_updated' => 'Guardian Phone Updated',
        'patient.guardian_relationship_removed' => 'Guardian Relationship Removed',
        'patient.booking_code_regenerated' => 'Booking Code Regenerated',
        'patient.identity_field_updated' => 'Patient Identity Updated',
        'patient.identity_updated' => 'Patient Profile Updated',
        'patient.monthly_neglected_cases_report_sent' => 'Monthly Neglected Cases Report Sent',
        'patient.portal_activation_resent' => 'Portal Activation Resent',
        'patient.portal_activation_queued' => 'Portal Activation Queued',
        'patient.portal_activation_sent' => 'Portal Activation Sent',
        'patient.practice_setting.changed' => 'Patient Practice Setting Changed',
        'patient.reports_access_approved' => 'Reports Access Approved',
        'patient.reports_access_auto_approved' => 'Reports Access Auto-approved',
        'patient.reports_access_auto_declined' => 'Reports Access Auto-declined',
        'patient.reports_access_declined' => 'Reports Access Declined',
        'patient.reports_access_resent' => 'Reports Access Request Resent',
        'patient.restored' => 'Patient File Restored',
        'patient.session_report_viewed' => 'Session Report Viewed',
        'patient.unlinked' => 'Patient Unlinked',
        'patient.user_orphan_cleanup' => 'Patient User Cleanup',
        'physio.exercise_program_downloaded' => 'Exercise Program Downloaded',
        'physio.export_downloaded' => 'Physio Export Downloaded',
        'physio.export_expired' => 'Physio Export Expired',
        'physio.export_expire_failed' => 'Physio Export Expire Failed',
        'physio.export_failed' => 'Physio Export Failed',
        'physio.export_requested' => 'Physio Export Requested',
        'reminder.skipped_deferred_past_start' => 'Reminder Skipped, Session Started',
        'reminder.skipped_patient_opted_out' => 'Reminder Skipped, Patient Opted Out',
        'settings.updated' => 'Settings Updated',
        'storage.r2_delete_failed' => 'Storage Delete Failed',
        'storage.upload_blocked_quota' => 'Upload Blocked By Quota',
        'system.backup_completed' => 'Backup Completed',
        'system.backup_manual_downloaded' => 'Manual Backup Downloaded',
        'system.catalog_seeder_run' => 'Catalog Seeder Run',
        'therapist_leads.bulk_deleted' => 'Leads Deleted In Bulk',
        'therapist_leads.bulk_updated' => 'Leads Updated In Bulk',
        'therapist_leads.deleted' => 'Lead Deleted',
        'therapist_leads.exported' => 'Leads Exported',
        'therapist_leads.imported' => 'Leads Imported',
        'therapist.activation_message_failed' => 'Therapist Activation Message Failed',
        'therapist.activation_message_resent' => 'Therapist Activation Resent',
        'therapist.activation_message_queued' => 'Therapist Activation Queued',
        'therapist.activation_message_sent' => 'Therapist Activation Sent',
        'therapist.activation_message_skipped_whatsapp_disabled' => 'Therapist Activation Skipped',
        'therapist.created' => 'Therapist Created',
        'therapist.deleted' => 'Therapist Deleted',
        'therapist.export_downloaded' => 'Therapist Export Downloaded',
        'therapist.export_failed' => 'Therapist Export Failed',
        'therapist.export_generated' => 'Therapist Export Generated',
        'therapist.export_requested' => 'Therapist Export Requested',
        'therapist.login_ready_message_queued' => 'Login-ready Message Queued',
        'therapist.login_ready_message_sent' => 'Login-ready Message Sent',
        'therapist.panel_theme_updated' => 'Panel Theme Updated',
        'therapist.patient_identity_permission_updated' => 'Patient Identity Permission Updated',
        'therapist.reminder_display_name_updated' => 'Reminder Display Name Updated',
        'therapist.reminder_timing_updated' => 'Reminder Timing Updated',
        'therapist.title_updated' => 'Title Updated',
        'therapist.photo_updated' => 'Photo Updated',
        'therapist.photo_removed' => 'Photo Removed',
        'therapist.password_reset_by_admin' => 'Password Reset By Admin',
        'therapist.profile_updated' => 'Therapist Profile Updated',
        'therapist.quota_limit_added' => 'Therapist Quota Added',
        'therapist.storage_quota_changed' => 'Storage Quota Changed',
        'therapist.subscription_assigned' => 'Subscription Assigned',
        'therapist.subscription_cancelled' => 'Subscription Cancelled',
        'therapist.subscription_manual_days' => 'Manual Validity Days Added',
        'therapist.subscription_subscribed_demo' => 'Demo Subscription Started',
        'user.account_lockout_notified' => 'Account Lockout Notified',
        'reminder.delivery_failed' => 'Reminder Not Delivered',
        'whatsapp.inbound_autoreplied' => 'WhatsApp Auto Reply Sent',
        'user.other_sessions_revoked_on_reset' => 'Other Sessions Revoked',
        'user.password_reset_completed' => 'Password Reset Completed',
    ];

    /** @var array<string, string> */
    private const ENTITY_LABELS = [
        'admin_analytics' => 'Admin Analytics',
        'admin_broadcast' => 'Admin Broadcast',
        'database_backup' => 'Database Backup',
        'injury' => 'Case',
        'patient' => 'Patient',
        'therapist_profile' => 'Therapist Profile',
        'therapist_leads' => 'Lead',
        'users' => 'User',
    ];

    public function actionLabel(string $action): string
    {
        return self::ACTION_LABELS[$action] ?? Str::headline(str_replace('.', ' ', $action));
    }

    public function entityLabel(?string $entityType): string
    {
        if ($entityType === null || $entityType === '') {
            return 'Record';
        }

        if (isset(self::ENTITY_LABELS[$entityType])) {
            return self::ENTITY_LABELS[$entityType];
        }

        $base = class_basename($entityType);

        return Str::headline(Str::snake($base));
    }

    /**
     * @return array<string, string>
     */
    public function labelActionOptions(array $actions): array
    {
        return collect($actions)
            ->mapWithKeys(fn (string $action): array => [$action => $this->actionLabel($action)])
            ->sort()
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public function labelEntityOptions(array $entityTypes): array
    {
        return collect($entityTypes)
            ->mapWithKeys(fn (string $entityType): array => [$entityType => $this->entityLabel($entityType)])
            ->sort()
            ->all();
    }
}
