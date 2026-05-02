<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Models;

use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TherapistProfile extends Model
{
    /** @use HasFactory<\Database\Factories\TherapistProfileFactory> */
    use HasFactory;

    protected static function newFactory(): \Database\Factories\TherapistProfileFactory
    {
        return \Database\Factories\TherapistProfileFactory::new();
    }

    /**
     * @return list<string>
     */
    public static function allowedTypes(): array
    {
        return config('therapist.therapist_profile_types', []);
    }

    protected $fillable = [
        'user_id',
        'fullname',
        'type',
        'license_nb',
        'lisence_expiry',
        'phone',
        'dob',
        'highest_degree',
        'university',
        'years_experience',
        'clinic_name',
        'clinic_address',
    ];

    protected function casts(): array
    {
        return [
            'lisence_expiry' => 'date',
            'dob' => 'date',
            'years_experience' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
