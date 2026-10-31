<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * FullCalendar event payload (wall-clock UTC coercion — same contract as Filament).
 *
 * @mixin AppointmentSchedule
 */
final class PhysioCalendarEventResource extends JsonResource
{
    private const string CALENDAR_WALL_FORMAT = 'Y-m-d\\TH:i:s';

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var AppointmentSchedule $appt */
        $appt = $this->resource;
        /** @var IAppointmentClock $clock */
        $clock = app(IAppointmentClock::class);

        $startWall = self::calendarWallClock($clock->displayStartAt($appt));
        $durationMinutes = max(1, (int) $appt->duration);
        $endAt = $startWall->addMinutes($durationMinutes);
        $dayEnd = $startWall->endOfDay();
        $displayEnd = $endAt->gt($dayEnd) ? $dayEnd : $endAt;
        $displayName = $this->displayName($appt);

        $classNames = array_values(array_filter([
            'appt-fc-event',
            'appt-fc-event--'.$appt->displayStatusValue(),
            'appt-fc-event-type--'.$appt->type->value,
            'appt-loc-fc-event--'.$appt->location_type->value,
            $endAt->gt($dayEnd) ? 'appt-fc-event--continues-next-day' : null,
        ]));

        return [
            'id' => EncryptedId::encode((int) $appt->id),
            'title' => $displayName !== '' ? $displayName : '—',
            'start' => $startWall->format(self::CALENDAR_WALL_FORMAT),
            'end' => $displayEnd->format(self::CALENDAR_WALL_FORMAT),
            'editable' => false,
            'startEditable' => false,
            'durationEditable' => false,
            'classNames' => $classNames,
            'extendedProps' => [
                'status' => $appt->status->value,
                'type' => $appt->type->value,
                'location_type' => $appt->location_type->value,
                'appointment_id' => EncryptedId::encode((int) $appt->id),
                'is_guest' => $appt->patient_id === null,
                'injury_id' => $appt->injury_id !== null
                    ? EncryptedId::encode((int) $appt->injury_id)
                    : null,
                'duration_minutes' => $durationMinutes,
                'continues_next_day' => $endAt->gt($dayEnd),
            ],
        ];
    }

    private function displayName(AppointmentSchedule $appt): string
    {
        if (filled($appt->guest_patient_name)) {
            return trim((string) $appt->guest_patient_name);
        }

        $user = $appt->patient?->user;
        if ($user === null) {
            return '';
        }

        return trim(collect([
            $user->first_name ?? null,
            $user->middle_name ?? null,
            $user->last_name ?? null,
        ])->filter(fn (mixed $part): bool => filled($part))->implode(' '));
    }

    private static function calendarWallClock(CarbonImmutable $zoned): CarbonImmutable
    {
        return CarbonImmutable::parse($zoned->format('Y-m-d H:i:s'), 'UTC');
    }
}
