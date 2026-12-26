<?php

declare(strict_types=1);

namespace App\Core\Audit\Presentation;

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Support\ActivityLabels;
use App\Core\Audit\Support\AuditActionCatalog;
use Carbon\Carbon;
use Illuminate\Support\Str;

final class ActivityPresenterRegistry
{
    /** Fields that must never enter the non-developer presentation. */
    private const HIDDEN_FIELDS = [
        'body', 'notification_body', 'job_id', 'armed_job_id', 'claim_token',
        'content_sid', 'template_sid', 'exception_class', 'error', 'ip_address',
        'user_agent', 'clinical_note', 'notes', 'diagnosis', 'diagnose',
        'chief_complaint', 'sleep_pattern', 'family_history', 'referral_medication',
        'referral_diagnosis', 'past_medical_history',
    ];

    /**
     * Booking events never show a phone, phone hash, file number, booking code or identity field, whatever a writer put in
     * the payload (spec 21.3, 15.4.7). The allowlists below already exclude them: this is a second lock.
     */
    private const BOOKING_REDACTED_FIELDS = [
        'phone', 'phone_e164', 'phone_hash', 'full_name', 'name', 'dob', 'date_of_birth', 'gender', 'email', 'heard_from',
        'file_number', 'file_no', 'booking_code', 'manage_token', 'token',
    ];

    /** @var array<string, list<string>> */
    private const DETAIL_ALLOWLISTS = [
        'auth.' => ['login_identifier_masked', 'email', 'phone', 'channel', 'browser_name', 'os_name'],
        'password_recovery.' => ['email', 'phone', 'channel'],
        'device.' => ['browser_name', 'os_name'],
        'appointment.' => ['date', 'time', 'location_type', 'guest_patient_name'],
        'reminder.' => ['channel', 'recipient_kind', 'appointment_start', 'remind_at', 'location_type', 'attempts', 'failure_reason', 'trigger'],
        'patient.case_report_' => ['channel', 'recipient_kind', 'recipient_user_id', 'reason'],
        'patient.identity_field_updated' => ['field', 'actor_role', 'basis'],
        'patient.booking_code_' => [],
        'patient.portal_activation_' => ['channel', 'recipient_kind', 'email', 'phone'],
        'physio.export_' => ['export_type', 'status'],
        'therapist.export_' => ['export_type', 'patient_count', 'status'],
        'therapist.subscription_' => ['plan_name', 'duration_months', 'duration_days', 'subscription_ends_at'],
        'therapist.patient_identity_' => ['can_edit_patient_identity'],
        'subscription_plan.' => ['name', 'price', 'max_patients', 'max_storage_mb', 'is_active', 'duration_days', 'is_free_trial'],
        'admin.analytics_' => ['format'],
        'admin.broadcast_' => ['audience', 'recipient_count', 'title', 'plan_name'],
        'system.backup_' => ['filename', 'status'],
        // Settings the tab no longer shows stay listed: older audit rows carry them.
        'booking_settings.' => [
            'enabled', 'new_duration_min', 'returning_duration_min', 'buffer_min', 'slot_step_min',
            'min_notice_hours', 'horizon_days', 'daily_cap', 'response_window_hours',
            'cancel_cutoff_hours', 'strike_limit', 'max_upcoming_per_phone', 'intake_enabled', 'notify_email', 'section',
        ],
        'booking_request.' => ['status', 'patient_type', 'date', 'start_time', 'duration_min', 'consent', 'reason', 'verification', 'otp_verified', 'resolution'],
        'booking_link.' => ['slug'],
        'booking_strike.' => ['appointment_schedule_id', 'date', 'removed'],
        'booking_blocklist.' => ['source'],
        'booking_block.' => ['start_date', 'end_date', 'start_time', 'end_time', 'label'],
        'therapist_leads.' => ['file', 'batch', 'count', 'status', 'follow_up_date'],
    ];

    public function __construct(
        private readonly ActivityLabels $labels,
        private readonly ActivityEntityResolverRegistry $entityResolverRegistry,
    ) {}

