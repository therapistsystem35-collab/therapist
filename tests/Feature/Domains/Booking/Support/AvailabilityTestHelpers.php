<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentSource;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\DTO\SlotData;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

if (! function_exists('availabilityScenario')) {
    /**
     * A therapist with booking enabled and `count($capacities)` offered locations.
     *
     * @param  array<string, mixed>  $settings  booking_settings overrides
     * @param  list<int>  $capacities  one per location
     * @return array{0: User, 1: TherapistProfile, 2: list<TherapistLocation>}
     */
    function availabilityScenario(array $settings = [], array $capacities = [1], string $zone = 'Asia/Beirut'): array
    {
        $user = User::factory()->therapist()->create(['phone' => '+9617'.random_int(1000000, 9999999)]);
        $profile = TherapistProfile::factory()->physicalTherapist()->create([
            'user_id' => $user->id,
            'timezone' => $zone,
        ]);

        BookingSettings::factory()->create(array_merge([
            'therapist_id' => $user->id,
            'enabled' => true,
        ], $settings));

        $locations = [];
        foreach ($capacities as $i => $capacity) {
            $location = TherapistLocation::factory()->create([
                'therapist_profile_id' => $profile->id,
                'name' => 'Clinic '.($i + 1),
                'is_default' => $i === 0,
            ]);
            BookingLocationSettings::factory()->create([
                'therapist_id' => $user->id,
                'therapist_location_id' => $location->id,
                'offered' => true,
                'capacity' => $capacity,
            ]);
            $locations[] = $location;
        }

        return [$user, $profile, $locations];
    }
}

if (! function_exists('availabilityHours')) {
    /**
     * @param  int|list<int>  $weekdays  0 = Sunday
     */
    function availabilityHours(User $user, TherapistLocation $location, int|array $weekdays, string $start, string $end): void
    {
        foreach ((array) $weekdays as $weekday) {
            BookingWorkingHours::factory()->create([
                'therapist_id' => $user->id,
                'therapist_location_id' => $location->id,
                'weekday' => $weekday,
                'start_time' => $start.':00',
                'end_time' => $end.':00',
            ]);
        }
    }
}

if (! function_exists('availabilityAppointment')) {
    function availabilityAppointment(User $user, ?TherapistLocation $location, string $date, string $time, int $duration = 60, array $overrides = []): AppointmentSchedule
    {
        return AppointmentSchedule::factory()->guest()->create(array_merge([
            'therapist_id' => $user->id,
            'therapist_location_id' => $location?->id,
            'location_type' => AppointmentLocationType::Clinic->value,
            'date' => $date,
            'time' => $time.':00',
            'duration' => $duration,
            'status' => AppointmentStatus::Scheduled->value,
            'source' => AppointmentSource::Manual->value,
        ], $overrides));
    }
}

if (! function_exists('availabilityHold')) {
    /**
     * A hold: a pending request whose phone passed a code (spec 7.4). Pass 'phone_verified' => false for
     * an ordinary pending request, which holds nothing.
     */
    function availabilityHold(User $user, ?TherapistLocation $location, string $date, string $time, int $duration = 60, array $overrides = []): BookingRequest
    {
        return BookingRequest::factory()->create(array_merge([
            'therapist_id' => $user->id,
            'therapist_location_id' => $location?->id,
            'date' => $date,
            'start_time' => $time.':00',
            'duration_min' => $duration,
            'status' => BookingRequestStatus::Pending->value,
            'phone_verified' => true,
            'expires_at' => now()->addHours(12),
        ], $overrides));
    }
}

if (! function_exists('availabilityQuery')) {
    function availabilityQuery(User $user, TherapistLocation $location, string $date, string $type = 'new', ?int $exclude = null): SlotQueryData
    {
        return new SlotQueryData($user->id, $location->id, $date, BookingPatientType::from($type), $exclude);
    }
}

if (! function_exists('availabilityTimes')) {
    /**
     * Start times offered for the day.
     *
     * @return list<string>
     */
    function availabilityTimes(User $user, TherapistLocation $location, string $date, string $type = 'new', ?int $exclude = null): array
    {
        return array_map(
            fn (SlotData $slot): string => $slot->startTime,
            app(IAvailabilityService::class)->slotsForDate(availabilityQuery($user, $location, $date, $type, $exclude)),
        );
    }
}
