<?php

declare(strict_types=1);

namespace App\Domains\Automation\Repositories;

use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\DTO\WhatsAppMessageFilterData;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageReadRepository;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Support\WhatsAppErrorExplanation;
use App\Domains\Automation\Support\WhatsAppRecipientHash;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class OutboundMessageReadRepository implements IOutboundMessageReadRepository
{
    /** A send Meta never accepted is matched to its reminder log row within this many seconds. */
    private const int SAME_SEND_SECONDS = 600;

    public function __construct(private readonly WhatsAppRecipientHash $recipientHash) {}

    public function paginate(WhatsAppMessageFilterData $filters, int $page, int $perPage): LengthAwarePaginator
    {
        return $this->filtered($filters)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function count(WhatsAppMessageFilterData $filters): int
    {
        return $this->filtered($filters)->count();
    }

    public function problemCodeCounts(WhatsAppMessageFilterData $filters): array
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
        $ids = OutboundMessage::query()
            ->whereNotNull('therapist_id')
            ->distinct()
            ->limit(500)
            ->pluck('therapist_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $names = $this->userNames($ids);
        asort($names);

        return $names;
    }

    public function problemCodes(): array
    {
        return OutboundMessage::query()
            ->where('status', OutboundMessage::STATUS_FAILED)
            ->selectRaw("distinct coalesce(error_code, '') as code")
            ->limit(200)
            ->pluck('code')
            ->map(static fn (mixed $code): string => (string) $code)
            ->all();
    }

    public function firstMessageAt(): ?CarbonImmutable
    {
        $first = OutboundMessage::query()->min('created_at');

        return $first !== null ? CarbonImmutable::parse((string) $first) : null;
    }

    public function find(int $id): ?OutboundMessage
    {
        /** @var OutboundMessage|null */
        return OutboundMessage::query()->find($id);
    }

    public function remindersFor(iterable $messages): array
    {
        $byWamid = [];
        $byKey = [];
        $unmatched = [];

        foreach ($messages as $message) {
            if ($message->context_type !== MessageContext::APPOINTMENT) {
                continue;
            }

            if ($message->provider_sid !== null) {
                $byWamid[(string) $message->provider_sid] = (int) $message->id;
            } elseif (is_string($message->backfill_key) && str_starts_with($message->backfill_key, 'arm:')) {
                $byKey[(int) substr($message->backfill_key, 4)] = (int) $message->id;
            } elseif ($message->context_id !== null) {
                $unmatched[] = $message;
            }
        }

        $found = [];

        if ($byWamid !== []) {
            foreach (AppointmentReminderMessage::query()->whereIn('wamid', array_keys($byWamid))->get() as $reminder) {
                $found[$byWamid[(string) $reminder->wamid]] = $reminder;
            }
        }

        if ($byKey !== []) {
            foreach (AppointmentReminderMessage::query()->whereIn('id', array_keys($byKey))->get() as $reminder) {
                $found[$byKey[(int) $reminder->id]] = $reminder;
            }
        }

        foreach ($unmatched as $message) {
            $at = CarbonImmutable::instance($message->created_at);
            $reminder = AppointmentReminderMessage::query()
                ->where('appointment_schedule_id', $message->context_id)
                ->whereNull('wamid')
                ->whereBetween('occurred_at', [$at->subSeconds(self::SAME_SEND_SECONDS), $at->addSeconds(self::SAME_SEND_SECONDS)])
                ->orderByDesc('occurred_at')
                ->first();

            if ($reminder !== null) {
                $found[(int) $message->id] = $reminder;
            }
        }

        return $found;
    }

    public function userNames(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return User::query()
            ->whereIn('id', array_values(array_unique($userIds)))
            ->get(['id', 'first_name', 'middle_name', 'last_name'])
            ->mapWithKeys(static fn (User $user): array => [(int) $user->id => $user->fullName() !== '' ? $user->fullName() : 'User #'.$user->id])
            ->all();
    }

    /**
     * @return Builder<OutboundMessage>
     */
    private function filtered(WhatsAppMessageFilterData $filters): Builder
    {
        $query = OutboundMessage::query()->where('channel', 'whatsapp');

        if ($filters->from !== null) {
            $query->whereBetween('created_at', [$filters->from, $filters->to]);
        } else {
            $query->where('created_at', '<=', $filters->to);
        }

        $this->applyStatus($query, $filters->status);

        if ($filters->therapistId !== null) {
            $query->where('therapist_id', $filters->therapistId);
        }

        if ($filters->type === 'other') {
            $query->whereNotIn('template_key', array_merge(...array_values(WhatsAppMessageFilterData::TYPES)));
        } elseif (isset(WhatsAppMessageFilterData::TYPES[$filters->type])) {
            $query->whereIn('template_key', WhatsAppMessageFilterData::TYPES[$filters->type]);
        }

        if ($filters->source === 'live') {
            $query->whereNull('backfill_key');
        } elseif ($filters->source === 'backfill') {
            $query->whereNotNull('backfill_key');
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
     * @param  Builder<OutboundMessage>  $query
     */
    private function applyStatus(Builder $query, string $status): void
    {
        match ($status) {
            'queued' => $query->where('status', OutboundMessage::STATUS_QUEUED),
            'sent' => $query->where(static fn (Builder $q) => $q
                ->whereIn('status', [OutboundMessage::STATUS_SENT, OutboundMessage::STATUS_DELIVERED, OutboundMessage::STATUS_READ])
                ->orWhere(static fn (Builder $failed) => $failed->where('status', OutboundMessage::STATUS_FAILED)->whereNotNull('provider_sid'))),
            'delivered' => $query->where(static fn (Builder $q) => $q->whereNotNull('delivered_at')->orWhereNotNull('read_at')),
            'read' => $query->whereNotNull('read_at'),
            'not_sent' => $query->where('status', OutboundMessage::STATUS_FAILED)->whereNull('provider_sid'),
            'failed' => $query->where('status', OutboundMessage::STATUS_FAILED)->whereNotNull('provider_sid'),
            'problems' => $query->where('status', OutboundMessage::STATUS_FAILED),
            default => null,
        };
    }

    /**
     * @param  Builder<OutboundMessage>  $query
     */
    private function applyErrorReason(Builder $query, string $reason): void
    {
        $query->where('status', OutboundMessage::STATUS_FAILED);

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
     * A user or therapist name, a reminder's patient name or file number; a phone number by the
     * hash of its E.164 form, so no stored number is ever decrypted for a search.
     *
     * @param  Builder<OutboundMessage>  $query
     */
    private function applySearch(Builder $query, string $search): void
    {
        $like = '%'.addcslashes(mb_substr($search, 0, 100), '%_\\').'%';
        $hash = preg_match('/\d{6,}/', preg_replace('/\D+/', '', $search) ?? '') === 1 ? $this->recipientHash->of($search) : null;

        $users = User::query()
            ->select('id')
            ->whereRaw("concat_ws(' ', first_name, middle_name, last_name) ilike ?", [$like]);

        $reminders = AppointmentReminderMessage::query()
            ->select('appointment_schedule_id')
            ->whereNotNull('appointment_schedule_id')
            ->where(static fn (Builder $q) => $q
                ->where('patient_name', 'ilike', $like)
                ->orWhere('recipient_name', 'ilike', $like)
                ->orWhere('patient_file_no', 'ilike', $like));

        $query->where(static function (Builder $q) use ($users, $reminders, $hash): void {
            $q->whereIn('user_id', $users)
                ->orWhereIn('therapist_id', $users)
                ->orWhere(static fn (Builder $appointment) => $appointment
                    ->where('context_type', MessageContext::APPOINTMENT)
                    ->whereIn('context_id', $reminders));

            if ($hash !== null) {
                $q->orWhere('recipient_hash', $hash);
            }
        });
    }
}
