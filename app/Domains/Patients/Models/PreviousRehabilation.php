<?php

namespace App\Domains\Patients\Models;

use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PreviousRehabilation extends Model
{
    use HasFactory;

    protected $table = 'previous_rehabilation';

    protected $fillable = [
        'user_id',
        'condition',
        'treatment_type',
        'duration',
        'clinic',
        'notes',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'user_id', 'user_id');
    }
}
