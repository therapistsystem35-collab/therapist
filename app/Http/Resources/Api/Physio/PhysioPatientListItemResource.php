<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\Support\TherapistPortalStatusResolver;
use App\Domains\Patients\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Patient
 */
final class PhysioPatientListItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Patient $patient */
        $patient = $this->resource;
        $user = $patient->user;
        $portal = app(TherapistPortalStatusResolver::class)->resolveForPatientUser($user);

        return [
            'id' => EncryptedId::encode((int) $patient->id),
            'name' => $patient->fullName(),
            'phone' => $user?->phone,
            'email' => $user?->email,
            'portal_status' => $portal->value,
            'portal_label' => $portal->label(),
            'has_open_case' => (bool) ($patient->has_open_case ?? false),
            'is_pinned' => (bool) ($patient->is_pinned ?? false),
            'next_appointment_at' => $patient->next_appointment_at,
        ];
    }
}
