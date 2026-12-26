<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Models;

use App\Domains\Appointments\Enums\ReminderMessageStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A WhatsApp appointment reminder as Meta received it, for the admin WhatsApp Messages page.
 * Written only by the reminder send path, the Meta webhook and the backfill; nobody edits it.
 *
 * @property int $id
 * @property string $correlation_id
 * @property string $source
 * @property ReminderMessageStatus $status
 * @property string|null $wamid
 * @property string|null $recipient_phone
 * @property string|null $rendered_text
 * @property list<string>|null $body_parameters
 */
class AppointmentReminderMessage extends Model
{
    public const string SOURCE_LIVE = 'live';

    public const string SOURCE_BACKFILL = 'backfill';

    protected $table = 'appointment_reminder_messages';

    /** Encrypted or hashed: never in a serialised row. The admin detail decrypts on demand. */
    protected $hidden = ['recipient_phone', 'recipient_hash', 'rendered_text', 'body_parameters', 'backfill_key'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => ReminderMessageStatus::class,
            'recipient_phone' => 'encrypted',
            'rendered_text' => 'encrypted',
            'body_parameters' => 'encrypted:array',
            'message_frame' => 'array',
            'appointment_date' => 'date',
            'billable' => 'boolean',
            'attempts' => 'integer',
            'deferrals' => 'integer',
            'occurred_at' => 'datetime',
            'queued_at' => 'datetime',
            'accepted_at' => 'datetime',
            'rejected_at' => 'datetime',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
            'failed_at' => 'datetime',
            'closed_at' => 'datetime',
            'last_status_at' => 'datetime',
        ];
    }

    public function isBackfill(): bool
    {
        return $this->source === self::SOURCE_BACKFILL;
    }

    /** @return HasMany<AppointmentReminderMessageEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(AppointmentReminderMessageEvent::class, 'message_id');
    }
}
