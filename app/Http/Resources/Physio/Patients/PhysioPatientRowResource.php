<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Patients;

use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\Enums\TherapistPortalStatus;
use App\Domains\PatientPortal\Support\TherapistPortalStatusResolver;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the physio patients list: name, contact, portal status, open case and pin.
 *
 * @mixin Patient
 */
final class PhysioPatientRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Patient $patient */
        $patient = $this->resource;
        $account = $patient->user;
        $parts = array_filter([
            $account?->first_name,
            ($account?->middle_name !== null && trim((string) $account->middle_name) !== '') ? $account->middle_name : null,
            $account?->last_name,
        ], static fn (mixed $part): bool => is_string($part) && trim($part) !== '');
        $first = trim((string) ($account?->first_name ?? ''));
        $last = trim((string) ($account?->last_name ?? ''));
        $initials = mb_strtoupper(mb_substr($first, 0, 1)).mb_strtoupper(mb_substr($last, 0, 1));
        $status = $account !== null
            ? app(TherapistPortalStatusResolver::class)->resolveForPatientUser($account)
            : TherapistPortalStatus::NotActivated;
        $email = trim((string) ($account?->email ?? ''));

        return [
            'id' => EncryptedId::encode((int) $patient->id),
            'name' => trim(implode(' ', $parts)),
            'initials' => $initials !== '' ? $initials : '?',
            'phone' => app(PhoneDisplayFormatter::class)->format($account?->phone),
            'email' => $email !== '' ? $email : null,
            'portal_label' => $status->label(),
            'portal_variant' => $status->badgeVariant(),
            'has_open_case' => (bool) ($patient->has_open_case ?? false),
            'is_pinned' => (bool) $patient->is_pinned,
        ];
    }
}
