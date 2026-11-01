<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Enums\BloodType;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\NationalityHelper;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use Illuminate\Database\Eloquent\Collection;

/**
 * GET /api/patient/profile body. Ids are EncryptedId. Lookups come from the same helpers as the Blade selects.
 */
final class PatientProfilePayload
{
    /**
     * @param  Collection<int, Patient>  $visible
     * @return array<string, mixed>
     */
    public static function make(User $viewer, Collection $visible, ?Patient $selected, ?GuardianPatient $guardianLink): array
    {
        $visible->loadMissing('user');

        $targets = $visible
            ->groupBy(static fn (Patient $patient): int => (int) $patient->user_id)
            ->map(static function ($group): Patient {
                /** @var Patient $patient */
                $patient = $group->first();

                return $patient;
            })
            ->values();

        $targetUser = $selected?->user;
        $isGuardian = $targetUser !== null && (int) $targetUser->id !== (int) $viewer->id;
        $guardedName = self::displayName($targetUser);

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
            'selectedPatientId' => $selected !== null ? EncryptedId::encode((int) $selected->id) : null,
            'selectedUserId' => $targetUser !== null ? EncryptedId::encode((int) $targetUser->id) : null,
            'form' => self::form($targetUser),
            'isGuardian' => $isGuardian,
            'guardedName' => $isGuardian ? $guardedName : null,
            'showPassword' => ! $isGuardian && $targetUser !== null,
            'guardianLink' => $guardianLink !== null,
            'canEndGuardianAccess' => self::canEndGuardianAccess($isGuardian, $guardianLink, (string) ($targetUser?->phone ?? '')),
            'remindersEnabled' => (bool) ($selected?->appointment_reminders_enabled ?? true),
            'theme' => self::theme($viewer),
            'actorPhone' => trim((string) ($viewer->phone ?? '')),
            'phoneCountries' => PhoneCountryHelper::options(),
            'nationalities' => NationalityHelper::options(),
            'bloodTypes' => BloodType::values(),
        ];
    }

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

    private static function theme(User $viewer): string
    {
        $theme = strtolower(trim((string) ($viewer->patient?->panel_theme ?? 'colored')));

        return in_array($theme, ['colored', 'white', 'dark'], true) ? $theme : 'colored';
    }
}