    /** @return list<string> */
    public function registeredActions(): array
    {
        return AuditActionCatalog::all();
    }

    /** @return array<string, mixed> */
    public function present(AuditLog $log, ActivityResolutionContext $context): array
    {
        $action = (string) $log->action;
        $actor = $context->actor($log->user_id !== null ? (int) $log->user_id : null);
        $subject = $context->subject($log->entity_type, $log->entity_id !== null ? (int) $log->entity_id : null);
        // A patient acting through a booking link has no user row. It must read as "Patient", never as the
        // system (spec 21.4), so the audit actor type decides when there is no user.
        $isPatientActor = $actor === null && $log->actor_type === AuditActorType::Patient;
        $actorName = match (true) {
            $isPatientActor => 'Patient',
            $actor === null => 'TheraLink',
            default => $actor['name'].($actor['deleted'] ? ' (deleted)' : ''),
        };
        $actorRole = match (true) {
            $isPatientActor => 'Patient',
            $actor === null => 'Automatic',
            default => $actor['role'],
        };
        $about = $this->about($log, $subject);
        $headline = $this->headline($log, $actorName, $subject, $about, $context);

        return [
            'headline' => $headline,
            'badge_label' => $this->labels->actionLabel($action),
            'actor_name' => $actor === null && ! $isPatientActor ? 'TheraLink (automatic)' : $actorName,
            'actor_role' => $actorRole,
            'about' => $about,
            'details' => $this->details($action, is_array($log->new_values) ? $log->new_values : []),
            'changes' => $this->changes(
                $action,
                is_array($log->old_values) ? $log->old_values : [],
                is_array($log->new_values) ? $log->new_values : [],
            ),
        ];
    }

