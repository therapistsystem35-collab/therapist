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

    protected $table = 'outbound_messages';

    protected $fillable = [
        'therapist_id',
        'user_id',
        'channel',
        'template_key',
        'provider_sid',
        'status',
        'error_code',
        'queued_at',
        'sent_at',
        'delivered_at',
        'failed_at',
    ];

    protected function casts(): array
    {
        return [
            'queued_at' => 'datetime',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }
}
