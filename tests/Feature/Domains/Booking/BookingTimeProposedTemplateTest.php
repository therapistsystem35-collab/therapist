<?php

declare(strict_types=1);

use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Support\WhatsAppTemplatePayloadBuilder;
use App\Domains\Booking\Enums\BookingPatientMessage;
use App\Domains\Booking\Services\BookingPatientMessageBuilder;
use App\Domains\Booking\Services\BookingTokenService;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

/** @return array<string, mixed> the template entry of docs/whatsapp-booking-templates.json */
function proposedDoc(): array
{
    $docs = json_decode((string) file_get_contents(base_path('docs/whatsapp-booking-templates.json')), true, flags: JSON_THROW_ON_ERROR);

    return collect($docs)->firstWhere('name', 'booking_time_proposed');
}

it('builds booking_time_proposed with ten variables in order, Arabic digits in the Arabic half', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location, '71 123 456', 'Rami Khoury');
    $message = app(BookingPatientMessageBuilder::class)->build(BookingPatientMessage::TimeProposed, $request, null, $location, 'Rami', '2026-11-05', '11:30');
    $body = $message->bodyParameters;

    expect($body)->toHaveCount(10)
        ->and($body[0])->toBe('Rami')
        ->and($body[1])->toBe('Nov 5, 2026')
        ->and($body[2])->toBe('11:30 AM')
        ->and($body[3])->toStartWith('Dr.')
        ->and($body[5])->toContain('Rami')
        ->and($body[6])->toContain('تشرين الثاني')->toContain('٥')->toContain('٢٠٢٦')->not->toMatch('/[0-9]/')
        ->and($body[7])->toContain('١١:٣٠')->not->toMatch('/[0-9]/')
        ->and($body[8])->toContain('د.')
        ->and($body[9])->toContain($body[4]);

    foreach ($body as $value) {
        expect($value)->not->toContain("\n");
    }
});

it('sends the manage token as url button parameters at index 0 and 1, never a full URL', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    $message = app(BookingPatientMessageBuilder::class)->build(BookingPatientMessage::TimeProposed, $request, null, $location, 'Rami', '2026-11-05', '11:30');
    $token = app(BookingTokenService::class)->forRequest((string) $request->uuid);

    expect($message->buttonParameters)->toBe([0 => $token, 1 => $token]);

    $buttons = collect(app(WhatsAppTemplatePayloadBuilder::class)->build('96171123456', $message, $message->bodyParameters)['template']['components'])->where('type', 'button')->values();

    expect($buttons)->toHaveCount(2)
        ->and($buttons[0]['sub_type'])->toBe('url')->and($buttons[0]['index'])->toBe('0')->and($buttons[0]['parameters'][0]['text'])->toBe($token)
        ->and($buttons[1]['sub_type'])->toBe('url')->and($buttons[1]['index'])->toBe('1')->and($buttons[1]['parameters'][0]['text'])->toBe($token);
});

it('declares the accept and reject URL buttons and no directions, no phone button', function (): void {
    expect(WhatsAppTemplate::BookingTimeProposed->buttonUrls())->toBe([
        0 => 'https://theralink.cloud/booking/accept/{{1}}',
        1 => 'https://theralink.cloud/booking/reject/{{1}}',
    ]);
});

it('writes the approved copy in the docs JSON: header, both halves, footer, two buttons, no hours', function (): void {
    $doc = proposedDoc();
    $body = $doc['body'];

    expect($doc['header'])->toBe('Time Change Request · طلب تغيير الموعد')
        ->and($doc['footer'])->toBe('Automated message · رسالة تلقائية')
        ->and(array_column($doc['buttons'], 'text'))->toBe(['Accept | قبول', 'Reject | رفض'])
        ->and($body)->toContain("Hello {{1}}, the therapist suggested a new time for your appointment request.\n\nDate: {{2}}\nTime: {{3}}\nTherapist: {{4}}\n📍 Location: {{5}}\n\nTap Accept to confirm this time, or Reject to cancel your request. Please reply as soon as possible. If we don't hear from you in time, the request will be rejected.\n\nThank you, TheraLink Team")
        ->and($body)->toContain("مرحباً {{6}}، اقترح المعالج وقتاً جديداً لطلب موعدك.\n\nالتاريخ: {{7}}\nالوقت: {{8}}\nالمعالج: {{9}}\n📍 المكان: {{10}}\n\nاضغط قبول لتأكيد هذا الموعد، أو رفض لإلغاء طلبك. يرجى الرد في أسرع وقت. إذا لم نتلقَّ ردك في الوقت المناسب، سيتم رفض الطلب.\n\nشكراً لكم، فريق TheraLink")
        ->and($body)->toContain("\n____")
        ->and($body)->not->toMatch('/\bhours?\b|ساعة|ساعات/u')
        ->and($body)->not->toContain('{{11}}')
        ->and(json_encode($doc))->not->toContain('Directions');
})->skip(fn (): bool => ! is_file(base_path('docs/whatsapp-booking-templates.json')), 'docs/whatsapp-booking-templates.json is local only (docs/ is not committed).');

it('shows the new body and both buttons in the fake inbox catalog, without Directions', function (): void {
    $catalog = json_decode((string) file_get_contents(base_path('docker/fake-whatsapp/catalog.json')), true, flags: JSON_THROW_ON_ERROR);
    $entry = collect($catalog)->firstWhere('name', 'booking_time_proposed');

    expect((array) $entry['urls'])->toBe([
        '0' => 'https://theralink.cloud/booking/accept/{{1}}',
        '1' => 'https://theralink.cloud/booking/reject/{{1}}',
    ]);

    // The fake inbox merges the docs JSON (copy) with the catalog (URLs), as server.py templates() does.
    $merged = [...proposedDoc(), ...$entry];

    expect($merged['body'])->toContain('Tap Accept to confirm this time')->toContain('اضغط قبول')
        ->and(array_column($merged['buttons'], 'text'))->toBe(['Accept | قبول', 'Reject | رفض'])
        ->and(json_encode($merged, JSON_UNESCAPED_UNICODE))->not->toContain('Directions')->not->toContain('الاتجاهات');
})->skip(fn (): bool => ! is_file(base_path('docker/fake-whatsapp/catalog.json')) || ! is_file(base_path('docs/whatsapp-booking-templates.json')), 'The fake WhatsApp inbox catalog and the docs JSON are local only.');

it('leaves booking_changed as the confirmed appointment moved notice with its own buttons', function (): void {
    expect(WhatsAppTemplate::BookingChanged->buttonUrls())->toBe([
        0 => 'https://theralink.cloud/map/{{1}}',
        1 => 'https://theralink.cloud/booking/{{1}}',
    ]);
});