    /** @param array<string, mixed>|null $subject */
    private function headline(AuditLog $log, string $actor, ?array $subject, string $about, ActivityResolutionContext $context): string
    {
        $action = (string) $log->action;
        $new = is_array($log->new_values) ? $log->new_values : [];
        $old = is_array($log->old_values) ? $log->old_values : [];
        $person = $this->subjectName($subject, $this->deletedNoun($log));
        $caseTitle = trim((string) ($subject['title'] ?? ''));
        $caseSuffix = $caseTitle !== '' ? ': '.$caseTitle : '';

        if (str_starts_with($action, 'reminder.')) {
            return $this->reminderHeadline($action, $subject, $new);
        }

        if (str_starts_with($action, 'therapist_leads.')) {
            return $this->leadHeadline($action, $actor, $old, $new);
        }

        return match ($action) {
            'template.split' => 'A ROM & Strength assessment was split into a ROM assessment and a Muscle Strength assessment with the same values.',
            'template.split_rolled_back' => 'A ROM & Strength assessment split was undone and the original assessment restored.',
            'injury.opened' => "{$actor} opened a new case for {$person}{$caseSuffix}.",
            'injury.closed' => "{$actor} closed {$person}'s case{$caseSuffix}.",
            'patient.case_report_emailed' => 'A case report for '.$this->caseAbout($subject).' was emailed'.($this->recipientPhrase($new) ?? '').'.',
            'patient.case_report_email_failed' => 'A case report email for '.$this->caseAbout($subject).' could not be sent.',
            'patient.case_report_email_skipped' => 'A case report email for '.$this->caseAbout($subject).' was skipped.',
            'device.new_login' => $actor.' signed in from a new device'.$this->deviceSuffix($new).'.',
            'auth.login.failed' => 'A login attempt failed for '.$this->loginIdentifier($new).'.',
            'auth.login.blocked' => 'A login attempt was blocked for '.$this->loginIdentifier($new).'.',
            'auth.login.locked' => 'Login access was temporarily locked for '.$this->loginIdentifier($new).'.',
            'booking_request.cancelled_by_patient' => 'A patient cancelled their online booking request.',
            'appointment.cancelled_by_patient' => 'A patient cancelled an online booked appointment from their private link.',
            'booking_request.created' => 'A patient requested an online booking.',
            'booking_request.expired' => 'An online booking request expired because it was not answered in time.',
            'booking_request.voided' => 'An online booking request was closed because online booking is not available for this therapist right now.',
            'booking_request.purged' => 'The name and details of a closed online booking request were removed after 30 days.',
            'booking_request.accepted' => $actor.' accepted an online booking request.',
            'booking_request.rejected' => $actor.' rejected an online booking request.',
            'booking_request.details_edited' => $actor.' edited the details of an online booking request.',
            'booking_request.time_proposed' => $actor.' proposed another time for an online booking request.',
            'booking_request.proposal_withdrawn' => $actor.' withdrew the time proposed for an online booking request.',
            'booking_request.proposal_confirmed' => 'A patient confirmed the time proposed for their online booking request.',
            'booking_request.proposal_declined' => 'A patient declined the time proposed for their online booking request.',
            'booking_request.proposal_expired' => 'A proposed time expired because the patient did not answer in time.',
            'booking_request.confirmed_direct' => 'A returning patient booked an appointment online and it was confirmed automatically.',
            'booking_request.confirmation_whatsapp_sent' => 'A WhatsApp confirmation was sent to a new patient whose online booking was accepted.',
            'booking_request.confirmation_whatsapp_failed' => 'The WhatsApp confirmation to a new patient whose online booking was accepted could not be delivered. The therapist was told to contact them.',
            'booking_request.holder_changed' => $actor.' changed the patient of an online booked appointment. Its booking limits and no-shows now follow that patient.',
            'whatsapp.inbound_autoreplied' => 'Someone wrote to the TheraLink WhatsApp number and got the automatic reply.',
            'booking_strike.added' => $log->user_id !== null
                ? $actor.' marked an online booked appointment as missed, so it was recorded as a no-show.'
                : 'A missed online booking was recorded as a no-show.',
            'booking_strike.removed' => match (true) {
                ($new['reason'] ?? null) === 'appointment_deleted' => $actor.' deleted an online booked appointment, so its no-show was removed.',
                $log->user_id !== null => $actor.' changed an appointment that was marked missed, so its no-show was removed.',
                default => 'A no-show was removed because the appointment is no longer marked missed.',
            },
            'booking_strike.reset' => ($subject['kind'] ?? null) === 'patient'
                ? $actor.' reset the online booking no-shows of '.$person.'.'
                : $actor.' reset the no-shows of a phone number for online booking.',
            'booking_blocklist.added' => $actor.' blocked a phone number from online booking.',
            'booking_blocklist.removed' => $actor.' unblocked a phone number for online booking.',
            'booking_settings.updated' => $actor.' updated their online booking settings.',
            'booking_link.slug_changed' => $actor.' changed their booking link. The old link now redirects to the new one.',
            'booking_link.reset' => $actor.' reset their booking link. Links shared earlier no longer work.',
            'booking_block.created' => $actor.' blocked time from online booking.',
            'booking_block.deleted' => $actor.' removed a blocked time from online booking.',
            'appointment.datetime.changed' => $actor.' rescheduled '.$person.$this->dateChangeSuffix($old, $new).'.',
            'appointment.location_type.changed' => $actor.' changed '.$person."'s session location".$this->fromToSuffix($old, $new, 'location_type').'.',
            'appointment.location_type.set' => $actor.' set '.$person."'s session location".$this->valueSuffix($new, 'location_type', ' to ').'.',
            'subscription_plan.created' => $actor.' created the '.$person.' plan.',
            'subscription_plan.updated' => $actor.' changed the '.$person.' plan.',
            'subscription_plan.deleted' => $actor.' deleted the '.$person.' plan.',
            'admin.analytics_exported' => $actor.' exported admin analytics'.$this->valueSuffix($new, 'format', ' as ').'.',
            'admin.broadcast_notification_sent' => $actor.' sent a broadcast notification'.$this->broadcastSuffix($new).'.',
            'physio.export_requested' => $actor.' requested a physiotherapy data export.',
            'physio.export_downloaded' => $actor.' downloaded a physiotherapy data export.',
            'physio.export_failed' => 'A physiotherapy data export could not be prepared.',
            'therapist.panel_theme_updated' => $actor.' changed '.$person."'s panel from ".$this->plainValue($old['panel_theme'] ?? null).' to '.$this->theme($new['panel_theme'] ?? null).'.',
            'therapist.patient_identity_permission_updated' => ($new['can_edit_patient_identity'] ?? false) === true
                ? $actor.' allowed '.$person.' to edit patient identity.'
                : $actor.' stopped '.$person.' from editing patient identity.',
            'therapist.timezone_updated' => $actor.' changed '.$person."'s time zone".$this->fromToSuffix($old, $new, 'timezone').'.',
            'therapist.subscription_assigned' => $actor.' assigned the '.$this->assignedPlanName($new, $context).' plan to '.$person.'.',
            'patient.created' => $actor.' added '.$person.' as a patient.',
            'patient.identity_updated', 'patient.identity_field_updated' => $actor.' updated '.$person."'s profile.",
            'patient.reports_access_approved', 'patient.reports_access_auto_approved' => $actor.' approved report access for '.$person.'.',
            'patient.reports_access_declined', 'patient.reports_access_auto_declined' => $actor.' declined report access for '.$person.'.',
            'patient.reports_access_resent' => $actor.' resent a report-access request for '.$person.'.',
            'patient.restored' => $actor.' restored the removed file of '.$person.'.',
            'patient.booking_code_regenerated' => $actor.' regenerated the booking code for '.$person.'.',
            'patient.portal_activation_sent' => $actor.' sent a portal activation link for '.$person.'.',
            'patient.portal_activation_resent' => $actor.' resent a portal activation link for '.$person.'.',
            'patient.portal_activation_queued' => 'A portal activation link for '.$person.' was queued and goes out shortly.',
            'patient.login_ready_message_queued', 'therapist.login_ready_message_queued' => 'A login-ready message for '.$person.' was queued and goes out shortly.',
            'therapist.activation_message_queued' => 'An activation message for '.$person.' was queued and goes out shortly.',
            'patient.case_report_viewed' => $actor.' viewed a case report for '.$this->caseAbout($subject).'.',
            'patient.session_report_viewed' => $actor.' viewed a session report for '.$person.'.',
            'exercise.created' => $actor.' created '.$about.'.',
            'exercise.updated' => $actor.' updated '.$about.'.',
            'exercise.deleted' => $actor.' deleted '.$about.'.',
            'password_recovery.no_email_on_file' => 'Password recovery could not continue because no email was on file.',
            'patient.user_orphan_cleanup' => $actor.' cleaned up an orphaned patient account.',
            'therapist.subscription_manual_days' => $actor.' added manual validity days for '.$person.'.',
            default => $this->genericHeadline($actor, $action, $about),
        };
    }

