<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Support\BookingSupport;
use App\Domains\PatientPortal\Support\PatientPanelTheme;
use App\Domains\Patients\Enums\BloodType;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Http\Data\Shared\NationalityData;
use App\Http\Data\Shared\PhoneCountryData;
use App\Http\Resources\Patient\PortalKey;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Spatie\LaravelData\Data;

/** GET /api/patient/profile: the profile of the viewer or a ward, and every person the viewer may open. */
final class PatientProfileViewData extends Data
{
    /**
     * @param  list<ProfileIdentityData>  $identities
     * @param  list<PhoneCountryData>  $phoneCountries
     * @param  list<NationalityData>  $nationalities
     * @param  list<string>  $bloodTypes
     */
    public function __construct(
        public string $ownerName,
        public ?string $personKey,
        public array $identities,
        public ?string $selectedPatientId,
        public ?string $selectedUserId,
        public ProfileFormData $form,
        public bool $isGuardian,
        public ?string $guardedName,
        public bool $showPassword,
        public bool $guardianLink,
        public bool $canEndGuardianAccess,
        public bool $remindersEnabled,
        /** system, light, dark or colored */
        public string $theme,
        public string $actorPhone,
        public array $phoneCountries,
        public array $nationalities,
        public array $bloodTypes,
        /** The viewer's own booking code (never a ward's); null until the account is activated. */
        public ?string $bookingCode,
        public SupportContactsData $support,
    ) {}

    /**
     * @param  Collection<int, Patient>  $visible
     */
    public static function forViewer(Collection $visible, User $viewer, ?Patient $selected, ?GuardianPatient $guardianLink, Request $request, ?string $formPhone = null): self
    {
        $visible->loadMissing('user');
        $targets = $visible
            ->groupBy(static fn (Patient $patient): int => (int) $patient->user_id)
            ->map(static fn ($group): Patient => $group->first())
            ->values();
        $targetUser = $selected?->user;
        $isGuardian = $targetUser !== null && (int) $targetUser->id !== (int) $viewer->id;

        return new self(
            ownerName: $viewer->fullName(),
            personKey: $targetUser ? PortalKey::make($request, 'person', (int) $targetUser->id) : null,
            identities: $targets->map(static fn (Patient $patient): ProfileIdentityData => new ProfileIdentityData(
                patientId: EncryptedId::encode((int) $patient->id),
                userId: EncryptedId::encode((int) $patient->user_id),
                name: self::displayName($patient->user),
                initials: $patient->user?->initials() ?? '?',
                personKey: PortalKey::make($request, 'person', (int) $patient->user_id),
                selected: (int) $patient->user_id === (int) $targetUser?->id,
                isSelf: (int) $patient->user_id === (int) $viewer->id,
            ))->all(),
            selectedPatientId: $selected !== null ? EncryptedId::encode((int) $selected->id) : null,
            selectedUserId: $targetUser !== null ? EncryptedId::encode((int) $targetUser->id) : null,
            form: ProfileFormData::forUser($targetUser, $formPhone),
            isGuardian: $isGuardian,
            guardedName: $isGuardian ? self::displayName($targetUser) : null,
            showPassword: ! $isGuardian && $targetUser !== null,
            guardianLink: $guardianLink !== null,
            canEndGuardianAccess: self::canEndGuardianAccess($isGuardian, $guardianLink, (string) ($targetUser->phone ?? '')),
            remindersEnabled: (bool) ($selected->appointment_reminders_enabled ?? true),
            theme: PatientPanelTheme::preference(strtolower(trim((string) ($viewer->patient->panel_theme ?? 'colored')))),
            actorPhone: trim((string) ($viewer->phone ?? '')),
            phoneCountries: PhoneCountryData::options(),
            nationalities: NationalityData::options(),
            bloodTypes: BloodType::values(),
            // The viewer's own account code, whoever's profile is open (a ward has none of its own).
            bookingCode: $viewer->isPatient() ? $viewer->booking_code_encrypted : null,
            support: new SupportContactsData(BookingSupport::whatsapp(), BookingSupport::email()),
        );
    }

    /** A guardian may hand the login over only to a complete Lebanese patient phone. */
    public static function canEndGuardianAccess(bool $isGuardian, ?GuardianPatient $link, string $phone): bool
    {
        if (! $isGuardian || $link === null) {
            return false;
        }

        $normalized = app(PhoneE164Normalizer::class)->formatOrBlank($phone);

        return $normalized !== null && preg_match('/^\+961[0-9]{6,10}$/', $normalized) === 1;
    }

    private static function displayName(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        $name = trim(collect([$user->first_name, $user->last_name])->filter()->implode(' '));

        return $name !== '' ? $name : null;
    }
}
