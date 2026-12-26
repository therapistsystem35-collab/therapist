<?php

declare(strict_types=1);

namespace App\Domains\Templates\Models;

use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Template extends Model
{
    use HasFactory;

    protected $attributes = [
        'status' => 'published',
        'allows_repeat' => true,
    ];

    protected $fillable = [
        'user_id',
        'name',
        'desc',
        'is_default',
        'type',
        'status',
        'applies_to_case',
        'applies_to_session',
        'is_active',
        'allows_repeat',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'allows_repeat' => 'boolean',
            'applies_to_case' => 'boolean',
            'applies_to_session' => 'boolean',
            'type' => TemplateType::class,
            'status' => TemplatePublicationStatus::class,
        ];
    }

    /**
     * @param  Builder<Template>  $query
     * @return Builder<Template>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', TemplatePublicationStatus::Published->value);
    }

    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }

    /**
     * @param  Builder<Template>  $query
     * @return Builder<Template>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<TemplateField, $this> */
    public function fields(): HasMany
    {
        return $this->hasMany(TemplateField::class);
    }

    /** @return HasMany<FormEntry, $this> */
    public function formEntries(): HasMany
    {
        return $this->hasMany(FormEntry::class);
    }
}
