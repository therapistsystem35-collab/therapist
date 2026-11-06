<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Patients;

use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\DTO\PatientPortalActivationContextData;
use App\Domains\PatientPortal\Enums\PortalAccessBadge;
use App\Domains\Patients\Enums\BloodType;
use App\Domains\Patients\Enums\NationalityPreset;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The admin patient detail page: identity (decrypted by the User casts), the owning therapist,
 * portal activation, guardian links and the identity form values.
 */
final class AdminPatientDetailResource extends JsonResource
{
    /**
     * @param  Collection<int, GuardianPatient>  $guardians
     */
    public function __construct(
        private readonly Patient $record,
        private readonly User $user,
        private readonly PortalAccessBadge $badge,
        private readonly ?PatientPortalActivationContextData $activation,
        private readonly Collection $guardians,
    ) {
        parent::__construct($record);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $this->user;
        $phones = app(PhoneDisplayFormatter::class);
        $therapist = $this->record->therapist;
        $profile = $therapist?->therapistProfile;
        $context = $this->activation;

        return [
            'id' => EncryptedId::encode((int) $this->record->id),
            'name' => trim(($user->first_name ?? '').' '.($user->last_name ?? '')) ?: '—',
            'initials' => $user->initials() !== '' ? $user->initials() : '—',
            'file_no' => $this->record->file_no ?? '—',
            'is_active' => (bool) $user->is_active,
            'date_of_birth' => $user->date_of_birth?->format('M d, Y'),
            'age' => $user->date_of_birth?->age,
            'gender' => match (strtolower((string) ($user->gender ?? ''))) {
                'male' => 'Male',
                'female' => 'Female',
                default => $user->gender ?: '—',
            },
            'phone_display' => $phones->format($user->phone, '—'),
            'email' => $user->email,
            'nationality' => NationalityPreset::displayFor($user->nationality) ?? '—',
            'blood_type' => $user->blood_type ?: '—',
            'address' => $user->address ?: '—',
            'created_on' => $this->record->created_at?->format('M d, Y'),
            'last_login_at' => $user->last_login_at?->format('M j, Y · g:i A') ?? '—',
            'discipline' => $profile?->type?->value,
            'therapist' => $therapist === null ? null : [
                'id' => $profile !== null ? EncryptedId::encode((int) $profile->id) : null,
                'name' => trim(($therapist->first_name ?? '').' '.($therapist->last_name ?? '')),
            ],
            'portal' => [
                'badge' => $this->badge->value,
                'can_send' => $context !== null && $context->showSection && trim($context->phone) !== '',
                'phone' => $context?->phone ?? '',
            ],
            'edit' => [
                'first_name' => (string) ($user->first_name ?? ''),
                'last_name' => (string) ($user->last_name ?? ''),
                'middle_name' => (string) ($user->middle_name ?? ''),
                'date_of_birth' => $user->date_of_birth?->format('Y-m-d') ?? '',
                'gender' => strtolower((string) ($user->gender ?? '')),
                'email' => (string) ($user->email ?? ''),
                'phone' => (string) ($user->phone ?? ''),
                'nationality' => (string) ($user->nationality ?? ''),
                'blood_type' => (string) ($user->blood_type ?? ''),
                'address' => (string) ($user->address ?? ''),
            ],
            'guardians' => $this->guardians->map(static function (GuardianPatient $link) use ($phones): array {
                $guardian = $link->guardianUser;

                return [
                    'id' => EncryptedId::encode((int) $link->id),
                    'name' => trim((string) ($guardian?->first_name ?? '').' '.(string) ($guardian?->last_name ?? '')),
                    'phone_display' => $phones->format($guardian?->phone, '—'),
                    'relationship' => (string) $link->relationship,
                    'edit' => [
                        'first_name' => (string) ($guardian?->first_name ?? ''),
                        'last_name' => (string) ($guardian?->last_name ?? ''),
                        'phone' => (string) ($guardian?->phone ?? ''),
                        'relationship' => (string) $link->relationship,
                    ],
                ];
            })->values()->all(),
            'phone_countries' => PhoneCountryHelper::options(),
            'blood_types' => BloodType::values(),
        ];
    }
}
