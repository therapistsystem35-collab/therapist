<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportDuplicateData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportPreviewData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportResultData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportRowData;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\TherapistLeadImportException;
use App\Domains\PublicIntake\TherapistLeads\Interface\Repositories\ITherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Interface\Services\ITherapistLeadImportService;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadAudit;
use Illuminate\Support\Facades\DB;

/**
 * Confirmed import. Re-reads and re-checks the uploaded file on the server (the client's
 * preview is never trusted), then, in one transaction:
 * - creates the new rows with status Not contacted and the file's batch label;
 * - for rows that match an existing lead, fills only that lead's empty fields (city, region,
 *   type, website, followers, found date, source, and phone, Instagram or email when free). Status,
 *   notes, follow-up date and last contacted are never touched;
 * - skips rows that repeat an earlier row, rows of existing therapists, and invalid rows.
 * Records the import in System Activity.
 */
final class ImportTherapistLeadsAction
{
    public function __construct(
        private readonly ITherapistLeadImportService $importService,
        private readonly ITherapistLeadRepository $repository,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @throws TherapistLeadImportException
     */
    public function execute(TherapistLeadImportData $data): TherapistLeadImportResultData
    {
        return DB::transaction(function () use ($data): TherapistLeadImportResultData {
            $preview = $this->importService->preview($data->path, $data->originalFileName);

            foreach ($preview->new as $row) {
                $this->repository->createImported($row, $preview->batch);
            }

            $filled = $this->fillExistingLeads($preview);

            $result = new TherapistLeadImportResultData(
                fileName: $preview->fileName,
                batch: $preview->batch,
                created: count($preview->new),
                filled: $filled,
                skippedDuplicates: count($preview->duplicates),
                skippedAlreadyTherapist: count($preview->alreadyTherapist),
                invalid: count($preview->invalid),
            );

            $this->auditLogService->log(
                TherapistLeadAudit::IMPORTED,
                null,
                $data->actorId,
                [],
                [
                    'file' => $result->fileName,
                    'batch' => $result->batch,
                    'counts' => $result->counts(),
                ],
                TherapistLeadAudit::ENTITY_TYPE,
                null,
            );

            return $result;
        });
    }

    /**
     * @return int number of existing leads that got at least one field filled
     */
    private function fillExistingLeads(TherapistLeadImportPreviewData $preview): int
    {
        $matches = array_values(array_filter(
            $preview->duplicates,
            static fn (TherapistLeadImportDuplicateData $duplicate): bool => $duplicate->existingLeadId !== null,
        ));

        if ($matches === []) {
            return 0;
        }

        $leads = $this->repository
            ->findMany(array_values(array_unique(array_map(
                static fn (TherapistLeadImportDuplicateData $duplicate): int => (int) $duplicate->existingLeadId,
                $matches,
            ))))
            ->keyBy('id');

        $rows = array_map(static fn (TherapistLeadImportDuplicateData $duplicate): TherapistLeadImportRowData => $duplicate->row, $matches);
        $takenPhones = $this->repository->findByPhoneDigits(array_values(array_filter(array_map(
            static fn (TherapistLeadImportRowData $row): ?string => $row->phoneDigits,
            $rows,
        ))))->map(static fn (TherapistLead $lead): int => (int) $lead->id)->all();
        $takenHandles = $this->repository->findByInstagramHandles(array_values(array_filter(array_map(
            static fn (TherapistLeadImportRowData $row): ?string => $row->instagramHandle,
            $rows,
        ))))->map(static fn (TherapistLead $lead): int => (int) $lead->id)->all();
        $takenEmails = $this->repository->findByEmails(array_values(array_filter(array_map(
            static fn (TherapistLeadImportRowData $row): ?string => $row->email,
            $rows,
        ))))->map(static fn (TherapistLead $lead): int => (int) $lead->id)->all();

        foreach ($preview->new as $row) {
            if ($row->phoneDigits !== null) {
                $takenPhones[$row->phoneDigits] ??= 0;
            }

            if ($row->instagramHandle !== null) {
                $takenHandles[$row->instagramHandle] ??= 0;
            }

            if ($row->email !== null) {
                $takenEmails[$row->email] ??= 0;
            }
        }

        $filledIds = [];

        foreach ($matches as $match) {
            $lead = $leads->get((int) $match->existingLeadId);

            if (! $lead instanceof TherapistLead) {
                continue;
            }

            $row = $match->row;
            $values = [
                'city' => $row->city,
                'region' => $row->region,
                'type' => $row->type?->value,
                'website' => $row->website,
                'followers' => $row->followers,
                'found_at' => $row->foundAt,
                'source' => $row->source?->value,
            ];

            if ($row->phoneDigits !== null && $lead->phone_digits === null && ! isset($takenPhones[$row->phoneDigits])) {
                $values['phone'] = $row->phone;
                $values['phone_digits'] = $row->phoneDigits;
            }

            if ($row->instagramHandle !== null && $lead->instagram_handle === null && ! isset($takenHandles[$row->instagramHandle])) {
                $values['instagram_handle'] = $row->instagramHandle;
            }

            if ($row->email !== null && $lead->email === null && ! isset($takenEmails[$row->email])) {
                $values['email'] = $row->email;
            }

            if ($this->repository->fillEmptyFields($lead, $values)) {
                $filledIds[(int) $lead->id] = true;

                if (isset($values['phone_digits'])) {
                    $takenPhones[(string) $values['phone_digits']] = (int) $lead->id;
                }

                if (isset($values['instagram_handle'])) {
                    $takenHandles[(string) $values['instagram_handle']] = (int) $lead->id;
                }

                if (isset($values['email'])) {
                    $takenEmails[(string) $values['email']] = (int) $lead->id;
                }
            }
        }

        return count($filledIds);
    }
}