    /** @param array<string, mixed> $old @param array<string, mixed> $new */
    private function leadHeadline(string $action, string $actor, array $old, array $new): string
    {
        $count = isset($new['count']) && is_numeric($new['count']) ? (int) $new['count'] : null;
        $leads = $count === null ? 'leads' : $count.' '.($count === 1 ? 'lead' : 'leads');
        $created = is_array($new['counts'] ?? null) && is_numeric($new['counts']['created'] ?? null)
            ? (int) $new['counts']['created']
            : null;
        $name = trim((string) ($old['name'] ?? ''));

        return match ($action) {
            'therapist_leads.imported' => $created === null
                ? $actor.' imported leads from a file.'
                : $actor.' imported '.$created.' new '.($created === 1 ? 'lead' : 'leads').' from a file.',
            'therapist_leads.bulk_updated' => $actor.' updated '.$leads.' at once.',
            'therapist_leads.bulk_deleted' => $actor.' deleted '.$leads.' at once.',
            'therapist_leads.exported' => $actor.' exported '.$leads.'.',
            'therapist_leads.deleted' => $name !== '' ? $actor.' deleted the lead '.$name.'.' : $actor.' deleted a lead.',
            default => $actor.' changed leads.',
        };
    }

    /** @param array<string, mixed> $new */
    private function assignedPlanName(array $new, ActivityResolutionContext $context): string
    {
        $plan = $context->reference('plan', isset($new['plan_id']) ? (int) $new['plan_id'] : null);
        $name = trim((string) ($plan['name'] ?? $new['plan_name'] ?? 'subscription'));

        return $name !== '' ? $name : 'subscription';
    }

