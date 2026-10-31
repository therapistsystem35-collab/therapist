<?php

declare(strict_types=1);

use App\Domains\Appointments\Services\AppointmentReminderService;
use App\Domains\Automation\Support\WhatsAppVariableSanitizer;
use Illuminate\Support\Str;

/*
|--------------------------------------------------------------------------
| WhatsAppVariableSanitizer
|--------------------------------------------------------------------------
|
| Extracted from AppointmentReminderService. Reminders call it without a cap, and their output must
| stay byte for byte what the old private method produced.
|
*/

/**
 * The reminder code before the extraction, copied verbatim, as the byte for byte reference.
 */
function legacySanitizeReminderVariables(array $variables, bool $clinic): array
{
    $fallbacks = [
        '1' => 'Patient',
        '2' => 'soon',
        '3' => 'soon',
        '4' => 'Therapist',
        '5' => $clinic ? 'Clinic location' : 'Contact your clinic',
        '6' => 'Contact your clinic',
    ];

    $clean = [];

    foreach ($variables as $key => $value) {
        $key = (string) $key;
        $text = trim(str_replace(["\r", "\n", "\t"], ' ', (string) $value));
        $collapsed = preg_replace('/ {5,}/', '    ', $text);
        $text = is_string($collapsed) ? $collapsed : $text;
        $clean[$key] = $text !== '' ? $text : ($fallbacks[$key] ?? 'n/a');
    }

    return $clean;
}

it('produces byte identical output to the old reminder sanitizer for every kind of input', function (): void {
    $samples = [
        '', ' ', "  \t\n ", 'Plain', "Line one\nLine two", "Tab\tseparated", "Win\r\nbreak", 'a     b', 'a      b       c', str_repeat('x', 500),
        "  padded  \n", 'عيادة الحمرا', "عيادة\nالحمرا", '0', 'null', "Street 5,\n\n   Floor 2", str_repeat(' ', 30).'x'.str_repeat(' ', 30), 123, 4.5,
    ];

    srand(7);
    for ($i = 0; $i < 300; $i++) {
        $pieces = ['a', 'b ', '  ', "\n", "\t", "\r", '     ', 'é', 'ع', '1', ' '];
        $s = '';
        for ($j = 0, $n = rand(0, 14); $j < $n; $j++) {
            $s .= $pieces[array_rand($pieces)];
        }
        $samples[] = $s;
    }

    $sanitizer = new WhatsAppVariableSanitizer;

    foreach ([true, false] as $clinic) {
        $fallbacks = ['1' => 'Patient', '2' => 'soon', '3' => 'soon', '4' => 'Therapist', '5' => $clinic ? 'Clinic location' : 'Contact your clinic', '6' => 'Contact your clinic'];

        foreach (array_chunk($samples, 6) as $chunk) {
            $variables = array_combine(['1', '2', '3', '4', '5', '6', '7'], array_pad($chunk, 7, 'x'));

            expect($sanitizer->sanitize($variables, $fallbacks, maxLength: null))->toBe(legacySanitizeReminderVariables($variables, $clinic));
        }
    }
});

it('produces the same reminder variables through the service as before the extraction', function (): void {
    reminderBootstrapTestClock();
    $channel = reminderBindRecordingChannel();
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $appointment = reminderAppointment($therapist, $patient, ['date' => '2026-07-22', 'time' => '10:05:00', 'location_type' => 'clinic', 'reminder_job_id' => $jobId]);
    $appointment->therapistLocation?->update(['address' => "Street 5,\n\n     Floor 2"]);

    app(AppointmentReminderService::class)->send($appointment->id, $jobId, 1);
    $variables = $channel->messages[0]->variables;

    expect($variables)->each->not->toContain("\n")->not->toContain("\t")
        ->and($variables['1'])->not->toBe('')
        ->and(array_map('strval', array_keys($variables)))->toBe(['1', '2', '3', '4', '5', '6']);
});

it('caps each variable at 200 characters by default and leaves short ones alone', function (): void {
    $sanitizer = new WhatsAppVariableSanitizer;

    $clean = $sanitizer->sanitize(['1' => str_repeat('ع', 300), '2' => 'short', '3' => str_repeat('a', 200), '4' => str_repeat('a', 201)]);

    expect(mb_strlen($clean['1']))->toBe(200)
        ->and($clean['2'])->toBe('short')
        ->and(mb_strlen($clean['3']))->toBe(200)
        ->and(mb_strlen($clean['4']))->toBe(200);
});

it('trims after the cap and uses the fallback for an empty variable', function (): void {
    $sanitizer = new WhatsAppVariableSanitizer;

    $clean = $sanitizer->sanitize(['1' => str_repeat('a', 199).' b', '2' => "\n\t ", '9' => ''], ['2' => 'soon']);

    expect($clean['1'])->toBe(str_repeat('a', 199))
        ->and($clean['2'])->toBe('soon')
        ->and($clean['9'])->toBe('n/a');
});

it('keeps the Unicode isolate pair around an Arabic half value, cleaning only the inside', function (): void {
    $fsi = "\u{2068}";
    $pdi = "\u{2069}";
    $sanitizer = new WhatsAppVariableSanitizer;

    $clean = $sanitizer->sanitize([
        'address' => $fsi."123 Hamra Street,\nBeirut ".$pdi,
        'phone' => $fsi.'+961 70 111 111'.$pdi,
        'empty' => $fsi.'  '.$pdi,
        'long' => $fsi.str_repeat('a', 205).$pdi,
        'plain' => '+961 70 111 111',
    ], ['empty' => 'تواصل مع عيادتك']);

    expect($clean['address'])->toBe($fsi.'123 Hamra Street, Beirut'.$pdi)
        ->and($clean['phone'])->toBe($fsi.'+961 70 111 111'.$pdi)
        ->and($clean['empty'])->toBe($fsi.'تواصل مع عيادتك'.$pdi)
        ->and($clean['long'])->toBe($fsi.str_repeat('a', 200).$pdi)
        ->and($clean['plain'])->toBe('+961 70 111 111');
});
