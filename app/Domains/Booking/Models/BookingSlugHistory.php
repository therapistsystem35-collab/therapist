<?php

declare(strict_types=1);

namespace App\Domains\Booking\Models;

use App\Domains\Users\Models\User;
use Database\Factories\BookingSlugHistoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A retired booking slug (spec 16.2, 5.3). Append-only; `updated_at` is unused.
 */
class BookingSlugHistory extends Model
{
    /** @use HasFactory<BookingSlugHistoryFactory> */
    use HasFactory;

    protected static function newFactory(): BookingSlugHistoryFactory
    {
        return BookingSlugHistoryFactory::new();
    }

    protected $table = 'booking_slug_history';

    public const string MODE_REDIRECT = 'redirect';

    public const string MODE_DEAD = 'dead';

    public $timestamps = false;

    protected $fillable = [
        'therapist_id',
        'slug',
        'mode',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    public function redirects(): bool
    {
        return $this->mode === self::MODE_REDIRECT;
    }
}
