<?php

namespace App\Domains\Templates\Models;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Template extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (Template $template): void {
            if ($template->is_default) {
                $template->therapist_id = null;
            }
        });
    }

    protected $fillable = [
        'therapist_id',
        'name',
        'desc',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    public function fields(): HasMany
    {
        return $this->hasMany(TemplateField::class);
    }

    public function injuries(): HasMany
    {
        return $this->hasMany(Injury::class);
    }

}
