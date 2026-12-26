<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Settings;

use App\Core\Support\ByteFormatter;
use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Support\LevantineArabicDate;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Therapists\Devices\DTO\DeviceSessionData;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Presenters\TherapistProfilePresenter;
use App\Domains\Therapists\Support\LbpRate;
use App\Domains\Users\Enums\Gender;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The physio settings page: the visible tabs and the open one, then what the Profile, Practice,
 * Reminders, Exercises and Security tabs show. Categories and Booking load on their own.
 * `booking_enabled` is config('booking.enabled') for a physiotherapist; `booking_paused` is the platform pause
 * of online booking (the Booking tab shows a notice instead); `reminders_enabled` is the
 * automation feature of the plan.
 */
final class PhysioSettingsResource extends JsonResource
{
    /**
     * @param  array<string, mixed>|null  $storage  StorageService::getStats(), null without a profile
     * @param  Collection<int, TherapistLocation>  $locations
     * @param  list<DeviceSessionData>  $devices
     */
    public function __construct(
        User $user,
        private readonly mixed $section,
        private readonly ?string $photoUrl,
        private readonly ?array $storage,
        private readonly Collection $locations,
        private readonly array $devices,
        private readonly bool $libraryEnabled,
        private readonly bool $remindersEnabled,
        private readonly bool $bookingEnabled,
        private readonly bool $bookingPaused = false,
    ) {
        parent::__construct($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;
        $profile = $user->therapistProfile;

        return [
            'section' => $this->section(),
            'tabs' => $this->tabs(),
            'profile' => [
                'first_name' => (string) $user->first_name,
                'middle_name' => (string) ($user->middle_name ?? ''),
                'last_name' => (string) $user->last_name,
                'email' => (string) $user->email,
                'phone' => (string) ($user->phone ?? ''),
                'gender' => Gender::tryFromLoose($user->gender)?->value ?? '',
            ],
            'photo_url' => $this->photoUrl,
            'initials' => $user->initials(),
            'currency' => (string) ($profile?->currency ?? 'USD'),
            'lbp_rate' => LbpRate::format($profile?->lbp_rate),
            'timezone' => $profile === null ? TherapistTimezone::DEFAULT : TherapistTimezone::current($profile),
            'timezones' => TherapistTimezone::pickerOptions(),
            'storage' => $this->storage === null ? null : [
                'used_label' => $this->storage['used_label'],
                'used_percent' => $this->storage['used_percent'],
                'status' => $this->storage['status'],
                'used_compact' => ByteFormatter::compact((int) $this->storage['used_bytes']),
                'file_count' => (int) $this->storage['file_count'],
                'remaining_label' => $this->storage['remaining_label'],
            ],
            'locations' => SettingsLocationsResource::rows($this->locations),
            'devices' => SettingsDevicesResource::rows($this->devices),
            'library_enabled' => $this->libraryEnabled,
            'reminders_enabled' => $this->remindersEnabled,
            'reminders' => $this->reminders($user),
            'booking_enabled' => $this->bookingEnabled,
            'booking_paused' => $this->bookingPaused,
            'phone_countries' => PhoneCountryHelper::options(),
        ];
    }

    /** The tab `?section=` opens; old section names still work, hidden tabs fall back. */
    private function section(): string
    {
        return match ($this->section) {
            'account', 'profile' => 'profile',
            'security' => 'security',
            'reminders' => $this->remindersEnabled ? 'reminders' : 'practice',
            'appointment', 'practice', 'locations' => 'practice',
            'exercises' => 'exercises',
            'categories' => 'categories',
            'booking' => $this->bookingEnabled ? 'booking' : 'profile',
            default => 'profile',
        };
    }

    /**
     * @return list<array{key: string, label: string, hint: string}>
     */
    private function tabs(): array
    {
        $tabs = [
            ['key' => 'profile', 'label' => 'Profile', 'hint' => 'Name and contact'],
            ['key' => 'practice', 'label' => 'Practice', 'hint' => 'Locations and billing'],
        ];

        if ($this->bookingEnabled) {
            $tabs[] = ['key' => 'booking', 'label' => 'Booking', 'hint' => 'Online appointments'];
        }

        if ($this->remindersEnabled) {
            $tabs[] = ['key' => 'reminders', 'label' => 'Reminders', 'hint' => 'WhatsApp messages'];
        }

        $tabs[] = ['key' => 'exercises', 'label' => 'Exercises', 'hint' => 'Default library'];
        $tabs[] = ['key' => 'categories', 'label' => 'Categories', 'hint' => 'Income and expenses'];
        $tabs[] = ['key' => 'security', 'label' => 'Security', 'hint' => 'Password and devices'];

        return $tabs;
    }

    /**
     * `preview` feeds the WhatsApp phone preview: the sample appointment (tomorrow 2:30 PM in the practice
     * zone, English and Levantine Arabic), the therapist name the message shows, and per location the address
     * line and phone line as the message prints them ("Not set" when empty; the location phone, then the therapist's own).
     *
     * @return array{mode: string, time: string, display_name: string, timezone_label: string, preview: array<string, mixed>}|null
     */
    private function reminders(User $user): ?array
    {
        if (! $this->remindersEnabled) {
            return null;
        }

        $profile = $user->therapistProfile;

        return [
            'mode' => $profile?->reminder_mode instanceof ReminderMode ? $profile->reminder_mode->value : ReminderMode::Relative->value,
            'time' => is_string($profile?->reminder_time) ? substr($profile->reminder_time, 0, 5) : '',
            'display_name' => (string) ($profile?->reminderDisplayName() ?? ''),
            'timezone_label' => TherapistTimezone::localizedLabel(
                $profile === null ? TherapistTimezone::DEFAULT : TherapistTimezone::current($profile),
            ),
            'preview' => $this->reminderPreview($user),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function reminderPreview(User $user): array
    {
        $profile = $user->therapistProfile;
        $zone = $profile === null ? TherapistTimezone::DEFAULT : TherapistTimezone::current($profile);
        $sample = now($zone)->addDay()->setTime(14, 30);
        $phones = app(PhoneDisplayFormatter::class);
        $ownPhone = trim((string) ($user->phone ?? ''));

        return [
            'sample_date' => $sample->format('M j, Y'),
            'sample_time' => $sample->format('g:i A'),
            'sample_date_ar' => LevantineArabicDate::date($sample),
            'sample_time_ar' => LevantineArabicDate::time($sample),
            'therapist_name' => TherapistProfilePresenter::reminderDisplayName($profile, $user),
            'locations' => $this->locations
                ->sortByDesc('is_default')
                ->values()
                ->map(function (TherapistLocation $location) use ($phones, $ownPhone): array {
                    $address = trim((string) ($location->address ?? ''));
                    $phone = trim((string) ($location->phone ?? '')) ?: $ownPhone;

                    return [
                        'id' => EncryptedId::encode((int) $location->id),
                        'name' => (string) $location->name,
                        'location_line' => $address !== '' ? $address : __('physio.settings_reminders_tab.not_set'),
                        'phone_line' => $phone !== '' ? $phones->format($phone) : __('physio.settings_reminders_tab.not_set'),
                    ];
                })
                ->all(),
        ];
    }
}
