<?php

namespace App\Domains\Patients\Models;

use App\Domains\Users\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SurgicalHistory extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'physio_case_id',
        'surgery_description',
        'surgery_date',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'surgery_date' => 'date',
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
