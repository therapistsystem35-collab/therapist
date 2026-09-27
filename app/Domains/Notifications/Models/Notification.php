<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Models;

use App\Domains\Notifications\Enums\Clinical\ClinicalNotificationType;
use App\Domains\Notifications\Enums\Discipline\PhysioNotificationType;
use App\Domains\Notifications\Enums\NotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Users\Models\User;
use Database\Factories\NotificationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class Notification extends Model
{
    /** @use HasFactory<NotificationFactory> */
    use HasFactory;

    protected static function newFactory(): NotificationFactory
    {
        return NotificationFactory::new();
    }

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
        'metadata',
    ];

    protected $casts = [
        'read_at' => 'datetime',
        'metadata' => 'array',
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
        return trim((string) ($this->body ?? $this->message ?? ''));
    }

    public function displayTypeLabel(): string
    {
        $resolved = $this->resolveNotificationType();

        if ($resolved instanceof NotificationType) {
            return $resolved->label();
        }

        return Str::headline(str_replace('_', ' ', (string) $this->type));
    }

    public function displaySenderName(): string
    {
        if ($this->shouldDisplaySystemSenderName()) {
            return 'TheraLink';
        }

        return $this->fromUser?->fullName() ?: $this->displayTypeLabel();
    }

    public function displayCategory(): string
    {
        if ($this->type === 'security') {
            return 'System';
        }

        if (SystemNotificationType::tryFrom((string) $this->type) !== null) {
            return 'System';
        }

        return 'Activity';
    }

    public function recipientUserId(): int
    {
        return (int) ($this->user_id ?? $this->to_user_id);
    }

    private function resolveNotificationType(): ?NotificationType
    {
        return SystemNotificationType::tryFrom((string) $this->type)
            ?? ClinicalNotificationType::tryFrom((string) $this->type)
            ?? PhysioNotificationType::tryFrom((string) $this->type);
    }

    private function shouldDisplaySystemSenderName(): bool
    {
        $type = (string) $this->type;

        if ($type === 'security') {
            return true;
        }

        if (ClinicalNotificationType::tryFrom($type) !== null) {
            return true;
        }

        $systemType = SystemNotificationType::tryFrom($type);

        if ($systemType === null) {
            return false;
        }

        return in_array($systemType, [
            SystemNotificationType::STORAGE_80,
            SystemNotificationType::STORAGE_95,
            SystemNotificationType::STORAGE_FULL,
            SystemNotificationType::PATIENT_LIMIT_REACHED,
            SystemNotificationType::SUB_EXPIRY_7D,
            SystemNotificationType::SUB_EXPIRY_1D,
            SystemNotificationType::SUB_EXPIRED,
            SystemNotificationType::THERAPIST_CREATION_POST_COMMIT_FAILED,
            SystemNotificationType::THERAPIST_ACTIVATION_MESSAGE_FAILED,
            SystemNotificationType::ADDON_EXPIRY_1D,
            SystemNotificationType::EXPORT_READY,
            SystemNotificationType::EXPORT_FAILED,
            SystemNotificationType::BACKUP_FAILED,
        ], true);
    }
}
