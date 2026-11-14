<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Services;

use App\Domains\Appointments\Enums\AppointmentLinkPurpose;
use App\Domains\Appointments\Interface\Repositories\IAppointmentLinkCodeRepository;
use App\Domains\Appointments\Models\AppointmentLinkCode;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Therapists\Models\TherapistLocation;
use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * The map and contact button codes in WhatsApp appointment messages.
 *
 * A code is 22 URL safe characters (128 bits) derived with an HMAC under APP_KEY from the
 * appointment id and the purpose. Derived rather than random so a retried reminder and the
 * booking confirmation carry the same code. Only its sha256 is stored, and it reveals neither
 * the appointment id nor a phone number. It expires 7 days after the appointment day; a
 * reschedule moves the expiry when the next message is built.
 */
final class AppointmentLinkCodeService
{
    public const int LENGTH = 22;

    public function __construct(private readonly IAppointmentLinkCodeRepository $codes) {}

    public function codeFor(
        AppointmentSchedule $appointment,
        AppointmentLinkPurpose $purpose,
        ?TherapistLocation $location,
    ): string {
        $code = $this->derive((int) $appointment->id, $purpose);

        $this->codes->upsert(
            (int) $appointment->id,
            $purpose,
            self::hash($code),
            $location !== null ? (int) $location->id : null,
            $this->expiresAt($appointment),
        );

        return $code;
    }

    /** Derives the same URL suffix as codeFor() without touching its database record. */
    public function codeForDiagnostic(int $appointmentId, AppointmentLinkPurpose $purpose): string
    {
        return $this->derive($appointmentId, $purpose);
    }

    public function resolve(string $code, AppointmentLinkPurpose $purpose): ?AppointmentLinkCode
    {
        if (strlen($code) !== self::LENGTH) {
            return null;
        }

        return $this->codes->findValid(self::hash($code), $purpose, CarbonImmutable::now());
    }

    public function pruneExpired(): int
    {
        return $this->codes->deleteExpired(CarbonImmutable::now());
    }

    public static function hash(string $code): string
    {
        return hash('sha256', $code);
    }

    private function derive(int $appointmentId, AppointmentLinkPurpose $purpose): string
    {
        $key = (string) config('app.key');

        if (trim($key) === '') {
            throw new RuntimeException('APP_KEY is not set: appointment link codes cannot be derived.');
        }

        $raw = hash_hmac('sha256', 'appointment-link|'.$purpose->value.'|'.$appointmentId, $key, true);

        return substr(rtrim(strtr(base64_encode($raw), '+/', '-_'), '='), 0, self::LENGTH);
    }

    private function expiresAt(AppointmentSchedule $appointment): CarbonImmutable
    {
        $day = $appointment->date !== null
            ? CarbonImmutable::parse($appointment->date->toDateString())
            : CarbonImmutable::now();

        return $day->endOfDay()->addDays((int) config('appointment_links.days_after_appointment'));
    }
}
