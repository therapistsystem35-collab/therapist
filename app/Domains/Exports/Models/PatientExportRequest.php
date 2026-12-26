<?php

declare(strict_types=1);

namespace App\Domains\Exports\Models;

use App\Domains\Exports\Enums\PatientExportType;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientExportRequest extends Model
{
    protected $fillable = [
        'patient_user_id',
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
            'export_type' => PatientExportType::class,
            'payload' => 'array',
            'status' => TherapistExportStatus::class,
            'requested_at' => 'datetime',
            'generated_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function patientUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_user_id');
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
