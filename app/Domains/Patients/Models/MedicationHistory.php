<?php

declare(strict_types=1);

namespace App\Domains\Patients\Models;

use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicationHistory extends Model
{
    /** @use HasFactory<\Database\Factories\MedicationHistoryFactory> */
    use HasFactory;

    protected static function newFactory(): \Database\Factories\MedicationHistoryFactory
    {
        return \Database\Factories\MedicationHistoryFactory::new();
    }

    protected $table = 'medication_history';

    protected $fillable = [
        'user_id',
        'medicationm_name',
        'dosage',
        'frequency',
        'start_date',
        'end_date',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'medicationm_name' => 'encrypted',
            'dosage' => 'encrypted',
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
