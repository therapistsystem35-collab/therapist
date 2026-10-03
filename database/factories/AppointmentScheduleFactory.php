<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentSource;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Database\Seeders\FullDemo\FullDemoScale;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AppointmentSchedule>
 */
class AppointmentScheduleFactory extends Factory
{
    protected $model = AppointmentSchedule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'therapist_id' => User::factory()->therapist(),
            'patient_id' => Patient::factory(),
            'guest_patient_name' => null,
            'injury_id' => null,
            'date' => fake()->dateTimeBetween(FullDemoScale::DATE_START, FullDemoScale::DATE_END)->format('Y-m-d'),
            'time' => fake()->randomElement(['09:00:00', '10:00:00', '11:00:00', '14:00:00', '15:30:00']),
            'timezone' => 'Asia/Beirut',
            'duration' => fake()->randomElement([30, 45, 60]),
            'type' => fake()->randomElement(AppointmentType::cases())->value,
            'location_type' => fake()->randomElement(AppointmentLocationType::cases())->value,
            'status' => fake()->randomElement(AppointmentStatus::cases())->value,
            'source' => AppointmentSource::Manual->value,
            'notes' => fake()->optional(0.3)->sentence(5),
            'workout_session_id' => null,
        ];
    }

    public function guest(): static
    {
        return $this->state(fn (array $attributes): array => [
            'patient_id' => null,
            'guest_patient_name' => fake()->name(),
            'injury_id' => null,
        ]);
    }

    public function scheduled(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => AppointmentStatus::Scheduled->value,
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => AppointmentStatus::Completed->value,
        ]);
    }

    /**
     * An appointment created by accepting a booking request. Strikes and the
     * per-phone upcoming limit only count these.
     */
    public function onlineBooking(): static
    {
        return $this->state(fn (array $attributes): array => [
            'source' => AppointmentSource::OnlineBooking->value,
        ]);
    }

    public function clinic(): static
    {
        return $this->state(fn (array $attributes): array => [
            'location_type' => AppointmentLocationType::Clinic->value,
        ]);
    }

    public function private(): static
    {
        return $this->state(fn (array $attributes): array => [
            'location_type' => AppointmentLocationType::Private->value,
        ]);
    }
}
