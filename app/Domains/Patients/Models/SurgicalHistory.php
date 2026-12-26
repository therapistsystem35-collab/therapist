<?php

declare(strict_types=1);

namespace App\Domains\Patients\Models;

use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SurgicalHistory extends Model
{
    /** @use HasFactory<\Database\Factories\SurgicalHistoryFactory> */
    use HasFactory;

    protected static function newFactory(): \Database\Factories\SurgicalHistoryFactory
    {
        return \Database\Factories\SurgicalHistoryFactory::new();
    }

    protected $table = 'surgical_history';

    protected $fillable = [
        'user_id',
        'surgery_name',
        'surgery_date',
        'hospital',
        'surgeon',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'surgery_date' => 'date',
            'surgery_name' => 'encrypted',
            'hospital' => 'encrypted',
            'surgeon' => 'encrypted',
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
