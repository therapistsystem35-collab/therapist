<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Services;

use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportDuplicateData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportPreviewData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportRowData;
use App\Domains\PublicIntake\TherapistLeads\Interface\Repositories\ITherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Interface\Services\ITherapistLeadImportService;
use App\Domains\PublicIntake\TherapistLeads\Interface\Support\ITherapistLeadImportReader;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadImportBatch;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadPhone;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadRowNormalizer;

/**
 * Builds the import preview. Rows are checked in file order:
 * invalid -> phone or email of an existing therapist account -> phone already a lead ->
 * Instagram already a lead -> email already a lead -> phone, Instagram or email of an earlier
 * row in the file -> new.
 * external_id is never used for matching. Lookups run in bulk: one query per key type.
 */
final class TherapistLeadImportService implements ITherapistLeadImportService
{
    public function __construct(
        private readonly ITherapistLeadImportReader $reader,
        private readonly TherapistLeadRowNormalizer $normalizer,
        private readonly ITherapistLeadRepository $repository,
        private readonly TherapistLeadPhone $leadPhone,
    ) {}

    public function preview(string $path, string $originalFileName): TherapistLeadImportPreviewData
    {
        $rows = array_map(
            fn ($raw): TherapistLeadImportRowData => $this->normalizer->normalize($raw),
            $this->reader->read($path),
        );

        $valid = array_values(array_filter($rows, static fn (TherapistLeadImportRowData $row): bool => $row->isValid()));
        $leadsByPhone = $this->repository->findByPhoneDigits(array_values(array_filter(array_map(
            static fn (TherapistLeadImportRowData $row): ?string => $row->phoneDigits,
            $valid,
        ))));
        $leadsByHandle = $this->repository->findByInstagramHandles(array_values(array_filter(array_map(
            static fn (TherapistLeadImportRowData $row): ?string => $row->instagramHandle,
            $valid,
        ))));
        $leadsByEmail = $this->repository->findByEmails(array_values(array_filter(array_map(
            static fn (TherapistLeadImportRowData $row): ?string => $row->email,
            $valid,
        ))));

        $comparableByRow = [];

        foreach ($valid as $row) {
            if ($row->phone !== null) {
                $comparable = $this->leadPhone->comparable($row->phone);

                if ($comparable !== '') {
                    $comparableByRow[$row->rowNumber] = $comparable;
                }
            }
        }

        $therapistKeys = array_flip($this->repository->therapistPhoneKeysAmong(array_values(array_unique($comparableByRow))));
        $therapistEmails = array_flip($this->repository->therapistEmailsAmong(array_values(array_unique(array_filter(array_map(
            static fn (TherapistLeadImportRowData $row): ?string => $row->email,
            $valid,
        ))))));

        $new = [];
        $duplicates = [];
        $alreadyTherapist = [];
        $invalid = [];
        $seenPhones = [];
        $seenHandles = [];
        $seenEmails = [];

        foreach ($rows as $row) {
            if (! $row->isValid()) {
                $invalid[] = $row;

                continue;
            }

            $comparable = $comparableByRow[$row->rowNumber] ?? null;

            if (($comparable !== null && isset($therapistKeys[$comparable])) || ($row->email !== null && isset($therapistEmails[$row->email]))) {
                $alreadyTherapist[] = $row;
            } elseif ($row->phoneDigits !== null && $leadsByPhone->has($row->phoneDigits)) {
                $duplicates[] = new TherapistLeadImportDuplicateData(
                    $row,
                    TherapistLeadImportDuplicateData::REASON_PHONE,
                    (int) $leadsByPhone->get($row->phoneDigits)->id,
                );
            } elseif ($row->instagramHandle !== null && $leadsByHandle->has($row->instagramHandle)) {
                $duplicates[] = new TherapistLeadImportDuplicateData(
                    $row,
                    TherapistLeadImportDuplicateData::REASON_INSTAGRAM,
                    (int) $leadsByHandle->get($row->instagramHandle)->id,
                );
            } elseif ($row->email !== null && $leadsByEmail->has($row->email)) {
                $duplicates[] = new TherapistLeadImportDuplicateData(
                    $row,
                    TherapistLeadImportDuplicateData::REASON_EMAIL,
                    (int) $leadsByEmail->get($row->email)->id,
                );
            } elseif ($row->phoneDigits !== null && isset($seenPhones[$row->phoneDigits])) {
                $duplicates[] = TherapistLeadImportDuplicateData::ofEarlierRow($row, $seenPhones[$row->phoneDigits]);
            } elseif ($row->instagramHandle !== null && isset($seenHandles[$row->instagramHandle])) {
                $duplicates[] = TherapistLeadImportDuplicateData::ofEarlierRow($row, $seenHandles[$row->instagramHandle]);
            } elseif ($row->email !== null && isset($seenEmails[$row->email])) {
                $duplicates[] = TherapistLeadImportDuplicateData::ofEarlierRow($row, $seenEmails[$row->email]);
            } else {
                $new[] = $row;
            }

            if ($row->phoneDigits !== null) {
                $seenPhones[$row->phoneDigits] ??= $row->rowNumber;
            }

            if ($row->instagramHandle !== null) {
                $seenHandles[$row->instagramHandle] ??= $row->rowNumber;
            }

            if ($row->email !== null) {
                $seenEmails[$row->email] ??= $row->rowNumber;
            }
        }

        return new TherapistLeadImportPreviewData(
            fileName: basename(str_replace('\\', '/', $originalFileName)),
            batch: TherapistLeadImportBatch::fromFileName($originalFileName),
            new: $new,
            duplicates: $duplicates,
            alreadyTherapist: $alreadyTherapist,
            invalid: $invalid,
        );
    }
}
