<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Leads;

use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportDuplicateData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportPreviewData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportRowData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Step one of the lead import: what confirming the file would do. The counts cover every row; each list is
 * cut to therapist_leads.import.preview_list_limit. `token` names the file kept on the server for step two.
 */
final class TherapistLeadImportPreviewResource extends JsonResource
{
    public function __construct(
        private readonly TherapistLeadImportPreviewData $preview,
        private readonly string $token,
    ) {
        parent::__construct($preview);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $preview = $this->preview;
        $limit = max(1, (int) config('therapist_leads.import.preview_list_limit', 50));

        $warnings = array_values(array_filter(
            $preview->new,
            static fn (TherapistLeadImportRowData $row): bool => $row->warnings !== [],
        ));

        return [
            'token' => $this->token,
            'file_name' => $preview->fileName,
            'batch' => $preview->batch,
            'counts' => $preview->counts(),
            'list_limit' => $limit,
            'warning_count' => count($warnings),
            'warnings' => array_map(self::row(...), array_slice($warnings, 0, $limit)),
            'new' => array_map(self::row(...), array_slice($preview->new, 0, $limit)),
            'duplicates' => array_map(
                static fn (TherapistLeadImportDuplicateData $duplicate): array => [
                    ...self::row($duplicate->row),
                    'reason' => $duplicate->reason,
                ],
                array_slice($preview->duplicates, 0, $limit),
            ),
            'already_therapist' => array_map(self::row(...), array_slice($preview->alreadyTherapist, 0, $limit)),
            'invalid' => array_map(
                static fn (TherapistLeadImportRowData $row): array => [
                    ...self::row($row),
                    'reason' => $row->invalidReason,
                ],
                array_slice($preview->invalid, 0, $limit),
            ),
        ];
    }

    /**
     * @return array{row: int, name: string, phone: string, instagram_handle: string, email: string, city: string, warnings: list<string>}
     */
    private static function row(TherapistLeadImportRowData $row): array
    {
        return [
            'row' => $row->rowNumber,
            'name' => (string) ($row->name ?? ''),
            'phone' => (string) ($row->phone ?? ''),
            'instagram_handle' => (string) ($row->instagramHandle ?? ''),
            'email' => (string) ($row->email ?? ''),
            'city' => (string) ($row->city ?? ''),
            'warnings' => $row->warnings,
        ];
    }
}
