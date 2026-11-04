<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Interface\Repositories;

use App\Domains\Appointments\DTO\WhatsAppReminderFilterData;
use App\Domains\Appointments\Models\AppointmentLinkClick;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Admin reads of the WhatsApp reminder log. Bounded queries; list rows carry no encrypted column. */
interface IAppointmentReminderMessageReadRepository
{
    /**
     * Newest first.
     *
     * @return LengthAwarePaginator<int, AppointmentReminderMessage>
     */
    public function paginate(WhatsAppReminderFilterData $filters, int $page, int $perPage): LengthAwarePaginator;

    public function count(WhatsAppReminderFilterData $filters): int;

    /**
     * Problem rows (rejected or failed) per error code, most frequent first.
     *
     * @return array<string, int> error code ('' for none) => count
     */
    public function problemCodeCounts(WhatsAppReminderFilterData $filters): array;

    /**
     * Therapists that have reminders in the log, by their name at send time.
     *
     * @return array<int, string> therapist user id => name
     */
    public function therapistOptions(): array;

    /**
     * Error codes present on rejected or failed rows ('' for a refusal with no Meta code).
     *
     * @return list<string>
     */
    public function problemCodes(): array;

    /** One row with its timeline, for the detail view. */
    public function findWithEvents(int $id): ?AppointmentReminderMessage;

    /**
     * Opens of the appointment's map and contact links, oldest first.
     *
     * @return Collection<int, AppointmentLinkClick>
     */
    public function clicksForAppointment(int $appointmentId): Collection;

    public function therapistProfileIdFor(int $therapistUserId): ?int;
}