    /** @param array<string, mixed>|null $subject @param array<string, mixed> $new */
    private function reminderHeadline(string $action, ?array $subject, array $new): string
    {
        $session = $this->appointmentPhrase($subject, $new);
        $channel = strtolower((string) ($new['channel'] ?? '')) === 'whatsapp' ? 'WhatsApp ' : '';

        return match ($action) {
            'reminder.sent' => "A {$channel}reminder was sent for {$session}.",
            'reminder.failed_final', 'reminder.mark_failed_after_delivery' => "A {$channel}reminder for {$session} could not be completed.",
            'reminder.delivery_failed' => "A {$channel}reminder for {$session} was sent but WhatsApp could not deliver it.",
            'reminder.skipped_no_contact' => "A reminder for {$session} was skipped because no contact method was available.",
            'reminder.skipped_feature_gate', 'reminder.skipped_subscription_lockout' => "A reminder for {$session} was skipped because the feature was unavailable.",
            'reminder.skipped_whatsapp_reminders_disabled' => "A reminder for {$session} was skipped because WhatsApp reminders were turned off.",
            'reminder.skipped_deferred_past_start' => "A reminder for {$session} was skipped because the session had started before it could be sent.",
            'reminder.armed', 'reminder.armed_immediate_fixed_time_fallback', 'reminder.timezone_change_rearmed' => "A reminder was scheduled for {$session}.",
            'reminder.plan_change_rearmed' => 'Upcoming reminders were scheduled after the plan changed to include them.',
            'reminder.plan_change_cancelled' => 'Upcoming reminders were cancelled because the plan no longer includes them.',
            default => "A reminder update was recorded for {$session}.",
        };
    }

    /** @param array<string, mixed>|null $subject */
    private function about(AuditLog $log, ?array $subject): string
    {
        if ($subject === null) {
            $action = (string) $log->action;
            $new = is_array($log->new_values) ? $log->new_values : [];
            if (str_starts_with($action, 'therapist_leads.')) {
                return 'Leads';
            }
            if (str_contains($action, 'export')) {
                $type = isset($new['export_type']) ? Str::headline((string) $new['export_type']).' export' : 'Data export';

                return $type;
            }
            if (str_starts_with($action, 'admin.analytics')) {
                return 'Admin analytics';
            }
            if (str_starts_with($action, 'admin.broadcast')) {
                return 'Broadcast notification';
            }
            if (str_starts_with($action, 'system.backup')) {
                return isset($new['filename']) ? 'Backup '.basename((string) $new['filename']) : 'Database backup';
            }

            return $this->deletedNoun($log);
        }

        $name = $this->subjectName($subject, $this->deletedNoun($log));
        $title = trim((string) ($subject['title'] ?? ''));

        if (($subject['kind'] ?? '') === 'appointment') {
            return $this->appointmentAbout($subject);
        }

        if (($subject['kind'] ?? '') === 'case') {
            return $title !== '' ? "{$name}, {$title}" : "{$name}'s case";
        }

        if (($subject['kind'] ?? '') === 'plan') {
            return $name.' plan';
        }

        return $name;
    }

