<?php

declare(strict_types=1);

use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Support\UnicodeIsolate;
use App\Domains\Automation\Support\WhatsAppTemplateCopy;
use App\Domains\Automation\Support\WhatsAppTemplateRenderer;

it('pins the approved reminder copy word for word', function (): void {
    $clinic = WhatsAppTemplateCopy::for(WhatsAppTemplate::AppointmentReminder);
    $private = WhatsAppTemplateCopy::for(WhatsAppTemplate::AppointmentReminderPrivate);

    expect($clinic['header'])->toBe('Appointment Reminder · تذكير بالموعد')
        ->and($clinic['footer'])->toBe('Automated message · رسالة تلقائية')
        ->and($clinic['buttons'])->toBe(['Map · الخريطة', 'Therapist · المعالج'])
        ->and($private['buttons'])->toBe(['Therapist · المعالج'])
        ->and(substr_count($clinic['body'], '{{'))->toBe(12)
        ->and(substr_count($private['body'], '{{'))->toBe(10)
        ->and($clinic['body'])->toStartWith('Hello *{{1}}*, this is a reminder that you have an appointment on *{{2}}* at *{{3}}* with *{{4}}*.')
        ->and($clinic['body'])->toContain("📍 Location: *{{5}}*\n\nPlease arrive on time.")
        ->and($private['body'])->toContain("Please be ready on time.\nFor questions or rescheduling, contact your therapist directly at *{{5}}*.")
        ->and($clinic['body'])->toEndWith("شكراً لكم،\nفريق TheraLink")
        ->and(WhatsAppTemplateCopy::version(WhatsAppTemplate::AppointmentReminder))->toBe(hash('sha256', json_encode($clinic, JSON_UNESCAPED_UNICODE)));
});

it('has no copy for templates the log does not render', function (): void {
    expect(WhatsAppTemplateCopy::for(WhatsAppTemplate::VerificationCode))->toBeNull()
        ->and((new WhatsAppTemplateRenderer)->render(WhatsAppTemplate::LoginReady, []))->toBeNull();
});

it('renders the clinic reminder with the exact values sent, isolates and bold kept', function (): void {
    $name = UnicodeIsolate::wrap('Rana Saleh');
    $values = ['Rana Saleh', 'Aug 1, 2026', '2:30 PM', 'Maya Haddad', 'Hamra Street, Beirut', '+961 70 111 111', $name, '١ آب ٢٠٢٦', '٢:٣٠ بعد الظهر', 'Maya Haddad', 'Hamra Street, Beirut', '+961 70 111 111'];

    $rendered = (new WhatsAppTemplateRenderer)->render(WhatsAppTemplate::AppointmentReminder, $values);

    expect($rendered->body)->toStartWith('Hello *Rana Saleh*, this is a reminder that you have an appointment on *Aug 1, 2026* at *2:30 PM* with *Maya Haddad*.')
        ->and($rendered->body)->toContain('📍 Location: *Hamra Street, Beirut*')
        ->and($rendered->body)->toContain('مرحباً *'.$name.'*،')
        ->and($rendered->body)->not->toContain('{{')
        ->and($rendered->buttons)->toHaveCount(2)
        ->and($rendered->version)->toBe(WhatsAppTemplateCopy::version(WhatsAppTemplate::AppointmentReminder));
});

it('renders the private reminder and leaves a placeholder visible when a value is missing', function (): void {
    $rendered = (new WhatsAppTemplateRenderer)->render(WhatsAppTemplate::AppointmentReminderPrivate, ['Rana', 'Aug 1, 2026', '2:30 PM', 'Maya', '+961 70 111 111']);

    expect($rendered->body)->toContain('contact your therapist directly at *+961 70 111 111*.')
        ->and($rendered->body)->toContain('*{{6}}*')
        ->and($rendered->body)->not->toContain('Location');
});
