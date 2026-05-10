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
        'system_name',
        'brand_logo_url',
        'primary_color',
        'time_zone',
        'session_timeout',
        'maintenance_mode',
        'email_signature',
        'max_upload_size',
        'allowed_file_types',
        'payment_reminder',
        'expiry_reminders',
    ];

    protected function casts(): array
    {
        return [
            'session_timeout' => 'integer',
            'max_upload_size' => 'integer',
            'maintenance_mode' => 'boolean',
            'payment_reminder' => 'boolean',
            'expiry_reminders' => 'boolean',
            'allowed_file_types' => 'array',
        ];
    }
}
