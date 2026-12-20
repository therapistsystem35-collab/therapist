<?php

declare(strict_types=1);

use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Requests\TherapistLocationRules;
use App\Domains\Therapists\Requests\TherapistReminderSettingsRules;

it('provides therapist location rules with correct constraints', function (): void {
    $rules = TherapistLocationRules::rules();

    expect($rules)->toHaveKeys(['name', 'address', 'phone', 'maps_url', 'latitude', 'longitude', 'is_default']);

    expect($rules['name'])->toContain('required', 'string', 'min:2', 'max:120');
    expect($rules['address'])->toContain('nullable', 'string', 'max:500');
    expect($rules['phone'])->toContain('nullable', 'string', 'max:40');
    expect($rules['maps_url'])->toContain('nullable', 'url', 'max:2048');
    expect($rules['latitude'])->toContain('nullable', 'numeric', 'between:-90,90');
    expect($rules['longitude'])->toContain('nullable', 'numeric', 'between:-180,180');
});

it('provides reminder settings rules and messages', function (): void {
    $displayNameRules = TherapistReminderSettingsRules::displayNameRules();
    expect($displayNameRules)->toHaveKey('reminder_display_name')
        ->and($displayNameRules['reminder_display_name'])->toContain('nullable', 'string', 'max:255');

    $timingRules = TherapistReminderSettingsRules::timingRules();
    expect($timingRules)->toHaveKeys(['reminder_mode', 'reminder_time']);
    expect($timingRules['reminder_time'])->toContain(
        'required_if:reminder_mode,'.ReminderMode::FixedTime->value,
        'nullable',
        'string',
        'regex:'.TherapistReminderSettingsRules::TIME_REGEX,
    );

    $combined = TherapistReminderSettingsRules::settingsRules();
    expect($combined)->toHaveKeys([
        'reminder_display_name',
        'reminder_mode',
        'reminder_time',
    ]);

    $messages = TherapistReminderSettingsRules::messages();
    expect($messages)->toHaveKeys([
        'reminder_time.required_if',
        'reminder_time.regex',
    ]);
});
