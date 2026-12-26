<?php

declare(strict_types=1);

namespace App\Domains\Exports\Models;

use App\Domains\Exports\Enums\PhysioExportType;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PhysioExportRequest extends Model
{
    protected $fillable = [
        'therapist_id',
        'requested_by',
        'export_type',
        'payload',
        'status',
        'requested_at',
        'generated_at',
        'expires_at',
        'r2_path',
        'file_name',
        'mime_type',
        'failure_reason',
    ];

    protected function casts(): array
    {
        return [
            'export_type' => PhysioExportType::class,
            'payload' => 'array',
            'status' => TherapistExportStatus::class,
            'requested_at' => 'datetime',
            'generated_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requestedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function isReadyAndNotExpired(): bool
    {
        return $this->status === TherapistExportStatus::Ready
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
