<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Services\AppointmentReminderTemplateResolver;
use App\Domains\Automation\Enums\WhatsAppTemplate;

it('resolves the clinic reminder to the appointment_reminder Meta template', function (): void {
    $resolved = (new AppointmentReminderTemplateResolver)->resolve(AppointmentLocationType::Clinic);

    expect($resolved->templateName)->toBe('appointment_reminder')
        ->and($resolved->metaTemplate)->toBe(WhatsAppTemplate::AppointmentReminder)
        ->and($resolved->locationType)->toBe(AppointmentLocationType::Clinic);
});

it('resolves the private reminder to the appointment_reminder_private Meta template', function (): void {
    $resolved = (new AppointmentReminderTemplateResolver)->resolve(AppointmentLocationType::Private);

    expect($resolved->templateName)->toBe('appointment_reminder_private')
        ->and($resolved->metaTemplate)->toBe(WhatsAppTemplate::AppointmentReminderPrivate)
        ->and($resolved->locationType)->toBe(AppointmentLocationType::Private);
});
