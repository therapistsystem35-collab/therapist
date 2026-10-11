<?php

declare(strict_types=1);

namespace App\Core\Audit\Services;

use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Support\ActivityLabels;
use Illuminate\Support\Str;

final class ActivityDescriptionResolver
{
    public function __construct(
        private readonly ActivityLabels $labels,
    ) {}

    public function describe(AuditLog $log, string $actor): string
    {
        $action = (string) $log->action;
        $target = $this->target($log);
        $new = is_array($log->new_values) ? $log->new_values : [];
        $old = is_array($log->old_values) ? $log->old_values : [];

        return match ($action) {
            'admin.analytics_exported' => "{$actor} exported admin analytics".($this->value($new, 'format') !== null ? ' as '.$this->value($new, 'format') : '').'.',
            'admin.broadcast_notification_sent' => $this->broadcastDescription($actor, $new),
            'admin.contact_submissions_exported' => "{$actor} exported contact submissions.",
            'admin.export_downloaded' => "{$actor} downloaded an admin export.",
            'admin.export_expired' => 'An admin export expired.',
            'admin.export_expire_failed' => 'Failed to delete R2 object while expiring an admin export.',
            'admin.export_failed' => 'An admin export failed.',
            'admin.export_requested' => "{$actor} requested an admin export.",
            'admin.user_created' => "{$actor} created admin {$target}.",
            'admin.user_updated' => "{$actor} updated admin {$target}".$this->changedFieldsSuffix($old, $new).'.',
            'appointment.datetime.changed' => $this->appointmentDatetimeDescription($actor, $target, $old, $new),
            'appointment.location_type.changed', 'appointment.location_type.set' => $this->locationDescription($actor, $target, $old, $new),
            'auth.login.blocked' => 'A login attempt was blocked for '.$this->loginTarget($new, $target).'.',
            'auth.login.failed' => 'A login attempt failed for '.$this->loginTarget($new, $target).'.',
            'auth.login.locked' => 'Login access was temporarily locked for '.$this->loginTarget($new, $target).'.',
            'device.new_login' => "{$actor} signed in from a new device.",
            'device.session_revoked' => "{$actor} revoked a device session for {$target}.",
            'exercise.created' => "{$actor} created {$target}.",
            'exercise.deleted' => "{$actor} deleted {$target}.",
            'exercise.document_deleted' => "{$actor} deleted a document from {$target}.",
            'exercise.document_uploaded' => "{$actor} uploaded a document to {$target}.",
            'exercise.image_uploaded' => "{$actor} uploaded an image for {$target}.",
            'exercise.updated' => "{$actor} updated {$target}".$this->changedFieldsSuffix($old, $new).'.',
            'injury.closed' => "{$actor} closed {$target}.",
            'injury.document_uploaded' => "{$actor} uploaded a case document to {$target}.",
            'injury.opened' => "{$actor} opened {$target}.",
            'injury.referral_background_updated' => "{$actor} updated referral/background details for {$target}.",
            'password_recovery.email_initiated' => 'Password recovery was started by email for '.$this->loginTarget($new, $target).'.',
            'password_recovery.no_email_on_file' => 'Password recovery could not send email because no deliverable email was on file for '.$this->loginTarget($new, $target).'.',
            'password_recovery.otp_sent' => 'A password recovery code was sent'.($this->value($new, 'channel') !== null ? ' by '.$this->value($new, 'channel') : '').' for '.$target.'.',
            'password_recovery.phone_initiated' => 'Password recovery was started by phone for '.$this->loginTarget($new, $target).'.',
            'patient.appointment_reminders_updated' => $this->appointmentRemindersDescription($actor, $target, $new),
            'patient.case_report_email_failed' => "Sending the case report email failed for {$target}.",
            'patient.case_report_email_skipped' => "The case report email was skipped for {$target}.",
            'patient.case_report_emailed' => "A case report was emailed for {$target}.",
            'patient.case_report_viewed' => "{$actor} viewed a case report for {$target}.",
            'patient.created' => "{$actor} created {$target}.",
            'patient.document_uploaded' => "{$actor} uploaded a patient document to {$target}.",
            'patient.guardian_portal_access_transferred' => "{$actor} transferred guardian portal access for {$target}.",
            'patient.guardian_phone_updated' => "{$actor} changed guardian phone for {$target}.",
            'patient.guardian_relationship_removed' => "{$actor} removed a guardian relationship for {$target}.",
            'patient.identity_field_updated' => "{$actor} updated {$target}".($this->value($new, 'field') !== null ? "'s ".$this->readableField((string) $this->value($new, 'field')) : '').'.',
            'patient.identity_updated' => "{$actor} updated {$target}'s profile".$this->changedFieldsSuffix($old, $new).'.',
            'patient.monthly_neglected_cases_report_sent' => "A monthly neglected-cases report was sent for {$target}.",
            'patient.portal_activation_resent' => "{$actor} resent the portal activation link to {$target}.",
            'patient.portal_activation_sent' => "{$actor} sent the portal activation link to {$target}.",
            'patient.practice_setting.changed' => $this->practiceSettingDescription($actor, $target, $old, $new),
            'patient.reports_access_approved' => "{$actor} approved reports access for {$target}.",
            'patient.reports_access_auto_approved' => "Reports access was automatically approved for {$target}.",
            'patient.reports_access_auto_declined' => "Reports access was automatically declined for {$target}.",
            'patient.reports_access_declined' => "{$actor} declined reports access for {$target}.",
            'patient.reports_access_resent' => "{$actor} resent a reports access request for {$target}.",
            'patient.session_report_viewed' => "{$actor} viewed a session report for {$target}.",
            'patient.unlinked' => "{$actor} unlinked {$target}.",
            'patient.user_orphan_cleanup' => "{$actor} cleaned up an orphaned user account for {$target}.",
            'physio.exercise_program_downloaded' => "{$actor} downloaded the exercise program for {$target}.",
            'physio.export_downloaded' => "{$actor} downloaded a physio export.",
            'physio.export_expired' => "A physio export expired for {$target}.",
            'physio.export_expire_failed' => "Failed to delete R2 object while expiring a physio export for {$target}.",
            'physio.export_failed' => "A physio export failed for {$target}.",
            'physio.export_requested' => "{$actor} requested a physio export.",
            'settings.updated' => "{$actor} updated system settings".$this->changedFieldsSuffix($old, $new).'.',
            'reminder.skipped_patient_opted_out' => 'A reminder was not sent because the patient has appointment reminders turned off.',
            'storage.r2_delete_failed' => "A storage object deletion failed for {$target}.",
            'storage.upload_blocked_quota' => $this->quotaBlockedDescription($actor, $target, $new),
            'system.backup_completed' => 'A scheduled database backup completed'.($this->value($new, 'filename') !== null ? ': '.$this->value($new, 'filename') : '').'.',
            'system.backup_manual_downloaded' => "{$actor} downloaded a manual database backup".($this->value($new, 'filename') !== null ? ': '.$this->value($new, 'filename') : '').'.',
            'system.catalog_seeder_run' => "{$actor} ran catalog seeder".($this->value($new, 'label') !== null ? ': '.$this->value($new, 'label') : '').'.',
            'therapist.activation_message_failed' => "Sending a therapist activation message failed for {$target}.",
            'therapist.activation_resent' => "{$actor} resent the therapist activation link to {$target}.",
            'therapist.created' => "{$actor} created {$target}.",
            'therapist.deleted' => "{$actor} deleted {$target}.",
            'therapist.export_downloaded' => "{$actor} downloaded a therapist export for {$target}.",
            'therapist.export_failed' => "A therapist export failed for {$target}.",
            'therapist.export_generated' => "A therapist export was generated for {$target}".$this->patientCountSuffix($new).'.',
            'therapist.export_requested' => "{$actor} requested a therapist export for {$target}.",
            'therapist.login_ready_message_sent' => "{$actor} sent a login-ready message to {$target}.",
            'therapist.panel_theme_updated' => $this->panelThemeDescription($actor, $target, $old, $new),
            'therapist.reminder_display_name_updated' => $this->reminderDisplayNameDescription($actor, $target, $old, $new),
            'therapist.reminder_timing_updated' => $this->reminderTimingDescription($actor, $target, $old, $new),
            'therapist.password_reset_by_admin' => "{$actor} reset the password for {$target}.",
            'therapist.profile_updated' => "{$actor} updated {$target}'s profile".$this->changedFieldsSuffix($old, $new).'.',
            'therapist.quota_limit_added' => "{$actor} added quota for {$target}.",
            'therapist.storage_quota_changed' => $this->quotaChangedDescription($actor, $target, $old, $new),
            'therapist.subscription_assigned' => "{$actor} assigned a subscription to {$target}".$this->planSuffix($new).'.',
            'therapist.subscription_cancelled' => "{$actor} cancelled the subscription for {$target}.",
            'therapist.subscription_manual_days' => "{$actor} added manual validity days to {$target}".$this->daysSuffix($new).'.',
            'therapist.subscription_subscribed_demo' => "{$actor} started a demo subscription for {$target}".$this->planSuffix($new).'.',
            'user.account_lockout_notified' => "{$actor} notified {$target} about an account lockout.",
            'user.other_sessions_revoked_on_reset' => "Other sessions were revoked after a password reset for {$target}.",
            'user.password_reset_completed' => "Password reset was completed for {$target}.",
            default => $this->fallback($actor, $log),
        };
    }

