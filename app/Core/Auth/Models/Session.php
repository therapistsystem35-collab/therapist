<?php

namespace App\Core\Auth\Models;

use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;

class Session extends Model
{
    protected $table = 'sessions';

    // sessions table has no created_at/updated_at
    public $timestamps = false;

    // session id is a string not an integer
    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id',
        'user_id',
        'ip_address',
        'user_agent',
        'payload',
        'last_activity',
    ];

    protected $casts = [
        'last_activity' => 'integer',
    ];

    // relationship → belongs to a user
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // scope → get only active sessions
    public function scopeActive($query)
    {
        $lifetime = config('session.lifetime') * 60;

        return $query->where('last_activity', '>=', now()->timestamp - $lifetime);
    }

    // scope → get sessions for a specific user
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }
}
