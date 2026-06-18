<?php

declare(strict_types=1);

namespace App\Domains\Patients\Models;

use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GuardianPatient extends Model
{
    /** @use HasFactory<\Database\Factories\GuardianPatientFactory> */
    use HasFactory;

    protected static function newFactory(): \Database\Factories\GuardianPatientFactory
    {
        return \Database\Factories\GuardianPatientFactory::new();
    }

    protected $fillable = [
        'guardian_user_id',
        'patient_id',
        'relationship',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    public function guardianUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guardian_user_id');
    }
}
