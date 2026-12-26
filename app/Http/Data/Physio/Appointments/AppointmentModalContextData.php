<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\DTO\AppointmentDetailContextData;
use App\Domains\Finance\Support\CurrencyHelper;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * What an appointment's detail modal loads when it opens: the patient's last session, the sessions logged
 * that day, and whether that day is paid.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class AppointmentModalContextData extends Data
{
    /**
     * @param  list<AppointmentDaySessionData>  $daySessions
     */
    public function __construct(
        public ?AppointmentLastSessionData $lastSession,
        public array $daySessions,
        public bool $dayPaid,
        public ?string $dayPaidTotalLabel,
    ) {}

    public static function forContext(AppointmentDetailContextData $context, string $currency, float $lbpRate): self
    {
        $last = $context->lastSession;

        return new self(
            lastSession: $last === null ? null : new AppointmentLastSessionData(
                date: $last->session_date->format('Y-m-d'),
                dateLabel: $last->session_date->format('M d, Y'),
            ),
            daySessions: $context->daySessions->map(static fn ($session): AppointmentDaySessionData => new AppointmentDaySessionData(
                id: EncryptedId::encode((int) $session->id),
                caseTitle: $session->injury?->title,
            ))->values()->all(),
            dayPaid: $context->dayPaid,
            dayPaidTotalLabel: $context->dayPaid
                ? CurrencyHelper::formatStorageAmount($context->dayPaidTotal, $currency, $lbpRate)
                : null,
        );
    }
}
