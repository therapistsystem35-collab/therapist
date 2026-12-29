<?php

declare(strict_types=1);

namespace App\Domains\Exports\Models;

use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TherapistExportRequest extends Model
{
    protected $fillable = [
        'therapist_id',
        'requested_by',
        'status',
        'requested_at',
        'generated_at',
        'expires_at',
        'r2_path',
        'download_token',
        'patient_count',
        'failure_reason',
        'progress_percent',
        'current_step',
        'patients_processed',
        'total_patients',
        'export_started_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => TherapistExportStatus::class,
            'requested_at' => 'datetime',
            'generated_at' => 'datetime',
            'expires_at' => 'datetime',
            'patient_count' => 'integer',
            'progress_percent' => 'integer',
            'patients_processed' => 'integer',
            'total_patients' => 'integer',
            'export_started_at' => 'datetime',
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
