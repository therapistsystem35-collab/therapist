<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Models;

use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class Notification extends Model
{
    use HasFactory;

    protected $fillable = [
        'from_user_id',
        'to_user_id',
        'user_id',
        'type',
        'title',
        'message',
        'body',
        'read_at',
        'severity',
        'status',
    ];

    protected $casts = [
        'read_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->whereNull('read_at')
                ->orWhere('status', 'unread');
        });
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    public function scopeInDateRange(Builder $query, ?Carbon $from, ?Carbon $to): Builder
    {
        return $query
            ->when($from, fn (Builder $q): Builder => $q->where('created_at', '>=', $from))
            ->when($to, fn (Builder $q): Builder => $q->where('created_at', '<=', $to));
    }

    public function isUnread(): bool
    {
        if ($this->read_at !== null) {
            return false;
        }

        return $this->status === 'unread' || $this->status === null;
    }

    public function displayBody(): string
    {
        return (string) ($this->body ?? $this->message ?? '');
    }

    public function recipientUserId(): int
    {
        return (int) ($this->user_id ?? $this->to_user_id);
    }
}
