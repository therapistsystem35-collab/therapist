<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use App\Core\Support\EncryptedId;
use Spatie\LaravelData\Data;

/** POST /api/physio/settings/booking/blocks/preview: what a new time-off block would run into. */
final class BookingBlockImpactData extends Data
{
    /**
     * @param  list<BlockedAppointmentData>  $appointments
     * @param  list<BlockedRequestData>  $requests
     */
    public function __construct(
        public array $appointments,
        public array $requests,
    ) {}

    /**
     * @param  array{appointments: list<array{date: string, time: string, patient: string}>, requests: list<array{id: int, date: string, time: string, patient: string}>}  $preview
     */
    public static function forPreview(array $preview): self
    {
        return new self(
            appointments: array_map(static fn (array $row): BlockedAppointmentData => new BlockedAppointmentData(...$row), $preview['appointments']),
            requests: array_map(static fn (array $row): BlockedRequestData => new BlockedRequestData(
                id: EncryptedId::encode((int) $row['id']),
                date: $row['date'],
                time: $row['time'],
                patient: $row['patient'],
            ), $preview['requests']),
        );
    }
}
