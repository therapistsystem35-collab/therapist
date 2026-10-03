<?php

declare(strict_types=1);

namespace App\Domains\Booking\Models;

use App\Domains\Users\Models\User;
use Database\Factories\BookingBlocklistEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A phone the therapist blocked from online booking (spec 16.7, 14.5).
 *
 * Scoped per therapist. Blocked phones get the same generic message as
 * strike-limited ones, so a block is never disclosed (spec 7.2.7).
 */
class BookingBlocklistEntry extends Model
{
    /** @use HasFactory<BookingBlocklistEntryFactory> */
    use HasFactory;

    protected static function newFactory(): BookingBlocklistEntryFactory
    {
        return BookingBlocklistEntryFactory::new();
    }

    protected $table = 'booking_blocklist';

    public $timestamps = false;

    protected $fillable = [
        'therapist_id',
        'phone_hash',
        'note',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
