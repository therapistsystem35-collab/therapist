<?php

declare(strict_types=1);

namespace App\Domains\Exports\Models;

use App\Domains\Exports\Enums\ExportKind;
use App\Domains\Exports\Enums\GeneratedExportStatus;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GeneratedExport extends Model
{
    protected $fillable = [
        'uuid',
        'user_id',
        'kind',
        'status',
        'payload',
        'file_path',
        'file_name',
        'mime_type',
        'file_size',
        'error_message',
        'expires_at',
        'downloaded_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'expires_at' => 'datetime',
        'downloaded_at' => 'datetime',
        'file_size' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function exportKind(): ExportKind
    {
        return ExportKind::from($this->kind);
    }

    public function exportStatus(): GeneratedExportStatus
    {
        return GeneratedExportStatus::from($this->status);
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
