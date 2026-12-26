<?php

declare(strict_types=1);

namespace App\Domains\Patients\Models;

use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PreviousRehabilation extends Model
{
    /** @use HasFactory<\Database\Factories\PreviousRehabilitationFactory> */
    use HasFactory;

    protected static function newFactory(): \Database\Factories\PreviousRehabilitationFactory
    {
        return \Database\Factories\PreviousRehabilitationFactory::new();
    }

    protected $table = 'previous_rehabilation';

    protected $fillable = [
        'user_id',
        'condition',
        'treatment_type',
        'duration',
        'clinic',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'condition' => 'encrypted',
            'clinic' => 'encrypted',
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
