<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\PatientProfile;

use App\Core\Support\EncryptedId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One group of the patient's global documents: `general`, then one per case
 * (PatientGlobalDocumentTreePresenter::forPatient()).
 */
final class PatientDocumentGroupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $group */
        $group = $this->resource;
        $caseId = isset($group['case_id']) && $group['case_id'] !== null
            ? EncryptedId::encode((int) $group['case_id'])
            : null;

        return [
            'key' => ($group['kind'] ?? '') === 'general' ? 'general' : (string) $caseId,
            'title' => (string) ($group['title'] ?? ''),
            'open' => (bool) ($group['open'] ?? true),
            'files' => array_map(static fn (array $file): array => [
                'id' => EncryptedId::encode((int) $file['id']),
                'kind' => (string) $file['kind'],
                'name' => (string) $file['name'],
                'category' => $file['category'],
                'size' => (string) $file['size'],
                'date' => (string) $file['date'],
                'can_delete' => (bool) $file['can_delete'],
            ], $group['files'] ?? []),
        ];
    }
}
