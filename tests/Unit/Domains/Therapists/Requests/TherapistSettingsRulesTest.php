<?php

declare(strict_types=1);

use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Requests\TherapistLocationRules;
use App\Domains\Therapists\Requests\TherapistReminderSettingsRules;

it('provides therapist location rules with correct constraints', function (): void {
    $rules = TherapistLocationRules::locationRules();

    expect($rules)->toHaveKeys([
        'formLocation.name',
        'formLocation.address',
        'formLocation.phone',
        'formLocation.maps_url',
        'formLocation.latitude',
        'formLocation.longitude',
        'formLocation.is_default',
    ]);

    expect($rules['formLocation.name'])->toContain('required', 'string', 'min:2', 'max:120');
    expect($rules['formLocation.address'])->toContain('nullable', 'string', 'max:500');
    expect($rules['formLocation.phone'])->toContain('nullable', 'string', 'max:40');
    expect($rules['formLocation.maps_url'])->toContain('nullable', 'url', 'max:2048');
    expect($rules['formLocation.latitude'])->toContain('nullable', 'numeric', 'between:-90,90', 'required_with:formLocation.longitude');
    expect($rules['formLocation.longitude'])->toContain('nullable', 'numeric', 'between:-180,180', 'required_with:formLocation.latitude');

    $previewRules = TherapistLocationRules::previewLocationRules();
    expect($previewRules)->toHaveKeys([
        'formPreviewLocation.address',
        'formPreviewLocation.phone',
        'formPreviewLocation.maps_url',
    ]);
});

it('provides reminder settings rules and messages', function (): void {
    $displayNameRules = TherapistReminderSettingsRules::displayNameRules();
    expect($displayNameRules)->toHaveKey('formReminderDisplayName')
        ->and($displayNameRules['formReminderDisplayName'])->toContain('nullable', 'string', 'max:255');

    $timingRules = TherapistReminderSettingsRules::timingRules();
    expect($timingRules)->toHaveKeys(['formReminderMode', 'formReminderTime']);
    expect($timingRules['formReminderTime'])->toContain(
        'required_if:formReminderMode,'.ReminderMode::FixedTime->value,
        'nullable',
        'string',
        'regex:'.TherapistReminderSettingsRules::TIME_REGEX,
    );

    $combined = TherapistReminderSettingsRules::settingsRules();
    expect($combined)->toHaveKeys([
        'formReminderDisplayName',
        'formReminderMode',
        'formReminderTime',
    ]);

    $messages = TherapistReminderSettingsRules::messages();
    expect($messages)->toHaveKeys([
        'formReminderTime.required_if',
        'formReminderTime.regex',
    ]);
});
