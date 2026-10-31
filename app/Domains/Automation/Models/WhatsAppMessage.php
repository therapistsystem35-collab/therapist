<?php

declare(strict_types=1);

namespace App\Domains\Automation\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A message the Meta WhatsApp Cloud API accepted, and its latest delivery status.
 *
 * @property string $provider_message_id
 * @property string $status
 * @property string|null $context_type
 * @property int|null $context_id
 */
class WhatsAppMessage extends Model
{
    public const string STATUS_ACCEPTED = 'accepted';

    public const string STATUS_SENT = 'sent';

    public const string STATUS_DELIVERED = 'delivered';

    public const string STATUS_READ = 'read';

    public const string STATUS_FAILED = 'failed';

    protected $table = 'whatsapp_messages';

    protected $fillable = [
        'provider',
        'provider_message_id',
        'template',
        'recipient_hash',
        'recipient_masked',
        'context_type',
        'context_id',
        'status',
        'error_code',
        'error_title',
        'sent_at',
        'delivered_at',
        'read_at',
        'failed_at',
    ];

    protected function casts(): array
    {
        return [
            'context_id' => 'integer',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }
}
