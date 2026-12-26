<?php

declare(strict_types=1);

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
        'since',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'since' => 'date',
            'chronic_disease' => 'encrypted',
            'allergies' => 'encrypted',
            'notes' => 'encrypted',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'user_id', 'user_id');
    }
}
