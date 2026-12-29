<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Patients;

use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\DTO\PatientPortalActivationContextData;
use App\Domains\PatientPortal\Enums\PortalAccessBadge;
use App\Domains\Patients\Enums\BloodType;
use App\Domains\Patients\Enums\NationalityPreset;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\AccountBookingCodeService;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Users\Enums\Gender;
use App\Domains\Users\Models\User;
use App\Http\Data\Shared\NationalityData;
use App\Http\Data\Shared\Patients\PatientHeader;
use App\Http\Data\Shared\PhoneCountryData;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/patients/{patient}: the admin patient page. Blanks shown as — are — in the answer. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AdminPatientDetailData extends Data
{
    private const string DATE_FORMAT = 'M d, Y';

    /**
     * @param  list<PatientTherapistLinkData>  $therapists
     * @param  list<PatientGuardianLinkData>  $guardians
     * @param  list<PhoneCountryData>  $phoneCountries
     * @param  list<NationalityData>  $nationalities
     * @param  list<string>  $bloodTypes
     */
    public function __construct(
        public string $id,
        /** First and last name. */
        public string $name,
        public string $initials,
        /** "34 years" */
        public ?string $age,
        public ?string $gender,
        /** With the middle name. */
        public string $fullName,
        public string $fileNo,
        public bool $isActive,
        public bool $hasPassword,
        public ?string $dateOfBirth,
        public string $phoneDisplay,
        public ?string $email,
        public string $nationality,
        public string $bloodType,
        public string $address,
        public ?string $createdOn,
        public PatientAccountData $account,
        public string $lastLoginAt,
        public ?string $discipline,
        public ?PatientOwnerData $therapist,
        public array $therapists,
        public BookingCodeData $bookingCode,
        public PatientPortalData $portal,
        public PatientEditData $edit,
        public array $guardians,
        /** No phone on the patient nor on any guardian: the activation has nowhere to go. */
        public bool $guardiansNeedPhone,
        public array $phoneCountries,
        public array $nationalities,
        public array $bloodTypes,
    ) {}

    /**
     * @param  Collection<int, GuardianPatient>  $guardians
     */
    public static function forPatient(Patient $record, User $user, PortalAccessBadge $badge, ?PatientPortalActivationContextData $activation, Collection $guardians): self
    {
        $phones = app(PhoneDisplayFormatter::class);
        $therapist = $record->therapist;
        $profile = $therapist?->therapistProfile;
        $headerName = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));
        $createdBy = trim(($therapist->first_name ?? '').' '.($therapist->last_name ?? ''));

        return new self(
            id: EncryptedId::encode((int) $record->id),
            name: $headerName !== '' ? $headerName : '—',
            initials: PatientHeader::initials($user),
            age: $user->date_of_birth !== null ? $user->date_of_birth->age.' years' : null,
            gender: PatientHeader::gender($user),
            fullName: $user->fullName() !== '' ? $user->fullName() : '—',
            fileNo: $record->file_no ?? '—',
            isActive: (bool) $user->is_active,
            hasPassword: filled($user->password),
            dateOfBirth: $user->date_of_birth?->format(self::DATE_FORMAT),
            phoneDisplay: $phones->format($user->phone, '—'),
            email: $user->email,
            nationality: NationalityPreset::displayFor($user->nationality) ?? '—',
            bloodType: $user->blood_type ?: '—',
            address: $user->address ?: '—',
            createdOn: $record->created_at?->format(self::DATE_FORMAT),
            account: new PatientAccountData('Patient', $createdBy !== '' ? $createdBy : null),
            lastLoginAt: $user->last_login_at?->format('M j, Y · g:i A') ?? '—',
            discipline: $profile?->type?->value,
            therapist: $therapist === null ? null : new PatientOwnerData(
                id: $profile !== null ? EncryptedId::encode((int) $profile->id) : null,
                name: trim(($therapist->first_name ?? '').' '.($therapist->last_name ?? '')),
            ),
            therapists: $user->patients->map(static function (Patient $link): PatientTherapistLinkData {
                $therapistUser = $link->therapist;
                $therapistProfile = $therapistUser?->therapistProfile;

                return new PatientTherapistLinkData(
                    id: $therapistProfile !== null ? EncryptedId::encode((int) $therapistProfile->id) : null,
                    name: trim(($therapistUser->first_name ?? '').' '.($therapistUser->last_name ?? '')),
                    type: $therapistProfile?->type?->value,
                    plan: $therapistUser?->subscriptions?->first()?->plan?->name,
                    fileNo: $link->file_no ?? '—',
                    firstVisit: $link->first_visit_date?->format(self::DATE_FORMAT),
                );
            })->values()->all(),
            bookingCode: new BookingCodeData(
                value: $user->isPatient() ? $user->booking_code_encrypted : null,
                canRegenerate: app(AccountBookingCodeService::class)->isActivated($user),
            ),
            portal: new PatientPortalData(
                badge: $badge->value,
                canSend: $activation !== null && $activation->showSection,
                phone: $activation->phone ?? '',
                recipientLabel: $activation->recipientLabel ?? '',
                usesGuardianPhone: (bool) $activation?->usesGuardianPhone,
                hasPriorSend: (bool) $activation?->hasPriorSend,
                lastSent: $activation?->lastSentAtIso !== null ? Carbon::parse($activation->lastSentAtIso)->diffForHumans() : null,
                guardian: $activation?->guardianName !== null && $activation->guardianName !== '' ? new PortalGuardianData(
                    name: $activation->guardianName,
                    relationship: $activation->guardianRelationship,
                    phoneDisplay: $activation->guardianPhone !== null && $activation->guardianPhone !== '' ? $phones->format($activation->guardianPhone, '—') : null,
                ) : null,
            ),
            edit: new PatientEditData(
                firstName: (string) ($user->first_name ?? ''),
                lastName: (string) ($user->last_name ?? ''),
                middleName: (string) ($user->middle_name ?? ''),
                dateOfBirth: $user->date_of_birth?->format('Y-m-d') ?? '',
                gender: Gender::tryFromLoose($user->gender)->value ?? '',
                email: (string) ($user->email ?? ''),
                phone: (string) ($user->phone ?? ''),
                nationality: (string) ($user->nationality ?? ''),
                bloodType: (string) ($user->blood_type ?? ''),
                address: (string) ($user->address ?? ''),
            ),
            guardians: $guardians->map(static function (GuardianPatient $link) use ($phones): PatientGuardianLinkData {
                $guardian = $link->guardianUser;

                return new PatientGuardianLinkData(
                    id: EncryptedId::encode((int) $link->id),
                    name: trim((string) ($guardian->first_name ?? '').' '.(string) ($guardian->last_name ?? '')),
                    phoneDisplay: $guardian?->phone !== null && $guardian->phone !== '' ? $phones->format($guardian->phone, '—') : null,
                    email: $guardian?->email,
                    relationship: (string) $link->relationship,
                    activePatientCount: $guardian !== null ? $guardian->dependentLinks()->active()->count() : 0,
                    hasClaimedAccount: $guardian?->hasClaimedAccount() ?? false,
                    edit: new GuardianEditData(
                        firstName: (string) ($guardian->first_name ?? ''),
                        lastName: (string) ($guardian->last_name ?? ''),
                        phone: (string) ($guardian->phone ?? ''),
                        relationship: (string) $link->relationship,
                    ),
                );
            })->values()->all(),
            guardiansNeedPhone: $guardians->isNotEmpty()
                && trim((string) $user->phone) === ''
                && $guardians->every(static fn (GuardianPatient $link): bool => trim((string) ($link->guardianUser->phone ?? '')) === ''),
            phoneCountries: PhoneCountryData::options(),
            nationalities: NationalityData::options(),
            bloodTypes: BloodType::values(),
        );
    }
}
