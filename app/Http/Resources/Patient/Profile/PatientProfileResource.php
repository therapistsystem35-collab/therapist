<?php

declare(strict_types=1);

namespace App\Http\Resources\Patient\Profile;

use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\Support\PatientPanelTheme;
use App\Domains\Patients\Enums\BloodType;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\NationalityHelper;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The patient profile page: whose profile (own or a ward's), its form, the guardian access state and the
 * select lookups. Ids are EncryptedId. `formPhone` replaces the phone shown in the form (a save waiting
 * for the phone transfer keeps the submitted number).
 *
 * @property Collection<int, Patient> $resource
 */
final class PatientProfileResource extends JsonResource
{
    /**
     * @param  Collection<int, Patient>  $visible
     */
    public function __construct(
        Collection $visible,
        private readonly User $viewer,
        private readonly ?Patient $selected,
        private readonly ?GuardianPatient $guardianLink,
        private readonly ?string $formPhone = null,
    ) {
        parent::__construct($visible);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $visible = $this->resource;
        $visible->loadMissing('user');
        $viewer = $this->viewer;

        $targets = $visible
            ->groupBy(static fn (Patient $patient): int => (int) $patient->user_id)
            ->map(static fn ($group): Patient => $group->first())
            ->values();

        $targetUser = $this->selected?->user;
        $isGuardian = $targetUser !== null && (int) $targetUser->id !== (int) $viewer->id;
        $form = self::form($targetUser);

        if ($this->formPhone !== null) {
            $form['phone'] = $this->formPhone;
        }

        return [
            'identities' => $targets->map(static function (Patient $patient) use ($viewer): array {
                $user = $patient->user;
                $name = self::displayName($user);

                return [
                    'patientId' => EncryptedId::encode((int) $patient->id),
                    'userId' => EncryptedId::encode((int) $patient->user_id),
                    'name' => $name !== null ? $name : 'Patient',
                    'initials' => $user?->initials() ?? '?',
                    'isSelf' => (int) $patient->user_id === (int) $viewer->id,
                ];
            })->all(),
            'selectedPatientId' => $this->selected !== null ? EncryptedId::encode((int) $this->selected->id) : null,
            'selectedUserId' => $targetUser !== null ? EncryptedId::encode((int) $targetUser->id) : null,
            'form' => $form,
            'isGuardian' => $isGuardian,
            'guardedName' => $isGuardian ? self::displayName($targetUser) : null,
            'showPassword' => ! $isGuardian && $targetUser !== null,
            'guardianLink' => $this->guardianLink !== null,
            'canEndGuardianAccess' => self::canEndGuardianAccess($isGuardian, $this->guardianLink, (string) ($targetUser?->phone ?? '')),
            'remindersEnabled' => (bool) ($this->selected?->appointment_reminders_enabled ?? true),
            'theme' => PatientPanelTheme::preference(strtolower(trim((string) ($viewer->patient?->panel_theme ?? 'colored')))),
            'actorPhone' => trim((string) ($viewer->phone ?? '')),
            'phoneCountries' => PhoneCountryHelper::options(),
            'nationalities' => NationalityHelper::options(),
            'bloodTypes' => BloodType::values(),
        ];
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

    /**
     * @return array<string, mixed>
     */
    private static function form(?User $user): array
    {
        if ($user === null) {
            return [
                'firstName' => '',
                'lastName' => '',
                'middleName' => '',
                'dateOfBirth' => '',
                'gender' => '',
                'phone' => '',
                'email' => '',
                'nationality' => null,
                'bloodType' => '',
                'address' => '',
            ];
        }

        $gender = strtolower((string) ($user->gender ?? ''));

        return [
            'firstName' => (string) ($user->first_name ?? ''),
            'lastName' => (string) ($user->last_name ?? ''),
            'middleName' => (string) ($user->middle_name ?? ''),
            'dateOfBirth' => $user->date_of_birth?->format('Y-m-d') ?? '',
            'gender' => in_array($gender, ['male', 'female'], true) ? $gender : '',
            'phone' => (string) ($user->phone ?? ''),
            'email' => (string) ($user->email ?? ''),
            'nationality' => self::nationality($user->nationality),
            'bloodType' => (string) ($user->blood_type ?? ''),
            'address' => (string) ($user->address ?? ''),
        ];
    }

    private static function nationality(?string $value): ?string
    {
        $nat = NationalityHelper::normalizeForStorage($value);

        if ($nat === null || $nat === '' || ! NationalityHelper::isValid($nat)) {
            return null;
        }

        return $nat;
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
