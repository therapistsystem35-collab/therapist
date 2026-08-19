<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Services\AppointmentReminderTemplateResolver;
use App\Domains\Automation\Exceptions\MessageDeliveryException;

beforeEach(function (): void {
    config([
        'services.twilio.whatsapp_appointment_reminder_template' => 'HXfea8bae2f376b88e6c789c5d7b207e7a',
        'services.twilio.whatsapp_appointment_reminder_private_template' => 'HX9d4f143b8247ede750a24492396b45ab',
    ]);
});

it('resolves the clinic template SID and name', function (): void {
    $resolved = (new AppointmentReminderTemplateResolver)->resolve(AppointmentLocationType::Clinic);

    expect($resolved->contentSid)->toBe('HXfea8bae2f376b88e6c789c5d7b207e7a')
        ->and($resolved->templateName)->toBe('theralink_appointment_reminder')
        ->and($resolved->locationType)->toBe(AppointmentLocationType::Clinic);
});

it('resolves the private template SID and name', function (): void {
    $resolved = (new AppointmentReminderTemplateResolver)->resolve(AppointmentLocationType::Private);

    expect($resolved->contentSid)->toBe('HX9d4f143b8247ede750a24492396b45ab')
        ->and($resolved->templateName)->toBe('theralink_appointment_reminder_private')
        ->and($resolved->locationType)->toBe(AppointmentLocationType::Private);
});

it('throws when the clinic template SID is empty', function (): void {
    config(['services.twilio.whatsapp_appointment_reminder_template' => '']);

    expect(fn () => (new AppointmentReminderTemplateResolver)->resolve(AppointmentLocationType::Clinic))
        ->toThrow(MessageDeliveryException::class, 'clinic appointment reminder content template SID is not configured');
});

it('throws when the clinic template SID is blank', function (): void {
    config(['services.twilio.whatsapp_appointment_reminder_template' => '   ']);

    expect(fn () => (new AppointmentReminderTemplateResolver)->resolve(AppointmentLocationType::Clinic))
        ->toThrow(MessageDeliveryException::class, 'clinic appointment reminder content template SID is not configured');
});

it('throws when the private template SID is empty', function (): void {
    config(['services.twilio.whatsapp_appointment_reminder_private_template' => '']);

    expect(fn () => (new AppointmentReminderTemplateResolver)->resolve(AppointmentLocationType::Private))
        ->toThrow(MessageDeliveryException::class, 'private appointment reminder content template SID is not configured');
});

it('throws when the private template SID is blank', function (): void {
    config(['services.twilio.whatsapp_appointment_reminder_private_template' => "\t"]);

    expect(fn () => (new AppointmentReminderTemplateResolver)->resolve(AppointmentLocationType::Private))
        ->toThrow(MessageDeliveryException::class, 'private appointment reminder content template SID is not configured');
});

it('does not fall back to the clinic SID when the private SID is missing', function (): void {
    config(['services.twilio.whatsapp_appointment_reminder_private_template' => '']);

    expect(fn () => (new AppointmentReminderTemplateResolver)->resolve(AppointmentLocationType::Private))
        ->toThrow(MessageDeliveryException::class);
});

it('returns clinic metadata without throwing when resolveMetadata is called with configured clinic SID', function (): void {
    $metadata = (new AppointmentReminderTemplateResolver)->resolveMetadata(AppointmentLocationType::Clinic);

    expect($metadata->contentSid)->toBe('HXfea8bae2f376b88e6c789c5d7b207e7a')
        ->and($metadata->templateName)->toBe('theralink_appointment_reminder')
        ->and($metadata->locationType)->toBe(AppointmentLocationType::Clinic);
});

it('returns private metadata without throwing when resolveMetadata is called with configured private SID', function (): void {
    $metadata = (new AppointmentReminderTemplateResolver)->resolveMetadata(AppointmentLocationType::Private);

    expect($metadata->contentSid)->toBe('HX9d4f143b8247ede750a24492396b45ab')
        ->and($metadata->templateName)->toBe('theralink_appointment_reminder_private')
        ->and($metadata->locationType)->toBe(AppointmentLocationType::Private);
});

it('returns empty clinic contentSid from resolveMetadata without throwing when clinic SID is missing', function (): void {
    config(['services.twilio.whatsapp_appointment_reminder_template' => '']);

    $metadata = (new AppointmentReminderTemplateResolver)->resolveMetadata(AppointmentLocationType::Clinic);

    expect($metadata->contentSid)->toBe('')
        ->and($metadata->templateName)->toBe('theralink_appointment_reminder')
        ->and($metadata->locationType)->toBe(AppointmentLocationType::Clinic);
});

it('returns empty private contentSid from resolveMetadata without throwing when private SID is missing', function (): void {
    config(['services.twilio.whatsapp_appointment_reminder_private_template' => '']);

    $metadata = (new AppointmentReminderTemplateResolver)->resolveMetadata(AppointmentLocationType::Private);

    expect($metadata->contentSid)->toBe('')
        ->and($metadata->templateName)->toBe('theralink_appointment_reminder_private')
        ->and($metadata->locationType)->toBe(AppointmentLocationType::Private);
});
