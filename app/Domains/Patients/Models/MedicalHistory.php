<?php

namespace App\Domains\Patients\Models;

use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicalHistory extends Model
{
    /** @use HasFactory<\Database\Factories\MedicalHistoryFactory> */
    use HasFactory;

    protected static function newFactory(): \Database\Factories\MedicalHistoryFactory
    {
        return \Database\Factories\MedicalHistoryFactory::new();
    }

    protected $table = 'medical_history';

    protected $fillable = [
        'user_id',
        'chronic_disease',
        'allergies',
        'family_history',
        'smoking_status',
        'alchohol_use',
        'blood_type',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'chronic_disease' => 'encrypted',
            'alchohol_use' => 'encrypted',
            'notes' => 'encrypted',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'user_id', 'user_id');
    }
}
