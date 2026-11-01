<?php

declare(strict_types=1);

namespace App\Domains\Automation\Models;

use Illuminate\Database\Eloquent\Model;

final class OutboundMessage extends Model
{
    public const string STATUS_QUEUED = 'queued';

    public const string STATUS_SENT = 'sent';

    public const string STATUS_DELIVERED = 'delivered';

    public const string STATUS_READ = 'read';

    public const string STATUS_FAILED = 'failed';

    /** The free-form reply to someone who wrote in. Logged, never counted in usage analytics. */
    public const string TEMPLATE_AUTO_REPLY = 'auto_reply';

    protected $table = 'outbound_messages';

    /** HMAC of the recipient number (WhatsAppRecipientHash). Counted, never shown. */
    protected $hidden = ['recipient_hash'];

    protected $fillable = [
        'therapist_id',
        'user_id',
        'channel',
        'provider',
        'template_key',
        'context_type',
        'context_id',
        'recipient_hash',
        'provider_sid',
        'status',
        'error_code',
        'error_title',
        'queued_at',
        'sent_at',
        'delivered_at',
        'read_at',
        'failed_at',
    ];

    protected function casts(): array
    {
        return [
            'context_id' => 'integer',
            'queued_at' => 'datetime',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }
}
