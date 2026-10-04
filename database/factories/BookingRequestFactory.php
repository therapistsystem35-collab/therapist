<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestSource;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BookingRequest>
 *
 * `phone_hash` is always a synthetic 64-char hex string, never a hash of a real
 * phone: a factory must not produce a value that could collide with a hash the
 * app computed from a real number (spec, T1 scope 5.3).
 *
 * The encrypted attributes are set as plaintext here and the model's `encrypted`
 * casts do the work on save, which is exactly what the round-trip tests assert.
 */
class BookingRequestFactory extends Factory
{
    protected $model = BookingRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'therapist_id' => User::factory()->therapist(),
            'therapist_location_id' => TherapistLocation::factory(),
            'patient_id' => null,
            'phone_owner_user_id' => null,
            'source' => BookingRequestSource::PublicLink->value,
            'patient_type' => BookingPatientType::New->value,
            'confirmed_directly' => false,
            'date' => now()->addDays(3)->toDateString(),
            'start_time' => '10:00:00',
            'duration_min' => 60,
            'timezone_snapshot' => 'Asia/Beirut',
            'status' => BookingRequestStatus::Pending->value,
            'phone_e164' => '+9617'.fake()->numerify('#######'),
            'phone_hash' => bin2hex(random_bytes(32)),
            'locale' => 'en',
            'full_name' => fake()->name(),
            'intake' => null,
            'utm' => null,
            'reject_reason' => null,
            'manage_token_hash' => bin2hex(random_bytes(32)),
            'idempotency_key' => (string) Str::uuid(),
            'expires_at' => now()->addHours(24),
            'decided_by' => null,
            'decided_at' => null,
            'appointment_schedule_id' => null,
            'purged_at' => null,
            'ip_hash' => bin2hex(random_bytes(32)),
        ];
    }

    // ─── One state per status (spec 9.1) ─────────────────────────────────────

    public function pending(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => BookingRequestStatus::Pending->value,
            'decided_by' => null,
            'decided_at' => null,
        ]);
    }

    /**
     * Accepted requests always carry the appointment they created. Callers that
     * need a real appointment row should pass its id explicitly.
     */
    public function accepted(?int $appointmentScheduleId = null, ?int $decidedByUserId = null): static
    {
        return $this->state(fn (array $attributes): array => array_filter([
            'status' => BookingRequestStatus::Accepted->value,
            'appointment_schedule_id' => $appointmentScheduleId,
            'decided_by' => $decidedByUserId,
            'decided_at' => now(),
        ], static fn (mixed $value): bool => $value !== null));
    }

    /**
     * Created already accepted by the system at submit (spec 9.2, 11.2): no
     * expiry, no deciding user, returning patient.
     */
    public function confirmedDirectly(?int $appointmentScheduleId = null, ?int $patientId = null): static
    {
        return $this->state(fn (array $attributes): array => array_filter([
            'status' => BookingRequestStatus::Accepted->value,
            'patient_type' => BookingPatientType::Returning->value,
            'confirmed_directly' => true,
            'expires_at' => null,
            'decided_by' => null,
            'decided_at' => now(),
            'duration_min' => 45,
            'full_name' => null,
            'patient_id' => $patientId,
            'appointment_schedule_id' => $appointmentScheduleId,
        ], static fn (mixed $value, string $key): bool => $value !== null || in_array($key, ['expires_at', 'decided_by', 'full_name'], true), ARRAY_FILTER_USE_BOTH));
    }

    public function rejected(string $reason = 'Time no longer available'): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => BookingRequestStatus::Rejected->value,
            'reject_reason' => $reason,
            'decided_at' => now(),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => BookingRequestStatus::Expired->value,
            'expires_at' => now()->subHour(),
        ]);
    }

    public function cancelledByPatient(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => BookingRequestStatus::CancelledByPatient->value,
        ]);
    }

    public function void(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => BookingRequestStatus::Void->value,
        ]);
    }

    // ─── Patient type ────────────────────────────────────────────────────────

    public function newPatient(): static
    {
        return $this->state(fn (array $attributes): array => [
            'patient_type' => BookingPatientType::New->value,
            'patient_id' => null,
            'duration_min' => 60,
        ]);
    }

    /**
     * A returning patient is matched to an existing `patients` row of this
     * therapist, and books the shorter returning session length.
     */
    public function returning(?int $patientId = null): static
    {
        return $this->state(fn (array $attributes): array => array_filter([
            'patient_type' => BookingPatientType::Returning->value,
            'patient_id' => $patientId,
            'duration_min' => 45,
        ], static fn (mixed $value): bool => $value !== null));
    }

    // ─── Other axes ──────────────────────────────────────────────────────────

    public function fromPatientPortal(): static
    {
        return $this->state(fn (array $attributes): array => [
            'source' => BookingRequestSource::PatientPortal->value,
        ]);
    }

    public function withIntake(): static
    {
        return $this->state(fn (array $attributes): array => [
            'intake' => [
                'main_complaint' => 'Lower back pain after lifting',
                'pain_level' => 6,
                'medical_history' => 'No prior surgery',
                'allergies' => 'Penicillin',
                'medications' => 'Ibuprofen as needed',
            ],
        ]);
    }

    /**
     * Identity, intake and phone number stripped 30 days after a final status (spec 15.4.5).
     */
    public function purged(): static
    {
        return $this->state(fn (array $attributes): array => [
            'full_name' => null,
            'phone_e164' => null,
            'intake' => null,
            'purged_at' => now(),
        ]);
    }

    /**
     * Location hard deleted out from under the request: the FK released the link.
     * Never a creation state — requests are always created with a location.
     */
    public function withoutLocation(): static
    {
        return $this->state(fn (array $attributes): array => [
            'therapist_location_id' => null,
        ]);
    }

    public function forPair(int $therapistUserId, int $therapistLocationId): static
    {
        return $this->state(fn (array $attributes): array => [
            'therapist_id' => $therapistUserId,
            'therapist_location_id' => $therapistLocationId,
        ]);
    }

    public function withPhoneHash(string $phoneHash): static
    {
        return $this->state(fn (array $attributes): array => [
            'phone_hash' => $phoneHash,
        ]);
    }
}
