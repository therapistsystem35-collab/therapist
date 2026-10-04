<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Domains\Booking\Enums\BookingPatientType;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Str;

/**
 * What the patient has picked so far on the public flow (spec 7.2 steps 1 to 3,
 * "Back navigation keeps entered data in the session"). One bag per therapist,
 * so two links open in one browser never mix. Holds no phone: the verified
 * phone lives in BookingOtpService's own session entry.
 */
final class BookingFlowState
{
    private const string PREFIX = 'booking.flow.';

    private const string RESULT_PREFIX = 'booking.result.';

    public function __construct(private readonly Session $session, private readonly int $therapistId) {}

    public static function for(int $therapistId): self
    {
        return new self(session()->driver(), $therapistId);
    }

    public function patientType(): ?BookingPatientType
    {
        return BookingPatientType::tryFrom((string) $this->get('patient_type'));
    }

    public function setPatientType(BookingPatientType $type): void
    {
        $this->set('patient_type', $type->value);
    }

    public function locationId(): ?int
    {
        $id = $this->get('location_id');

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * Changing the location clears the date and time (spec 7.2 step 2.4).
     */
    public function setLocationId(int $locationId): void
    {
        if ($this->locationId() !== $locationId) {
            $this->forget(['date', 'time']);
        }

        $this->set('location_id', $locationId);
    }

    public function date(): ?string
    {
        $date = $this->get('date');

        return is_string($date) ? $date : null;
    }

    public function time(): ?string
    {
        $time = $this->get('time');

        return is_string($time) ? $time : null;
    }

    public function setSlot(string $date, string $time): void
    {
        $this->set('date', $date);
        $this->set('time', $time);
        // A different slot is a different request: a new key.
        $this->forget(['idempotency_key']);
    }

    public function clearSlot(): void
    {
        $this->forget(['date', 'time', 'idempotency_key']);
    }

    public function patientId(): ?int
    {
        $id = $this->get('patient_id');

        return is_numeric($id) ? (int) $id : null;
    }

    public function fullName(): ?string
    {
        $name = $this->get('full_name');

        return is_string($name) && $name !== '' ? $name : null;
    }

    public function setIdentity(?int $patientId, ?string $fullName): void
    {
        $this->set('patient_id', $patientId);
        $this->set('full_name', $fullName);
    }

    /**
     * The intake the patient filled in, or null (skipped or none yet).
     *
     * @return array<string, mixed>|null
     */
    public function intake(): ?array
    {
        $intake = $this->get('intake');

        return is_array($intake) ? $intake : null;
    }

    /**
     * True once the patient filled the step in or chose "Skip for now".
     */
    public function intakeDone(): bool
    {
        return $this->get('intake_done') === true;
    }

    /**
     * @param  array<string, mixed>|null  $intake
     */
    public function setIntake(?array $intake): void
    {
        $this->set('intake', $intake);
        $this->set('intake_done', true);
    }

    /**
     * The phone as the patient typed it, only to pre-fill the code step after "Send code".
     */
    public function phoneInput(): ?string
    {
        $phone = $this->get('phone_input');

        return is_string($phone) ? $phone : null;
    }

    public function setPhoneInput(?string $phone): void
    {
        $this->set('phone_input', $phone);
    }

    public function utm(): ?array
    {
        $utm = $this->get('utm');

        return is_array($utm) && $utm !== [] ? $utm : null;
    }

    /**
     * Captured on the first visit only (spec 7.2 steps 1 to 3.3). Known keys, short values.
     *
     * @param  array<string, mixed>  $query
     */
    public function captureUtm(array $query): void
    {
        if ($this->get('utm_captured') === true) {
            return;
        }

        $utm = [];
        foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'] as $key) {
            $value = $query[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                $utm[$key] = Str::limit(trim($value), 100, '');
            }
        }

        $this->set('utm', $utm);
        $this->set('utm_captured', true);
    }

    /**
     * Created when the review screen is first shown, so a refresh or double click replays.
     */
    public function idempotencyKey(): string
    {
        $key = $this->get('idempotency_key');

        if (! is_string($key) || $key === '') {
            $key = (string) Str::uuid();
            $this->set('idempotency_key', $key);
        }

        return $key;
    }

    /**
     * The done screen for an idempotency key, so a replay shows the same screen.
     *
     * @param  array<string, mixed>  $payload
     */
    public function rememberResult(string $idempotencyKey, array $payload): void
    {
        $this->session->put(self::RESULT_PREFIX.$this->therapistId, ['key' => $idempotencyKey] + $payload);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function result(): ?array
    {
        $result = $this->session->get(self::RESULT_PREFIX.$this->therapistId);

        return is_array($result) ? $result : null;
    }

    /**
     * Starts a new booking after a finished one. Keeps UTM so the next request still carries it.
     */
    public function resetBooking(): void
    {
        $this->forget(['patient_type', 'location_id', 'date', 'time', 'patient_id', 'full_name', 'phone_input', 'idempotency_key', 'intake', 'intake_done']);
    }

    private function get(string $key): mixed
    {
        return $this->session->get(self::PREFIX.$this->therapistId.'.'.$key);
    }

    private function set(string $key, mixed $value): void
    {
        $this->session->put(self::PREFIX.$this->therapistId.'.'.$key, $value);
    }

    /**
     * @param  list<string>  $keys
     */
    private function forget(array $keys): void
    {
        foreach ($keys as $key) {
            $this->session->forget(self::PREFIX.$this->therapistId.'.'.$key);
        }
    }
}
