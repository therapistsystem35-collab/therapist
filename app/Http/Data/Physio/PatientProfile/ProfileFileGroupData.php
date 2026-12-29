<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientProfile;

use App\Core\Support\EncryptedId;
use Spatie\LaravelData\Data;

/** GET /api/physio/patients/{patient}/documents: one group. `key` is `general` or the encrypted case id. */
final class ProfileFileGroupData extends Data
{
    /**
     * @param  list<ProfileFileData>  $files
     */
    public function __construct(
        public string $key,
        public string $title,
        /** A closed case's group starts folded. */
        public bool $open,
        public array $files,
    ) {}

    /** @param  array<string, mixed>  $group  a group of PatientDocumentsService::forPatient() */
    public static function forGroup(array $group): self
    {
        $caseId = isset($group['case_id']) ? EncryptedId::encode((int) $group['case_id']) : null;

        return new self(
            key: ($group['kind'] ?? '') === 'general' ? 'general' : (string) $caseId,
            title: (string) ($group['title'] ?? ''),
            open: (bool) ($group['open'] ?? true),
            files: array_values(array_map(ProfileFileData::forFile(...), $group['files'] ?? [])),
        );
    }
}
