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
use App\Domains\Patients\Services\AccountBookingCodeService;
use App\Domains\Patients\Support\NationalityHelper;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Users\Enums\Gender;
use App\Domains\Users\Models\User;
use App\Http\Resources\Shared\Patients\PatientHeaderResource;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The admin patient detail page: identity, the owning therapist,
 * portal activation, guardian links and the identity form values.
 */
final class AdminPatientDetailResource extends JsonResource
{
    /** The Filament detail page prints dates as "Jan 05, 2026". */
    private const string DATE_FORMAT = 'M d, Y';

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
        $headerName = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));
        $createdBy = trim(($therapist?->first_name ?? '').' '.($therapist?->last_name ?? ''));

        return [
            'id' => EncryptedId::encode((int) $this->record->id),
            ...(new PatientHeaderResource($user))->resolve($request),
            // The Filament header shows first + last; the identity list shows the full name with the middle one.
            'full_name' => $user->fullName() !== '' ? $user->fullName() : '—',
            'name' => $headerName !== '' ? $headerName : '—',
            'age' => $user->date_of_birth !== null ? $user->date_of_birth->age.' years' : null,
            'file_no' => $this->record->file_no ?? '—',
            'is_active' => (bool) $user->is_active,
            'has_password' => filled($user->password),
            'date_of_birth' => $user->date_of_birth?->format(self::DATE_FORMAT),
            'phone_display' => $phones->format($user->phone, '—'),
            'email' => $user->email,
            'nationality' => NationalityPreset::displayFor($user->nationality) ?? '—',
            'blood_type' => $user->blood_type ?: '—',
            'address' => $user->address ?: '—',
            'created_on' => $this->record->created_at?->format(self::DATE_FORMAT),
            'account' => [
                'account_type' => 'Patient',
                'created_by' => $createdBy !== '' ? $createdBy : null,
            ],
            'last_login_at' => $user->last_login_at?->format('M j, Y · g:i A') ?? '—',
            'discipline' => $profile?->type?->value,
            'therapist' => $therapist === null ? null : [
                'id' => $profile !== null ? EncryptedId::encode((int) $profile->id) : null,
                'name' => trim(($therapist->first_name ?? '').' '.($therapist->last_name ?? '')),
            ],
            'therapists' => $user->patients->map(static function (Patient $link): array {
                $therapistUser = $link->therapist;
                $therapistProfile = $therapistUser?->therapistProfile;
                $name = trim(($therapistUser?->first_name ?? '').' '.($therapistUser?->last_name ?? ''));

                return [
                    'id' => $therapistProfile !== null ? EncryptedId::encode((int) $therapistProfile->id) : null,
                    'name' => $name,
                    'type' => $therapistProfile?->type?->value,
                    'plan' => $therapistUser?->subscriptions?->first()?->plan?->name,
                    'file_no' => $link->file_no ?? '—',
                    'first_visit' => $link->first_visit_date?->format(self::DATE_FORMAT),
                ];
            })->values()->all(),
            // The account's booking code (one for all therapists). Admin and the patient only, never a therapist.
            'booking_code' => [
                'value' => $user->isPatient() ? $user->booking_code_encrypted : null,
                'can_regenerate' => app(AccountBookingCodeService::class)->isActivated($user),
            ],
            'portal' => [
                'badge' => $this->badge->value,
                'can_send' => $context !== null && $context->showSection,
                'phone' => $context?->phone ?? '',
                'recipient_label' => $context?->recipientLabel ?? '',
                'uses_guardian_phone' => (bool) $context?->usesGuardianPhone,
                'has_prior_send' => (bool) $context?->hasPriorSend,
                'last_sent' => $context?->lastSentAtIso !== null ? Carbon::parse($context->lastSentAtIso)->diffForHumans() : null,
                'guardian' => $context?->guardianName !== null && $context->guardianName !== '' ? [
                    'name' => $context->guardianName,
                    'relationship' => $context->guardianRelationship,
                    'phone_display' => $context->guardianPhone !== null && $context->guardianPhone !== '' ? $phones->format($context->guardianPhone, '—') : null,
                ] : null,
            ],
            'edit' => [
                'first_name' => (string) ($user->first_name ?? ''),
                'last_name' => (string) ($user->last_name ?? ''),
                'middle_name' => (string) ($user->middle_name ?? ''),
                'date_of_birth' => $user->date_of_birth?->format('Y-m-d') ?? '',
                'gender' => Gender::tryFromLoose($user->gender)?->value ?? '',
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
                    'phone_display' => $guardian?->phone !== null && $guardian->phone !== '' ? $phones->format($guardian->phone, '—') : null,
                    'email' => $guardian?->email,
                    'relationship' => (string) $link->relationship,
                    'active_patient_count' => $guardian !== null ? $guardian->dependentLinks()->active()->count() : 0,
                    'has_claimed_account' => $guardian?->hasClaimedAccount() ?? false,
                    'edit' => [
                        'first_name' => (string) ($guardian?->first_name ?? ''),
                        'last_name' => (string) ($guardian?->last_name ?? ''),
                        'phone' => (string) ($guardian?->phone ?? ''),
                        'relationship' => (string) $link->relationship,
                    ],
                ];
            })->values()->all(),
            'guardians_need_phone' => $this->guardians->isNotEmpty()
                && trim((string) $user->phone) === ''
                && $this->guardians->every(static fn (GuardianPatient $link): bool => trim((string) ($link->guardianUser?->phone ?? '')) === ''),
            'phone_countries' => PhoneCountryHelper::options(),
            'nationalities' => NationalityHelper::options(),
            'blood_types' => BloodType::values(),
        ];
    }
}