    /** @param array<string, mixed> $values @return list<array{label: string, value: string}> */
    private function details(string $action, array $values): array
    {
        $allowed = $this->allowedFields($action);
        $rows = [];
        foreach ($allowed as $field) {
            if (! array_key_exists($field, $values) || $values[$field] === null || $values[$field] === '') {
                continue;
            }
            if (in_array($field, self::HIDDEN_FIELDS, true) || ($this->isBookingAction($action) && in_array($field, self::BOOKING_REDACTED_FIELDS, true))) {
                continue;
            }

            $rows[] = ['label' => $this->fieldLabel($field), 'value' => $this->displayValue($field, $values[$field])];
        }

        return $rows;
    }

    /** @param array<string, mixed> $old @param array<string, mixed> $new @return list<array{label: string, before: string, after: string}> */
    private function changes(string $action, array $old, array $new): array
    {
        if ($old === []) {
            return [];
        }

        $rows = [];
        foreach ($this->allowedFields($action) as $field) {
            if (! array_key_exists($field, $old) || ! array_key_exists($field, $new) || $old[$field] === $new[$field]) {
                continue;
            }

            $rows[] = [
                'label' => $this->fieldLabel($field),
                'before' => $this->displayValue($field, $old[$field]),
                'after' => $this->displayValue($field, $new[$field]),
            ];
        }

        return $rows;
    }

    /** @return list<string> */
    private function allowedFields(string $action): array
    {
        foreach (self::DETAIL_ALLOWLISTS as $prefix => $fields) {
            if (str_starts_with($action, $prefix)) {
                return $fields;
            }
        }

        return [];
    }

    private function genericHeadline(string $actor, string $action, string $about): string
    {
        $words = Str::of($action)->afterLast('.')->replace('_', ' ')->lower()->toString();
        $verb = match (true) {
            str_contains($words, 'failed') => 'could not complete',
            str_contains($words, 'uploaded') => 'uploaded',
            str_contains($words, 'exported') => 'exported',
            str_contains($words, 'viewed') => 'viewed',
            str_contains($words, 'claimed') => 'claimed',
            str_contains($words, 'skipped') => 'skipped',
            str_contains($words, 'deactivated') => 'deactivated',
            str_contains($words, 'reactivated') => 'reactivated',
            str_contains($words, 'activated') => 'activated',
            str_contains($words, 'unlinked') => 'unlinked',
            str_contains($words, 'linked') => 'linked',
            str_contains($words, 'unassigned') => 'unassigned',
            str_contains($words, 'removed') => 'removed',
            str_contains($words, 'added') => 'added',
            str_contains($words, 'reset') => 'reset',
            str_contains($words, 'saved') => 'saved',
            str_contains($words, 'initiated') => 'started',
            str_contains($words, 'revoked') => 'revoked',
            str_contains($words, 'rearmed') => 'rescheduled',
            str_contains($words, 'armed') => 'scheduled',
            str_contains($words, 'suppressed') => 'suppressed',
            str_contains($words, 'cleared') => 'cleared',
            str_contains($words, 'resolved') => 'resolved',
            str_contains($words, 'blocked') => 'blocked',
            str_contains($words, 'fulfilled') => 'fulfilled',
            str_contains($words, 'completed') => 'completed',
            str_ends_with($words, 'run') => 'ran',
            str_contains($words, 'assigned') => 'assigned',
            str_contains($words, 'cancelled') => 'cancelled',
            str_contains($words, 'subscribed') => 'started a subscription for',
            str_contains($words, 'suspended') => 'suspended',
            str_contains($words, 'notified') => 'notified',
            str_contains($words, 'backfilled') => 'backfilled',
            str_contains($words, 'generated') => 'generated',
            str_contains($words, 'retried'), str_contains($words, 'retry') => 'retried',
            str_contains($words, 'ended') => 'ended',
            str_contains($words, 'unhidden') => 'made visible',
            str_contains($words, 'hidden') => 'hid',
            str_contains($words, 'deleted') => 'deleted',
            str_contains($words, 'created') => 'created',
            str_contains($words, 'updated'), str_contains($words, 'changed') => 'updated',
            str_contains($words, 'sent') => 'sent',
            str_contains($words, 'downloaded') => 'downloaded',
            str_contains($words, 'requested') => 'requested',
            str_contains($words, 'expired') => 'expired',
            default => 'recorded an update for',
        };

        return $verb === 'expired'
            ? ucfirst($about).' expired.'
            : "{$actor} {$verb} {$about}.";
    }

