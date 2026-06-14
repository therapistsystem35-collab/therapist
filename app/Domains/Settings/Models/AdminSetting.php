<?php

declare(strict_types=1);

namespace App\Domains\Settings\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AdminSetting extends Model
{
    use HasFactory;

    protected $table = 'admin_settings';

    protected $fillable = [
        'maintenance_mode',
        'payment_reminder',
        'expiry_reminders',
    ];

    protected function casts(): array
    {
        return [
            'maintenance_mode' => 'boolean',
            'payment_reminder' => 'boolean',
            'expiry_reminders' => 'boolean',
        ];
    }
}
