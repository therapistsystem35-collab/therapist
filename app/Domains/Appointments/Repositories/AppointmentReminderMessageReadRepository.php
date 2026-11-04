<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Repositories;

use App\Domains\Appointments\DTO\WhatsAppReminderFilterData;
use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderMessageReadRepository;
use App\Domains\Appointments\Models\AppointmentLinkClick;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Support\WhatsAppErrorExplanation;
use App\Domains\Automation\Support\WhatsAppRecipientHash;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class AppointmentReminderMessageReadRepository implements IAppointmentReminderMessageReadRepository
{
    /** What a list row needs. The phone, text and parameters stay out of it. */
    private const array LIST_COLUMNS = [
        'id', 'source', 'appointment_schedule_id', 'therapist_id', 'therapist_name', 'practice_name',
        'patient_id', 'patient_name', 'patient_file_no', 'recipient_kind', 'recipient_name', 'recipient_masked',
        'appointment_date', 'appointment_time', 'appointment_timezone', 'location_type', 'location_label',
        'template', 'status', 'deferrals', 'occurred_at', 'accepted_at', 'rejected_at', 'sent_at',
        'delivered_at', 'read_at', 'failed_at', 'last_status_at', 'error_code', 'error_title',
    ];

    private const array PROBLEM_STATUSES = [ReminderMessageStatus::Rejected->value, ReminderMessageStatus::Failed->value];

    public function __construct(private readonly WhatsAppRecipientHash $recipientHash) {}

    public function paginate(WhatsAppReminderFilterData $filters, int $page, int $perPage): LengthAwarePaginator
    {
        return $this->filtered($filters)
            ->select(self::LIST_COLUMNS)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function count(WhatsAppReminderFilterData $filters): int
    {
        return $this->filtered($filters)->count();
    }

    public function problemCodeCounts(WhatsAppReminderFilterData $filters): array
    {
        return $this->filtered($filters->withStatus('problems'))
            ->selectRaw("coalesce(error_code, '') as code, count(*) as aggregate")
            ->groupBy('code')
            ->orderByDesc('aggregate')
            ->pluck('aggregate', 'code')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
    }

    public function therapistOptions(): array
    {
        return AppointmentReminderMessage::query()
            ->whereNotNull('therapist_id')
            ->selectRaw('therapist_id, max(therapist_name) as name')
            ->groupBy('therapist_id')
            ->orderBy('name')
            ->limit(500)
            ->pluck('name', 'therapist_id')
            ->map(static fn (mixed $name): string => trim((string) $name) !== '' ? (string) $name : 'Therapist')
            ->all();
    }

    public function problemCodes(): array
    {
        return AppointmentReminderMessage::query()
            ->whereIn('status', self::PROBLEM_STATUSES)
            ->selectRaw("distinct coalesce(error_code, '') as code")
            ->limit(200)
            ->pluck('code')
            ->map(static fn (mixed $code): string => (string) $code)
            ->all();
    }

    public function findWithEvents(int $id): ?AppointmentReminderMessage
    {
        /** @var AppointmentReminderMessage|null */
        return AppointmentReminderMessage::query()
            ->with(['events' => static fn ($query) => $query->orderBy('occurred_at')->orderBy('id')])
            ->find($id);
    }

    public function clicksForAppointment(int $appointmentId): Collection
    {
        return AppointmentLinkClick::query()
            ->where('appointment_schedule_id', $appointmentId)
            ->orderBy('clicked_at')
            ->limit(200)
            ->get();
    }

    public function therapistProfileIdFor(int $therapistUserId): ?int
    {
        $id = TherapistProfile::query()->where('user_id', $therapistUserId)->value('id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * @return Builder<AppointmentReminderMessage>
     */
    private function filtered(WhatsAppReminderFilterData $filters): Builder
    {
        $query = AppointmentReminderMessage::query()
            ->whereBetween('occurred_at', [$filters->from, $filters->to]);

        $this->applyStatus($query, $filters->status);

        if ($filters->therapistId !== null) {
            $query->where('therapist_id', $filters->therapistId);
        }

        if ($filters->template !== 'all') {
            $query->where('template', $filters->template === 'private'
                ? WhatsAppTemplate::AppointmentReminderPrivate->metaName()
                : WhatsAppTemplate::AppointmentReminder->metaName());
        }

        if ($filters->source !== 'all') {
            $query->where('source', $filters->source);
        }

        if ($filters->errorReason !== 'all') {
            $this->applyErrorReason($query, $filters->errorReason);
        }

        if ($filters->search !== '') {
            $this->applySearch($query, $filters->search);
        }

        return $query;
    }

    /**
     * Sent, Delivered and Read are reached stages, so each one counts every row that got at least
     * that far: the Sent card is everything Meta accepted.
     *
     * @param  Builder<AppointmentReminderMessage>  $query
     */
    private function applyStatus(Builder $query, string $status): void
    {
        match ($status) {
            'sent' => $query->whereIn('status', [ReminderMessageStatus::Sent->value, ReminderMessageStatus::Delivered->value, ReminderMessageStatus::Read->value, ReminderMessageStatus::Failed->value]),
            'delivered' => $query->where(static fn (Builder $q) => $q->whereNotNull('delivered_at')->orWhereNotNull('read_at')),
            'read' => $query->whereNotNull('read_at'),
            'problems' => $query->whereIn('status', self::PROBLEM_STATUSES),
            'queued', 'delayed', 'not_sent', 'rejected', 'failed' => $query->where('status', $status),
            default => null,
        };
    }

    /**
     * @param  Builder<AppointmentReminderMessage>  $query
     */
    private function applyErrorReason(Builder $query, string $reason): void
    {
        $query->whereIn('status', self::PROBLEM_STATUSES);

        if ($reason === 'not_sent_by_app') {
            $query->whereNull('error_code');

            return;
        }

        if (str_starts_with($reason, 'other_')) {
            $query->where('error_code', substr($reason, strlen('other_')));

            return;
        }

        $query->whereIn('error_code', WhatsAppErrorExplanation::codesFor($reason) ?: ['__none__']);
    }

    /**
     * Name or file number by text; a phone number by the hash of its E.164 form, so the stored
     * number is never decrypted for a search.
     *
     * @param  Builder<AppointmentReminderMessage>  $query
     */
    private function applySearch(Builder $query, string $search): void
    {
        $like = '%'.addcslashes(mb_substr($search, 0, 100), '%_\\').'%';
        $hash = preg_match('/\d{6,}/', preg_replace('/\D+/', '', $search) ?? '') === 1 ? $this->recipientHash->of($search) : null;

        $query->where(static function (Builder $q) use ($like, $hash): void {
            $q->where('patient_name', 'ilike', $like)
                ->orWhere('recipient_name', 'ilike', $like)
                ->orWhere('patient_file_no', 'ilike', $like);

            if ($hash !== null) {
                $q->orWhere('recipient_hash', $hash);
            }
        });
    }
}