    /** @param array<string, mixed>|null $subject */
    private function subjectName(?array $subject, string $fallback): string
    {
        if ($subject === null) {
            return $fallback;
        }

        $name = trim((string) ($subject['name'] ?? ''));
        if ($name === '' || $name === 'Unknown person') {
            return $fallback;
        }

        return $name.(! empty($subject['deleted']) ? ' (deleted)' : '');
    }

    private function deletedNoun(AuditLog $log): string
    {
        $type = $this->entityResolverRegistry->canonicalType((string) $log->entity_type);
        $noun = match ($type) {
            'appointment' => 'appointment',
            'injury' => 'case',
            'patient' => 'patient',
            'therapist' => 'therapist',
            'user' => 'person',
            'plan' => 'subscription plan',
            default => 'activity record',
        };

        return in_array($type, ['appointment', 'injury', 'patient', 'therapist', 'user', 'plan'], true)
            ? 'a deleted '.$noun
            : 'an '.$noun;
    }

    /** @param array<string, mixed>|null $subject */
    private function caseAbout(?array $subject): string
    {
        if ($subject === null) {
            return 'a deleted case';
        }
        $name = $this->subjectName($subject, 'a patient');
        $title = trim((string) ($subject['title'] ?? ''));

        return $title !== '' ? "{$name} ({$title})" : "{$name}'s case";
    }

    /** @param array<string, mixed>|null $subject @param array<string, mixed> $new */
    private function appointmentPhrase(?array $subject, array $new): string
    {
        if ($subject === null) {
            return 'a deleted appointment';
        }
        $name = $this->subjectName($subject, 'a patient');
        $when = $this->appointmentDate($subject, $new);

        return $when !== null ? "{$name}'s session on {$when}" : "{$name}'s session";
    }

    /** @param array<string, mixed> $subject */
    private function appointmentAbout(array $subject): string
    {
        $name = $this->subjectName($subject, 'Patient');
        $when = $this->appointmentDate($subject, []);

        return $when !== null ? "{$name} — {$when}" : "{$name}'s session";
    }

    /** @param array<string, mixed> $subject @param array<string, mixed> $new */
    private function appointmentDate(array $subject, array $new): ?string
    {
        $start = $new['appointment_start'] ?? null;
        try {
            if (is_string($start) && $start !== '') {
                return Carbon::parse($start)->format('D j M, g:i A');
            }
            if (! empty($subject['date']) && ! empty($subject['time'])) {
                return Carbon::parse($subject['date'].' '.$subject['time'])->format('D j M, g:i A');
            }
        } catch (\Throwable) {
        }

        return null;
    }

    /** @param array<string, mixed> $new */
    private function recipientPhrase(array $new): ?string
    {
        return match ((string) ($new['recipient_kind'] ?? '')) {
            'patient' => ' to the patient',
            'guardian' => ' to the patient’s guardian',
            default => null,
        };
    }

    /** @param array<string, mixed> $new */
    private function deviceSuffix(array $new): string
    {
        $browser = trim((string) ($new['browser_name'] ?? ''));
        $os = trim((string) ($new['os_name'] ?? ''));

        return $browser !== '' && $os !== '' ? " ({$browser} on {$os})" : '';
    }

    /** @param array<string, mixed> $new */
    private function loginIdentifier(array $new): string
    {
        foreach (['login_identifier_masked', 'identifier', 'login', 'email', 'phone'] as $key) {
            if (isset($new[$key]) && is_scalar($new[$key]) && trim((string) $new[$key]) !== '') {
                return match ($key) {
                    'phone' => $this->maskPhone((string) $new[$key]),
                    'email' => $this->maskEmail((string) $new[$key]),
                    default => (string) $new[$key],
                };
            }
        }

        return 'an unknown account';
    }

