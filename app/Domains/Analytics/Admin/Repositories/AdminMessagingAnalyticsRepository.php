<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Analytics\Support\AnalyticsBuckets;
use App\Core\Audit\Enums\AuditAction;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Patients\Models\Patient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AdminMessagingAnalyticsRepository
{
    public function __construct(
        private readonly AdminTherapistFactsRepository $facts,
    ) {}

    /**
     * WhatsApp activity per bucket and template key. Uses outbound_messages and,
     * before that table has data, the audit log (sent and failed only).
     *
     * @return list<array{bucket_key: string, template_key: string, sent: int, delivered: int, failed: int}>
     */
    public function series(AnalyticsPeriod $period): array
    {
        $rows = [];

        $outbound = $this->outbound($period)
            ->selectRaw(AnalyticsBuckets::keySql($period, 'outbound_messages.created_at').' AS bucket_key')
            ->addSelect('outbound_messages.template_key')
            ->selectRaw('COUNT(*) FILTER (WHERE outbound_messages.sent_at IS NOT NULL) AS sent')
            ->selectRaw('COUNT(*) FILTER (WHERE outbound_messages.delivered_at IS NOT NULL) AS delivered')
            ->selectRaw('COUNT(*) FILTER (WHERE outbound_messages.failed_at IS NOT NULL) AS failed')
            ->groupBy('bucket_key', 'outbound_messages.template_key')
            ->get();

        foreach ($outbound as $row) {
            $rows[] = $this->row($row);
        }

        // Before outbound_messages existed, only the audit log recorded sends.
        $legacyEnd = $this->legacyEnd($period);

        if ($legacyEnd !== null) {
            foreach ($this->legacyReminders($period, $legacyEnd) as $row) {
                $rows[] = $this->row($row);
            }

            foreach ($this->legacyActivations($period, $legacyEnd) as $row) {
                $rows[] = $this->row($row);
            }
        }

        return $rows;
    }

    /** @return array{sent: int, failed: int, total: int} */
    public function totals(AnalyticsPeriod $period, bool $previous = false): array
    {
        $row = $this->outbound($period, $previous)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(*) FILTER (WHERE outbound_messages.sent_at IS NOT NULL) AS sent')
            ->selectRaw('COUNT(*) FILTER (WHERE outbound_messages.failed_at IS NOT NULL) AS failed')
            ->first();

        $total = (int) ($row->total ?? 0);
        $sent = (int) ($row->sent ?? 0);
        $failed = (int) ($row->failed ?? 0);

        $legacyEnd = $this->legacyEnd($period, $previous);

        if ($legacyEnd !== null) {
            $from = $previous ? $period->storagePreviousFrom() : $period->storageFrom();

            foreach ([$this->legacyReminders($period, $legacyEnd, $from), $this->legacyActivations($period, $legacyEnd, $from)] as $rows) {
                foreach ($rows as $legacy) {
                    $sent += (int) $legacy->sent;
                    $failed += (int) $legacy->failed;
                    $total += (int) $legacy->sent + (int) $legacy->failed;
                }
            }
        }

        return ['sent' => $sent, 'failed' => $failed, 'total' => $total];
    }

    /** First day delivery receipts were stored, or null. */
    public function deliveryTrackingStartedOn(): ?string
    {
        $first = DB::table('outbound_messages')
            ->where('template_key', '!=', OutboundMessage::TEMPLATE_AUTO_REPLY)
            ->whereNotNull('delivered_at')
            ->min('delivered_at');

        return $first !== null ? CarbonImmutable::parse((string) $first)->toDateString() : null;
    }

    /** @return array<int, int> therapist user id => messages sent in the period */
    public function sentByTherapist(AnalyticsPeriod $period): array
    {
        return $this->outbound($period)
            ->whereNotNull('outbound_messages.therapist_id')
            ->whereNotNull('outbound_messages.sent_at')
            ->groupBy('outbound_messages.therapist_id')
            ->selectRaw('outbound_messages.therapist_id, COUNT(*) AS aggregate')
            ->pluck('aggregate', 'therapist_id')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
    }

    /** @return array<int, int> therapist user id => final reminder failures in the period */
    public function failedRemindersByTherapist(AnalyticsPeriod $period): array
    {
        $query = DB::table('audit_logs')
            ->join('appointment_schedules', function ($join): void {
                $join->on('appointment_schedules.id', '=', 'audit_logs.entity_id')
                    ->where('audit_logs.entity_type', AppointmentSchedule::class);
            })
            ->where('audit_logs.action', AuditAction::ReminderFailedFinal)
            ->where('audit_logs.created_at', '>=', $period->storageFrom())
            ->where('audit_logs.created_at', '<', $period->storageTo());

        return $this->facts->scopeOwnedFact($query, 'appointment_schedules.therapist_id', $period)
            ->groupBy('appointment_schedules.therapist_id')
            ->selectRaw('appointment_schedules.therapist_id, COUNT(*) AS aggregate')
            ->pluck('aggregate', 'therapist_id')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
    }

    private function outbound(AnalyticsPeriod $period, bool $previous = false): Builder
    {
        $query = DB::table('outbound_messages')
            ->where('outbound_messages.created_at', '>=', $previous ? $period->storagePreviousFrom() : $period->storageFrom())
            ->where('outbound_messages.created_at', '<', $previous ? $period->storagePreviousTo() : $period->storageTo())
            // Auto replies answer someone who wrote in; they are not usage.
            ->where('outbound_messages.template_key', '!=', OutboundMessage::TEMPLATE_AUTO_REPLY);

        return $this->facts->scopeOwnedFact($query, 'outbound_messages.therapist_id', $period);
    }

    /** Exclusive end of the range the audit log must cover, or null when outbound_messages covers it all. */
    private function legacyEnd(AnalyticsPeriod $period, bool $previous = false): ?CarbonImmutable
    {
        $first = DB::table('outbound_messages')
            ->where('template_key', '!=', OutboundMessage::TEMPLATE_AUTO_REPLY)
            ->min('created_at');
        $to = $previous ? $period->storagePreviousTo() : $period->storageTo();
        $from = $previous ? $period->storagePreviousFrom() : $period->storageFrom();
        $end = $first === null
            ? $to
            : CarbonImmutable::parse((string) $first, (string) config('app.timezone'))->min($to);

        return $end->greaterThan($from) ? $end : null;
    }

    /** @return \Illuminate\Support\Collection<int, object> */
    private function legacyReminders(AnalyticsPeriod $period, CarbonImmutable $end, ?CarbonImmutable $from = null): \Illuminate\Support\Collection
    {
        $from ??= $period->storageFrom();

        $query = DB::table('audit_logs')
            ->join('appointment_schedules', function ($join): void {
                $join->on('appointment_schedules.id', '=', 'audit_logs.entity_id')
                    ->where('audit_logs.entity_type', AppointmentSchedule::class);
            })
            ->whereIn('audit_logs.action', [AuditAction::ReminderSent, AuditAction::ReminderFailedFinal])
            ->where('audit_logs.created_at', '>=', $from)
            ->where('audit_logs.created_at', '<', $end);

        return $this->facts->scopeOwnedFact($query, 'appointment_schedules.therapist_id', $period)
            ->selectRaw(AnalyticsBuckets::keySql($period, 'audit_logs.created_at').' AS bucket_key')
            ->selectRaw("CASE WHEN audit_logs.new_values->>'location_type' = 'private' THEN 'reminder_private' ELSE 'reminder_clinic' END AS template_key")
            ->selectRaw('COUNT(*) FILTER (WHERE audit_logs.action = ?) AS sent', [AuditAction::ReminderSent->value])
            ->selectRaw('0 AS delivered')
            ->selectRaw('COUNT(*) FILTER (WHERE audit_logs.action = ?) AS failed', [AuditAction::ReminderFailedFinal->value])
            ->groupBy('bucket_key', 'template_key')
            ->get();
    }

    /** @return \Illuminate\Support\Collection<int, object> */
    private function legacyActivations(AnalyticsPeriod $period, CarbonImmutable $end, ?CarbonImmutable $from = null): \Illuminate\Support\Collection
    {
        $from ??= $period->storageFrom();

        $query = DB::table('audit_logs')
            ->join('patients', function ($join): void {
                $join->on('patients.id', '=', 'audit_logs.entity_id')
                    ->where('audit_logs.entity_type', Patient::class);
            })
            ->where('audit_logs.action', AuditAction::PatientPortalActivationSent)
            ->where('audit_logs.created_at', '>=', $from)
            ->where('audit_logs.created_at', '<', $end);

        return $this->facts->scopeOwnedFact($query, 'patients.therapist_id', $period)
            ->selectRaw(AnalyticsBuckets::keySql($period, 'audit_logs.created_at').' AS bucket_key')
            ->selectRaw("'activation' AS template_key")
            ->selectRaw('COUNT(*) AS sent')
            ->selectRaw('0 AS delivered')
            ->selectRaw('0 AS failed')
            ->groupBy('bucket_key')
            ->get();
    }

    /** @return array{bucket_key: string, template_key: string, sent: int, delivered: int, failed: int} */
    private function row(object $row): array
    {
        return [
            'bucket_key' => (string) $row->bucket_key,
            'template_key' => (string) $row->template_key,
            'sent' => (int) $row->sent,
            'delivered' => (int) $row->delivered,
            'failed' => (int) $row->failed,
        ];
    }
}
