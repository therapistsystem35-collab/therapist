<?php

namespace App\Domains\Patients\Models;

use App\Domains\Users\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientProgress extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'physio_case_id',
        'progress_date',
        'progress_note',
        'next_steps',
    ];

    protected function casts(): array
    {
        return [
            'progress_date' => 'date',
        ];
    }

    // Relationships
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function physioCase(): BelongsTo
    {
        return $this->belongsTo(PhysioCase::class);
    }
}
