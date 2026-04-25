<?php

namespace App\Domains\Patients\Models;

use App\Domains\Users\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PsychologicalHealth extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'physio_case_id',
        'depression',
        'stress',
        'anxiety',
        'behavioral_notes',
    ];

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
