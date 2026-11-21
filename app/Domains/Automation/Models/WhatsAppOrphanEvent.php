<?php

declare(strict_types=1);

namespace App\Domains\Automation\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A webhook status or button tap whose wamid had no outbound_messages row when it arrived. Kept
 * until the row exists, then applied to it (OutboundMessageRepository::applyOrphanEvents).
 */
final class WhatsAppOrphanEvent extends Model
{
    public const string TYPE_BUTTON = 'button';

    protected $table = 'whatsapp_orphan_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'billable' => 'boolean',
            'raw' => 'encrypted:array',
        ];
    }
}
