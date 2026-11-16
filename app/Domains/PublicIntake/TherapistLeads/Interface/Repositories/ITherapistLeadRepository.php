<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Interface\Repositories;

use App\Domains\PublicIntake\TherapistLeads\DTO\CreateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadContactData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadFilterData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportRowData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadStatsData;
use App\Domains\PublicIntake\TherapistLeads\DTO\UpdateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface ITherapistLeadRepository
{
    public const string PAGE_NAME = 'leadsPage';

    /**
     * Filtered, sorted page of leads (page name 'leadsPage'). Pass $filters->perPage as $perPage.
     *
     * @return LengthAwarePaginator<int, TherapistLead>
     */
    public function paginate(TherapistLeadFilterData $filters, int $perPage, int $page = 1): LengthAwarePaginator;

    public function find(int $id): ?TherapistLead;

    /**
     * Leads with these ids, in the list's default order. Missing ids are skipped.
     *
     * @param  list<int>  $ids
     * @return Collection<int, TherapistLead>
     */
    public function findMany(array $ids): Collection;

    /**
     * @param  list<int>  $ids
     * @return list<int> the ids that exist
     */
    public function existingIds(array $ids): array;

    public function existsByPhoneDigits(string $phoneDigits, ?int $excludeLeadId = null): bool;

    public function existsByInstagramHandle(string $instagramHandle, ?int $excludeLeadId = null): bool;

    /**
     * $email is the normalized (lowercase) address.
     */
    public function existsByEmail(string $email, ?int $excludeLeadId = null): bool;

    public function create(
        CreateTherapistLeadData $data,
        TherapistLeadContactData $contact,
        ?DateTimeInterface $lastContactedAt,
    ): TherapistLead;

    /**
     * $lastContactedAt null keeps the current value.
     */
    public function update(
        TherapistLead $lead,
        UpdateTherapistLeadData $data,
        TherapistLeadContactData $contact,
        ?DateTimeInterface $lastContactedAt,
    ): TherapistLead;

    /**
     * $lastContactedAt null keeps the current value.
     */
    public function updateStatus(TherapistLead $lead, TherapistLeadStatus $status, ?DateTimeInterface $lastContactedAt): TherapistLead;

    public function updateFollowUpDate(TherapistLead $lead, ?string $followUpDate): TherapistLead;

    /**
     * Saves a new lead from a valid import row with status Not contacted.
     */
    public function createImported(TherapistLeadImportRowData $row, string $importBatch): TherapistLead;

    /**
     * Writes only the given attributes that are currently null or blank on the lead.
     * Returns true when at least one attribute was written.
     *
     * @param  array<string, mixed>  $values
     */
    public function fillEmptyFields(TherapistLead $lead, array $values): bool;

    /**
     * @param  list<string>  $phoneDigits
     * @return Collection<string, TherapistLead> keyed by phone_digits
     */
    public function findByPhoneDigits(array $phoneDigits): Collection;

    /**
     * @param  list<string>  $instagramHandles
     * @return Collection<string, TherapistLead> keyed by instagram_handle
     */
    public function findByInstagramHandles(array $instagramHandles): Collection;

    /**
     * @param  list<string>  $emails  normalized (lowercase) addresses
     * @return Collection<string, TherapistLead> keyed by email
     */
    public function findByEmails(array $emails): Collection;

    /**
     * The users.phone_normalized keys among $comparableKeys that belong to a therapist account.
     *
     * @param  list<string>  $comparableKeys
     * @return list<string>
     */
    public function therapistPhoneKeysAmong(array $comparableKeys): array;

    /**
     * The addresses among $emails (normalized, lowercase) that belong to a therapist account,
     * compared case-insensitively. Returned lowercase.
     *
     * @param  list<string>  $emails
     * @return list<string>
     */
    public function therapistEmailsAmong(array $emails): array;

    /**
     * Sets the status on the given leads whose status differs, stamping last_contacted_at on them.
     * Returns the number of leads changed.
     *
     * @param  list<int>  $ids
     */
    public function bulkUpdateStatus(array $ids, TherapistLeadStatus $status, DateTimeInterface $contactedAt): int;

    /**
     * @param  list<int>  $ids
     */
    public function bulkUpdateFollowUpDate(array $ids, ?string $followUpDate): int;

    /**
     * @param  list<int>  $ids
     */
    public function deleteMany(array $ids): int;

    public function delete(int $id): bool;

    /**
     * Summary counts over all leads in one query; list filters do not apply.
     */
    public function stats(): TherapistLeadStatsData;

    /**
     * @return list<string>
     */
    public function regionOptions(): array;

    /**
     * Newest first.
     *
     * @return list<string>
     */
    public function importBatchOptions(): array;

    public function linkConvertedUserByPhone(string $internationalDigits, string $nationalDigits, int $userId): int;

    /**
     * @return Collection<int, object{lead_id: int, user_id: int}>
     */
    public function matchableUnlinkedLeads(): Collection;

    public function linkLead(int $leadId, int $userId): bool;
}
