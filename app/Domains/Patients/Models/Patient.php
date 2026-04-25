<?php

namespace App\Domains\Patients\Models;

use App\Domains\Users\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Patient extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'file_no',
        'physio_code',
        'full_name',
        'nationality',
        'gender',
        'date_of_birth',
        'address',
        'phone',
        'profession',
        'education_level',
        'marital_status',
        'number_of_children',
        'father_name',
        'mother_name',
        'first_visit_date',
        'referred_by',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'first_visit_date' => 'date',
            'number_of_children' => 'integer',
        ];
    }

    // Relationships
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function physioCases(): HasMany
    {
        return $this->hasMany(PhysioCase::class);
    }
}
