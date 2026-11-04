<?php

declare(strict_types=1);

namespace App\Domains\Automation\Interface\Repositories;

use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Automation\DTO\WhatsAppMessageFilterData;
use App\Domains\Automation\Models\OutboundMessage;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** Admin reads of outbound_messages for the WhatsApp Messages page. Bounded queries. */
interface IOutboundMessageReadRepository
{
    /**
     * Newest first.
     *
     * @return LengthAwarePaginator<int, OutboundMessage>
     */
    public function paginate(WhatsAppMessageFilterData $filters, int $page, int $perPage): LengthAwarePaginator;

    public function count(WhatsAppMessageFilterData $filters): int;

    /**
     * Problem rows per error code ('' for none), most first.
     *
     * @return array<string, int>
     */
    public function problemCodeCounts(WhatsAppMessageFilterData $filters): array;

    /**
     * Therapists that sent at least one message, by user id.
     *
     * @return array<int, string>
     */
    public function therapistOptions(): array;

    /** @return list<string> */
    public function problemCodes(): array;

    /** When the first logged message was sent, for the All period. */
    public function firstMessageAt(): ?CarbonImmutable;

    public function find(int $id): ?OutboundMessage;

    /**
     * The reminder log rows behind these outbound rows, keyed by outbound id: by wamid, by the
     * backfill key, or by the appointment and time of a send Meta never accepted.
     *
     * @param  iterable<int, OutboundMessage>  $messages
     * @return array<int, AppointmentReminderMessage>
     */
    public function remindersFor(iterable $messages): array;

    /**
     * Display names of these users, by id.
     *
     * @param  list<int>  $userIds
     * @return array<int, string>
     */
    public function userNames(array $userIds): array;
}
