<?php

namespace App\Domains\Patients\Models;

use App\Domains\Users\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Session extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'physio_case_id',
        'session_number',
        'session_date',
        'treatment_given',
        'patient_feedback',
        'next_session_plan',
    ];

    protected function casts(): array
    {
        return [
            'session_date' => 'date',
            'session_number' => 'integer',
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
