<?php

declare(strict_types=1);

namespace App\Domains\Templates\Models;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Templates\Enums\TemplateLevel;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Template extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'desc',
        'is_default',
        'type',
        'level',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'type' => TemplateType::class,
            'level' => TemplateLevel::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function fields(): HasMany
    {
        return $this->hasMany(TemplateField::class);
    }

    public function injuries(): HasMany
    {
        return $this->hasMany(Injury::class);
    }

    public function formEntries(): HasMany
    {
        return $this->hasMany(FormEntry::class);
    }
}
