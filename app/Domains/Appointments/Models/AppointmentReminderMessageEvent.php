<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Models;

use App\Domains\Appointments\Enums\ReminderMessageEventType;
use Illuminate\Database\Eloquent\Model;

/**
 * One step of a WhatsApp reminder's timeline. Append only.
 *
 * @property ReminderMessageEventType $type
 * @property array<string, mixed>|null $raw
 */
class AppointmentReminderMessageEvent extends Model
{
    protected $table = 'appointment_reminder_message_events';

    protected $hidden = ['raw', 'dedupe_key'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => ReminderMessageEventType::class,
            'occurred_at' => 'datetime',
            'received_at' => 'datetime',
            'detail' => 'array',
            'raw' => 'encrypted:array',
        ];
    }
}