    /**
     * @param  array<string, mixed>  $new
     */
    private function appointmentRemindersDescription(string $actor, string $target, array $new): string
    {
        $state = ($new['appointment_reminders_enabled'] ?? null) === true ? 'on' : 'off';

        if (($new['source'] ?? null) === 'patient') {
            return "{$target} turned {$state} their own appointment reminders.";
        }

        return "{$actor} turned {$state} appointment reminders for {$target}.";
    }

    private function fallback(string $actor, AuditLog $log): string
    {
        return sprintf(
            '%s performed %s on %s.',
            $actor,
            Str::lower($this->labels->actionLabel((string) $log->action)),
            $this->target($log),
        );
    }

    private function target(AuditLog $log): string
    {
        $entity = $this->labels->entityLabel($log->entity_type);

        return $log->entity_id !== null ? "{$entity} #{$log->entity_id}" : $entity;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function value(array $values, string $key): ?string
    {
        if (! array_key_exists($key, $values) || $values[$key] === null || $values[$key] === '') {
            return null;
        }

        if (is_bool($values[$key])) {
            return $values[$key] ? 'yes' : 'no';
        }

        if (is_scalar($values[$key])) {
            return (string) $values[$key];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function loginTarget(array $values, string $fallback): string
    {
        return $this->value($values, 'email')
            ?? $this->value($values, 'phone')
            ?? $this->value($values, 'identifier')
            ?? $this->value($values, 'login')
            ?? $fallback;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function broadcastDescription(string $actor, array $values): string
    {
        $audience = $this->value($values, 'audience');
        $count = $this->value($values, 'recipient_count');
        $title = $this->value($values, 'title');
        $planName = $this->value($values, 'plan_name');

        $sentence = "{$actor} sent a broadcast notification";

        if ($audience === 'therapists_by_plan' && $planName !== null) {
            $sentence .= " to therapists on the {$planName} plan";
        } elseif ($audience !== null) {
            $sentence .= ' to '.Str::lower(Str::headline($audience));
        }

        $sentence .= $count !== null ? " for {$count} recipients" : '';
        $sentence .= $title !== null ? " titled \"{$title}\"" : '';

        return $sentence.'.';
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function appointmentDatetimeDescription(string $actor, string $target, array $old, array $new): string
    {
        $fromDate = $this->value($old, 'date');
        $fromTime = $this->value($old, 'time');
        $toDate = $this->value($new, 'date');
        $toTime = $this->value($new, 'time');

        if ($fromDate !== null && $fromTime !== null && $toDate !== null && $toTime !== null) {
            return "{$actor} rescheduled {$target} from {$fromDate} {$fromTime} to {$toDate} {$toTime}.";
        }

        return "{$actor} rescheduled {$target}.";
    }

    private function locationDescription(string $actor, string $target, array $old, array $new): string
    {
        $from = $this->value($old, 'location_type');
        $to = $this->value($new, 'location_type');

        if ($from !== null && $to !== null) {
            return "{$actor} changed {$target}'s location from {$from} to {$to}.";
        }

        return "{$actor} set {$target}'s location".($to !== null ? " to {$to}" : '').'.';
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function practiceSettingDescription(string $actor, string $target, array $old, array $new): string
    {
        $from = $this->practiceSettingLabel($old);
        $to = $this->practiceSettingLabel($new);

        if ($from !== null && $to !== null) {
            return "{$actor} changed {$target}'s practice setting from {$from} to {$to}.";
        }

        return "{$actor} updated {$target}'s practice setting".($to !== null ? " to {$to}" : '').'.';
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function practiceSettingLabel(array $values): ?string
    {
        $clinic = array_key_exists('is_clinic_patient', $values)
            ? (bool) $values['is_clinic_patient']
            : null;
        $private = array_key_exists('is_private_patient', $values)
            ? (bool) $values['is_private_patient']
            : null;

        if ($clinic === null && $private === null) {
            return null;
        }

        $clinic = (bool) $clinic;
        $private = (bool) $private;

        if ($clinic && $private) {
            return 'clinic and private';
        }

        if ($clinic) {
            return 'clinic';
        }

        if ($private) {
            return 'private';
        }

        return 'none';
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function panelThemeDescription(string $actor, string $target, array $old, array $new): string
    {
        $from = $this->value($old, 'panel_theme');
        $to = $this->value($new, 'panel_theme');

        if ($from !== null && $to !== null) {
            return "{$actor} changed {$target}'s panel theme from {$from} to {$to}.";
        }

        return "{$actor} updated {$target}'s panel theme".($to !== null ? " to {$to}" : '').'.';
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function reminderDisplayNameDescription(string $actor, string $target, array $old, array $new): string
    {
        $from = $this->value($old, 'reminder_display_name');
        $to = $this->value($new, 'reminder_display_name');

        if ($from !== null && $to !== null) {
            return "{$actor} changed {$target}'s reminder display name from {$from} to {$to}.";
        }

        if ($from !== null && $to === null) {
            return "{$actor} cleared {$target}'s reminder display name override.";
        }

        if ($from === null && $to !== null) {
            return "{$actor} set {$target}'s reminder display name to {$to}.";
        }

        return "{$actor} updated {$target}'s reminder display name.";
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function reminderTimingDescription(string $actor, string $target, array $old, array $new): string
    {
        $fromMode = $this->value($old, 'reminder_mode');
        $toMode = $this->value($new, 'reminder_mode');
        $toTime = $this->value($new, 'reminder_time');

        if ($fromMode !== null && $toMode !== null && $fromMode !== $toMode) {
            $suffix = $toMode === 'fixed_time' && $toTime !== null
                ? " to fixed time ({$toTime})"
                : " to {$toMode}";

            return "{$actor} changed {$target}'s reminder timing from {$fromMode}{$suffix}.";
        }

        if ($toMode === 'fixed_time' && $toTime !== null) {
            return "{$actor} set {$target}'s reminder time to {$toTime}.";
        }

        return "{$actor} updated {$target}'s reminder timing.";
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function quotaChangedDescription(string $actor, string $target, array $old, array $new): string
    {
        $from = $this->value($old, 'quota_mb');
        $to = $this->value($new, 'quota_mb');

        if ($from !== null && $to !== null) {
            return "{$actor} changed {$target}'s storage quota from {$from} MB to {$to} MB.";
        }

        return "{$actor} changed {$target}'s storage quota.";
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function quotaBlockedDescription(string $actor, string $target, array $values): string
    {
        $size = $this->value($values, 'file_size');
        $quota = $this->value($values, 'quota_mb');

        $sentence = "{$actor} was blocked from uploading to {$target} because the storage quota was exceeded";
        $sentence .= $size !== null ? " (file size {$size} bytes" : '';
        $sentence .= $quota !== null ? ($size !== null ? ", quota {$quota} MB" : " (quota {$quota} MB") : '';
        $sentence .= ($size !== null || $quota !== null) ? ')' : '';

        return $sentence.'.';
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function changedFieldsSuffix(array $old, array $new): string
    {
        $fields = array_values(array_unique(array_merge(array_keys($old), array_keys($new))));

        if ($fields === []) {
            return '';
        }

        $readable = collect($fields)
            ->take(3)
            ->map(fn (string $field): string => $this->readableField($field))
            ->implode(', ');

        $extra = count($fields) > 3 ? ' and '.(count($fields) - 3).' more' : '';

        return " ({$readable}{$extra})";
    }

    private function readableField(string $field): string
    {
        return Str::lower(Str::headline($field));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function planSuffix(array $values): string
    {
        $plan = $this->value($values, 'plan_name') ?? $this->value($values, 'subscription_plan_id') ?? $this->value($values, 'plan_id');

        return $plan !== null ? " ({$plan})" : '';
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function daysSuffix(array $values): string
    {
        $days = $this->value($values, 'days') ?? $this->value($values, 'extra_days');

        return $days !== null ? " ({$days} days)" : '';
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function patientCountSuffix(array $values): string
    {
        $count = $this->value($values, 'patient_count');

        return $count !== null ? " for {$count} patients" : '';
    }
}
