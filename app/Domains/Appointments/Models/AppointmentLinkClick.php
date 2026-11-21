<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Models;

use App\Domains\Appointments\Enums\AppointmentLinkPurpose;
use Illuminate\Database\Eloquent\Model;

/**
 * One open of a map or contact link from a WhatsApp appointment message. Append only.
 *
 * @property int $appointment_schedule_id
 * @property AppointmentLinkPurpose $purpose
 */
class AppointmentLinkClick extends Model
{
    protected $table = 'appointment_link_clicks';

    protected $hidden = ['ip_hash'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'purpose' => AppointmentLinkPurpose::class,
            'clicked_at' => 'datetime',
        ];
    }
}
