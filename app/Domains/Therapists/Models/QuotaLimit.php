<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Models;

use App\Domains\Users\Models\User;
use Database\Factories\QuotaLimitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotaLimit extends Model
{
    /** @use HasFactory<QuotaLimitFactory> */
    use HasFactory;

    protected $fillable = [
        'therapist_id',
        'number',
        'type',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
        ];
    }

    protected static function newFactory(): QuotaLimitFactory
    {
        return QuotaLimitFactory::new();
    }

    /** @return BelongsTo<User, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }
}
