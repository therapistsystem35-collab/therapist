<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Models;

use App\Domains\Appointments\Enums\AppointmentStatusSource;
use Illuminate\Database\Eloquent\Model;

/**
 * One status change (or hard delete) of an appointment. Append-only;
 * appointment_schedule_id may point at a deleted row.
 *
 * @property int $appointment_schedule_id
 * @property int $therapist_id
 * @property string|null $from_status
 * @property string $to_status
 * @property int|null $actor_id
 * @property AppointmentStatusSource $source
 */
class AppointmentStatusEvent extends Model
{
    /** to_status recorded when the appointment row is hard-deleted. */
    public const string DELETED = 'deleted';

    public const UPDATED_AT = null;

    protected $table = 'appointment_status_events';

    protected $fillable = [
        'appointment_schedule_id',
        'therapist_id',
        'from_status',
        'to_status',
        'actor_id',
        'source',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'source' => AppointmentStatusSource::class,
            'occurred_at' => 'datetime',
        ];
    }
}
