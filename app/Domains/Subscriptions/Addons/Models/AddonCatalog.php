<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AddonCatalog extends Model
{
    protected $table = 'addon_catalog';

    protected $fillable = [
        'addon_key',
        'name',
        'price',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'float',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<TherapistAddon, $this> */
    public function therapistAddons(): HasMany
    {
        return $this->hasMany(TherapistAddon::class, 'addon_catalog_id');
    }
}
