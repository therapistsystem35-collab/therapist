<?php

declare(strict_types=1);

namespace App\Domains\Templates\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TemplateField extends Model
{
    use HasFactory;

    protected $fillable = [
        'template_id',
        'label',
        'field_key',
        'type',
        'required',
        'option_json',
        'order_indx',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'required' => 'boolean',
            'option_json' => 'array',
            'order_indx' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * @param  Builder<TemplateField>  $query
     * @return Builder<TemplateField>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(FormAnswer::class);
    }
}
