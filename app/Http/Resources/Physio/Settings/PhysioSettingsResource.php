<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Settings;

use App\Core\Support\ByteFormatter;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Therapists\Devices\DTO\DeviceSessionData;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Support\LbpRate;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The physio settings page: the visible tabs and the open one, then what the Profile, Practice,
 * Reminders, Exercises and Security tabs show. Categories and Booking load on their own.
 * `booking_enabled` is config('booking.enabled') for a physiotherapist; `reminders_enabled` is the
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
        $gender = strtolower((string) ($user->gender ?? ''));

        return [
            'section' => $this->section(),
            'tabs' => $this->tabs(),
            'profile' => [
                'first_name' => (string) $user->first_name,
                'middle_name' => (string) ($user->middle_name ?? ''),
                'last_name' => (string) $user->last_name,
                'email' => (string) $user->email,
                'phone' => (string) ($user->phone ?? ''),
                'gender' => in_array($gender, ['male', 'female'], true) ? $gender : '',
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
     * @return array{mode: string, time: string, display_name: string, timezone_label: string}|null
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
            'timezone_label' => TherapistTimezone::label(
                $profile === null ? TherapistTimezone::DEFAULT : TherapistTimezone::current($profile),
            ),
        ];
    }
}
