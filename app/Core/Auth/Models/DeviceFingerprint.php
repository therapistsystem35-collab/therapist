<?php

declare(strict_types=1);

namespace App\Core\Auth\Models;

use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceFingerprint extends Model
{
    protected $table = 'device_fingerprints';

    protected $fillable = [
        'user_id',
        'fingerprint_hash',
        'browser_name',
        'os_name',
        'ip_address',
        'session_id',
        'last_seen_at',
    ];

    protected $casts = [
        'last_seen_at' => 'datetime',
    ];

    /**
     * Get the user that owns this device fingerprint.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope fingerprints for a specific user.
     *
     * @param  mixed  $query
     */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope active fingerprints seen within the last 30 minutes.
     *
     * @param  mixed  $query
     */
    public function scopeActive($query)
    {
        return $query->where('last_seen_at', '>=', now()->subMinutes(30));
    }

    /**
     * Count known device fingerprints for a user.
     */
    public static function countForUser(int $userId): int
    {
        return static::where('user_id', $userId)->count();
    }

    /**
     * Check whether a fingerprint is already known for the user.
     */
    public static function isKnownDevice(int $userId, string $fingerprintHash): bool
    {
        return static::where('user_id', $userId)
            ->where('fingerprint_hash', $fingerprintHash)
            ->exists();
    }

    /**
     * Clear session_id for a specific session when user logs out.
     * Keeps the device record but marks it as inactive.
     */
    public static function clearSession(string $sessionId): void
    {
        static::where('session_id', $sessionId)->update([
            'session_id' => null,
        ]);
    }

    /**
     * Clear session_id for a specific user and session pair.
     */
    public static function clearSessionForUser(int $userId, string $sessionId): void
    {
        static::where('user_id', $userId)
            ->where('session_id', $sessionId)
            ->update(['session_id' => null]);
    }
}