    /** @param array<string, mixed> $old @param array<string, mixed> $new */
    private function dateChangeSuffix(array $old, array $new): string
    {
        $from = $this->humanDateTime($old['date'] ?? null, $old['time'] ?? null);
        $to = $this->humanDateTime($new['date'] ?? null, $new['time'] ?? null);

        return $from !== null && $to !== null ? " from {$from} to {$to}" : '';
    }

    private function humanDateTime(mixed $date, mixed $time): ?string
    {
        try {
            return is_scalar($date) && is_scalar($time) ? Carbon::parse("{$date} {$time}")->format('D j M, g:i A') : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param array<string, mixed> $old @param array<string, mixed> $new */
    private function fromToSuffix(array $old, array $new, string $field): string
    {
        if (! isset($old[$field], $new[$field])) {
            return '';
        }

        return ' from '.$this->plainValue($old[$field]).' to '.$this->plainValue($new[$field]);
    }

    /** @param array<string, mixed> $values */
    private function valueSuffix(array $values, string $field, string $prefix): string
    {
        return isset($values[$field]) && is_scalar($values[$field]) ? $prefix.$this->plainValue($values[$field]) : '';
    }

    /** @param array<string, mixed> $new */
    private function broadcastSuffix(array $new): string
    {
        $audience = isset($new['audience']) ? ' to '.Str::lower(Str::headline((string) $new['audience'])) : '';
        $count = isset($new['recipient_count']) ? ' for '.(int) $new['recipient_count'].' recipients' : '';

        return $audience.$count;
    }

    private function theme(mixed $value): string
    {
        return $this->plainValue($value).' theme';
    }

    private function fieldLabel(string $field): string
    {
        return match ($field) {
            'recipient_user_id' => 'Recipient',
            'recipient_kind' => 'Sent to',
            'appointment_start' => 'Appointment',
            'remind_at' => 'Scheduled for',
            'location_type' => 'Location',
            'browser_name' => 'Browser',
            'os_name' => 'Operating system',
            'login_identifier_masked' => 'Account',
            'export_type' => 'Export type',
            'subscription_ends_at' => 'Ends on',
            'is_active' => 'Active',
            'is_free_trial' => 'Free trial',
            'resolution' => 'Patient file',
            default => Str::headline($field),
        };
    }

    private function displayValue(string $field, mixed $value): string
    {
        // `max_upcoming_per_phone` is a count, not a phone number.
        if (str_contains($field, 'phone') && $field !== 'max_upcoming_per_phone') {
            return $this->maskPhone((string) $value);
        }
        // How the therapist added the patient when accepting an online booking (BookingAcceptResolution).
        if ($field === 'resolution') {
            return match ((string) $value) {
                'auto' => 'No choice was needed',
                'book_file' => 'Booked for an existing file',
                'link_existing' => 'Opened a file for the existing account',
                'create_dependent' => 'Added as a dependent of the number\'s owner',
                'restore_file' => 'Restored the removed file',
                'create_new' => 'Created a new file',
                default => $this->plainValue($value),
            };
        }
        if ($field === 'channel') {
            return Str::upper((string) $value) === 'WHATSAPP' ? 'WhatsApp' : Str::headline((string) $value);
        }
        if (in_array($field, ['appointment_start', 'remind_at', 'subscription_ends_at'], true) && is_scalar($value)) {
            try {
                return Carbon::parse((string) $value)->format('D j M Y, g:i A');
            } catch (\Throwable) {
            }
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        return is_scalar($value) ? $this->plainValue($value) : '';
    }

    private function plainValue(mixed $value): string
    {
        return Str::of((string) $value)->replace('_', ' ')->lower()->toString();
    }

    private function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return 'Phone ending in '.substr($digits, -4);
    }

    private function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        if ($domain === '') {
            return 'a masked account';
        }

        return mb_substr($local, 0, 1).'***@'.$domain;
    }

    private function isBookingAction(string $action): bool
    {
        return str_starts_with($action, 'booking_') || $action === 'appointment.cancelled_by_patient';
    }
}
