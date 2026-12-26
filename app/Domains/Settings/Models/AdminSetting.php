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
        'plans_purchase_enabled',
        'whatsapp_reminders_enabled',
        'login_turnstile_enabled',
        'online_booking_enabled',
        'whatsapp_messaging_limit',
        'whatsapp_quality_rating',
        'whatsapp_account_checked_at',
        'payment_reminder',
        'expiry_reminders',
        'activation_sends_per_therapist_per_hour',
        'activation_sends_per_patient_per_15min',
    ];

    protected function casts(): array
    {
        return [
            'maintenance_mode' => 'boolean',
            'plans_purchase_enabled' => 'boolean',
            'whatsapp_reminders_enabled' => 'boolean',
            'login_turnstile_enabled' => 'boolean',
            'online_booking_enabled' => 'boolean',
            'whatsapp_messaging_limit' => 'integer',
            'whatsapp_account_checked_at' => 'datetime',
            'payment_reminder' => 'boolean',
            'expiry_reminders' => 'boolean',
            'activation_sends_per_therapist_per_hour' => 'integer',
            'activation_sends_per_patient_per_15min' => 'integer',
        ];
    }
}
