<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Support\LevantineArabicDate;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Therapists\Devices\DTO\DeviceSessionData;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Presenters\TherapistProfilePresenter;
use App\Domains\Therapists\Support\LbpRate;
use App\Domains\Users\Models\User;
use App\Http\Data\Shared\PhoneCountryData;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/physio/settings: the settings page. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PhysioSettingsData extends Data
{
    /**
     * @param  list<SettingsTabData>  $tabs
     * @param  array<string, string>  $timezones  label per IANA id
     * @param  list<SettingsLocationData>  $locations
     * @param  list<SettingsDeviceData>  $devices
     * @param  list<PhoneCountryData>  $phoneCountries
     */
    public function __construct(
        /** The tab `?section=` opens; old section names still work, hidden tabs fall back. */
        public string $section,
        public array $tabs,
        public SettingsProfileData $profile,
        public ?string $photoUrl,
        public string $initials,
        public string $currency,
        public string $lbpRate,
        public string $timezone,
        public array $timezones,
        public ?SettingsStorageData $storage,
        public array $locations,
        public array $devices,
        public bool $libraryEnabled,
        public bool $remindersEnabled,
        public ?SettingsRemindersData $reminders,
        public bool $bookingEnabled,
        /** Online booking paused for every clinic from the admin settings: the Booking tab shows a notice instead. */
        public bool $bookingPaused,
        public array $phoneCountries,
    ) {}

    /**
     * @param  array<string, mixed>|null  $storage  StorageService::getStats(), null without a profile
     * @param  Collection<int, TherapistLocation>  $locations
     * @param  list<DeviceSessionData>  $devices
     */
    public static function forUser(
        User $user,
        mixed $section,
        ?string $photoUrl,
        ?array $storage,
        Collection $locations,
        array $devices,
        bool $libraryEnabled,
        bool $remindersEnabled,
        bool $bookingEnabled,
        bool $bookingPaused = false,
    ): self {
        $profile = $user->therapistProfile;

        return new self(
            section: self::section($section, $remindersEnabled, $bookingEnabled),
            tabs: self::tabs($remindersEnabled, $bookingEnabled),
            profile: SettingsProfileData::forUser($user),
            photoUrl: $photoUrl,
            initials: $user->initials(),
            currency: (string) ($profile->currency ?? 'USD'),
            lbpRate: LbpRate::format($profile?->lbp_rate),
            timezone: $profile === null ? TherapistTimezone::DEFAULT : TherapistTimezone::current($profile),
            timezones: TherapistTimezone::pickerOptions(),
            storage: $storage === null ? null : SettingsStorageData::forStats($storage),
            locations: SettingsLocationData::forLocations($locations),
            devices: array_map(SettingsDeviceData::forDevice(...), $devices),
            libraryEnabled: $libraryEnabled,
            remindersEnabled: $remindersEnabled,
            reminders: $remindersEnabled ? self::reminders($user, $locations) : null,
            bookingEnabled: $bookingEnabled,
            bookingPaused: $bookingPaused,
            phoneCountries: PhoneCountryData::options(),
        );
    }

    private static function section(mixed $section, bool $remindersEnabled, bool $bookingEnabled): string
    {
        return match ($section) {
            'account', 'profile' => 'profile',
            'security' => 'security',
            'reminders' => $remindersEnabled ? 'reminders' : 'practice',
            'appointment', 'practice', 'locations' => 'practice',
            'exercises' => 'exercises',
            'categories' => 'categories',
            'booking' => $bookingEnabled ? 'booking' : 'profile',
            default => 'profile',
        };
    }

    /** @return list<SettingsTabData> */
    private static function tabs(bool $remindersEnabled, bool $bookingEnabled): array
    {
        $tabs = [
            new SettingsTabData('profile', 'Profile', 'Name and contact'),
            new SettingsTabData('practice', 'Practice', 'Locations and billing'),
        ];

        if ($bookingEnabled) {
            $tabs[] = new SettingsTabData('booking', 'Booking', 'Online appointments');
        }

        if ($remindersEnabled) {
            $tabs[] = new SettingsTabData('reminders', 'Reminders', 'WhatsApp messages');
        }

        $tabs[] = new SettingsTabData('exercises', 'Exercises', 'Default library');
        $tabs[] = new SettingsTabData('categories', 'Categories', 'Income and expenses');
        $tabs[] = new SettingsTabData('security', 'Security', 'Password and devices');

        return $tabs;
    }

    /** @param  Collection<int, TherapistLocation>  $locations */
    private static function reminders(User $user, Collection $locations): SettingsRemindersData
    {
        $profile = $user->therapistProfile;
        $zone = $profile === null ? TherapistTimezone::DEFAULT : TherapistTimezone::current($profile);
        $sample = now($zone)->addDay()->setTime(14, 30);
        $phones = app(PhoneDisplayFormatter::class);
        $ownPhone = trim((string) ($user->phone ?? ''));
        $notSet = (string) __('physio.settings_reminders_tab.not_set');

        return new SettingsRemindersData(
            mode: $profile?->reminder_mode instanceof ReminderMode ? $profile->reminder_mode->value : ReminderMode::Relative->value,
            time: is_string($profile?->reminder_time) ? substr($profile->reminder_time, 0, 5) : '',
            displayName: (string) ($profile?->reminderDisplayName() ?? ''),
            timezoneLabel: TherapistTimezone::localizedLabel($zone),
            preview: new ReminderPreviewData(
                sampleDate: $sample->format('M j, Y'),
                sampleTime: $sample->format('g:i A'),
                sampleDateAr: LevantineArabicDate::date($sample),
                sampleTimeAr: LevantineArabicDate::time($sample),
                therapistName: TherapistProfilePresenter::reminderDisplayName($profile, $user),
                locations: $locations
                    ->sortByDesc('is_default')
                    ->values()
                    ->map(static function (TherapistLocation $location) use ($phones, $ownPhone, $notSet): ReminderPreviewLocationData {
                        $address = trim((string) ($location->address ?? ''));
                        $phone = trim((string) ($location->phone ?? '')) ?: $ownPhone;

                        return new ReminderPreviewLocationData(
                            id: EncryptedId::encode((int) $location->id),
                            name: (string) $location->name,
                            locationLine: $address !== '' ? $address : $notSet,
                            phoneLine: $phone !== '' ? $phones->format($phone) : $notSet,
                        );
                    })
                    ->all(),
            ),
        );
    }
}
