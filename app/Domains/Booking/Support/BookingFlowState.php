<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Domains\Booking\Enums\BookingForWhom;
use App\Domains\Booking\Enums\BookingPatientType;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * What the patient has picked so far on the public flow (spec 7.2, "Back navigation keeps entered data
 * in the session"). One bag per therapist, so two links open in one browser never mix.
 *
 * The phone from the details step lives here, as E.164 and hash. The file number of a returning
 * patient lives here too, normalized, only so the submit can match it again under the lock. Neither
 * is ever logged or written to the request row.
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

    /**
     * Another type is another session length and another details step: the time and the details go.
     */
    public function setPatientType(BookingPatientType $type): void
    {
        if ($this->patientType() !== $type) {
            $this->forget(['date', 'time', 'idempotency_key', 'code_match', 'patient_id', 'full_name', 'booking_for', 'booker_name']);
        }

        $this->set('patient_type', $type->value);
    }

    /**
     * "Continue as a new patient" (spec 7.2 step 4 item 6): the phone stays, the time stays when it
     * still fits (the caller checks), the file match goes.
     */
    public function continueAsNew(): void
    {
        $this->forget(['code_match', 'patient_id', 'idempotency_key']);
        $this->set('patient_type', BookingPatientType::New->value);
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
            $this->forget(['date', 'time', 'idempotency_key']);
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
        // A different slot is a different request: a new key. The "just taken" screen is answered.
        $this->forget(['idempotency_key', 'screen']);
    }

    public function clearSlot(): void
    {
        $this->forget(['date', 'time', 'idempotency_key']);
    }

    /**
     * The phone from the details step. Never verified by a code here: that lives in BookingOtpService.
     */
    public function phone(): ?SessionPhone
    {
        $phone = $this->get('phone');

        if (! is_array($phone) || ! is_string($phone['e164'] ?? null) || ! is_string($phone['hash'] ?? null)) {
            return null;
        }

        return new SessionPhone($this->therapistId, $phone['hash'], $phone['e164'], otpVerified: false);
    }

    public function setPhone(BookingPhone $phone): void
    {
        if ($this->phone()?->phoneHash !== $phone->hash) {
            $this->forget(['code_match', 'patient_id', 'idempotency_key']);
        }

        $this->set('phone', ['e164' => $phone->e164, 'hash' => $phone->hash]);
    }

    public function patientId(): ?int
    {
        $id = $this->get('patient_id');

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * The code match of a returning patient (spec 7.2 step 4, HUS-90): the account that matched and the
     * fingerprint of its stored code hash, for the re-check at the choice screen and at submit. The typed
     * code is never kept, not even normalized. Server side session only, never in a URL, a log or a page.
     *
     * @return array{account: int, fp: string}|null
     */
    public function codeMatch(): ?array
    {
        $match = $this->get('code_match');

        if (! is_array($match) || ! is_numeric($match['account'] ?? null) || ! is_string($match['fp'] ?? null) || $match['fp'] === '') {
            return null;
        }

        return ['account' => (int) $match['account'], 'fp' => $match['fp']];
    }

    public function setCodeMatch(int $accountId, string $fingerprint): void
    {
        $this->forget(['patient_id', 'idempotency_key']);
        $this->set('code_match', ['account' => $accountId, 'fp' => $fingerprint]);
    }

    /** The file the booking is for, chosen from the reachable files (or the only one). */
    public function setPatient(int $patientId): void
    {
        $this->set('patient_id', $patientId);
    }

    public function clearFileMatch(): void
    {
        $this->forget(['patient_id', 'code_match', 'idempotency_key']);
    }

    public function fullName(): ?string
    {
        $name = $this->get('full_name');

        return is_string($name) && $name !== '' ? $name : null;
    }

    public function setFullName(string $fullName): void
    {
        $this->set('full_name', $fullName);
    }

    public function bookingFor(): BookingForWhom
    {
        return BookingForWhom::tryFrom((string) $this->get('booking_for')) ?? BookingForWhom::Me;
    }

    public function bookerName(): ?string
    {
        $name = $this->get('booker_name');

        return is_string($name) && $name !== '' && $this->bookingFor() !== BookingForWhom::Me ? $name : null;
    }

    public function setForWhom(BookingForWhom $for, ?string $bookerName): void
    {
        $this->set('booking_for', $for->value);
        $this->set('booker_name', $for === BookingForWhom::Me ? null : $bookerName);
    }

    public function utm(): ?array
    {
        $utm = $this->get('utm');

        return is_array($utm) && $utm !== [] ? $utm : null;
    }

    /**
     * Captured on the first visit only, on whichever page it opens (spec 7.2 steps 1 to 3.3). Known keys,
     * short values.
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

    public function src(): string
    {
        return BookingSource::fromQuery($this->get('src'));
    }

    /**
     * The source of this visit (v1.8), detected on the first page a session opens (see BookingSource::detect),
     * like the UTM. A later page with another referrer never changes it.
     */
    public function captureSrc(Request $request): void
    {
        if ($this->get('src_captured') === true) {
            return;
        }

        $this->set('src', BookingSource::detect($request));
        $this->set('src_captured', true);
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
     * The screen a form post answered with directly ("This time was just taken", a notice), so the language
     * switch on it, a GET, shows the same screen again (BookingPublicController::screen). Only what the
     * screen needs: its kind, its numbers, the location id and the offered times. No name and no phone.
     *
     * @param  array<string, mixed>  $screen
     */
    public function rememberScreen(array $screen): void
    {
        $this->set('screen', $screen);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function screen(): ?array
    {
        $screen = $this->get('screen');

        return is_array($screen) && in_array($screen['view'] ?? null, ['notice', 'taken'], true) ? $screen : null;
    }

    /**
     * Starts a new booking after a finished one. Keeps UTM and the phone, so a second booking does not
     * ask for the number again.
     */
    public function resetBooking(): void
    {
        $this->forget(['patient_type', 'location_id', 'date', 'time', 'patient_id', 'code_match', 'full_name', 'booking_for', 'booker_name', 'idempotency_key', 'screen']);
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
