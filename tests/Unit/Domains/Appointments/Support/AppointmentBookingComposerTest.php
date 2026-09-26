<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Support\AppointmentBookingComposer;

it('composes 12-hour fields into 24-hour clock including noon and midnight', function (): void {
    expect(AppointmentBookingComposer::composeTime24('12', '00', 'AM'))->toBe('00:00')
        ->and(AppointmentBookingComposer::composeTime24('12', '00', 'PM'))->toBe('12:00')
        ->and(AppointmentBookingComposer::composeTime24('9', '05', 'AM'))->toBe('09:05')
        ->and(AppointmentBookingComposer::composeTime24('2', '30', 'PM'))->toBe('14:30');
});

it('normalizes hour and minute clamps without rewriting period', function (): void {
    expect(AppointmentBookingComposer::normalizeAmPmFields('0', '99', 'xx'))->toBe([
        'hour' => '1',
        'minute' => '59',
        'period' => 'xx',
    ])->and(AppointmentBookingComposer::normalizeAmPmFields('15', '', 'pm'))->toBe([
        'hour' => '12',
        'minute' => '00',
        'period' => 'pm',
    ])->and(AppointmentBookingComposer::normalizeAmPmFields('abc', 'def', 'AM'))->toBe([
        'hour' => '9',
        'minute' => '00',
        'period' => 'AM',
    ]);
});

it('normalizes period toggles to AM or PM', function (): void {
    expect(AppointmentBookingComposer::normalizePeriod('pm'))->toBe('PM')
        ->and(AppointmentBookingComposer::normalizePeriod(' PM '))->toBe('PM')
        ->and(AppointmentBookingComposer::normalizePeriod('am'))->toBe('AM')
        ->and(AppointmentBookingComposer::normalizePeriod('xx'))->toBe('AM');
});

it('treats unrecognized periods as AM when composing 24-hour time', function (): void {
    expect(AppointmentBookingComposer::composeTime24('9', '00', 'XX'))->toBe('09:00')
        ->and(AppointmentBookingComposer::composeTime24('2', '30', 'pm'))->toBe('14:30');
});

it('round-trips fieldsFromTime24 through composeTime24', function (string $time24): void {
    $fields = AppointmentBookingComposer::fieldsFromTime24($time24);

    expect($fields['time24'])->toBe($time24)
        ->and(AppointmentBookingComposer::composeTime24(
            $fields['hour'],
            $fields['minute'],
            $fields['period'],
        ))->toBe($time24);
})->with(['00:00', '09:00', '12:00', '14:30', '23:59']);

it('picks default location id with first-location fallback', function (): void {
    $locations = [
        (object) ['id' => 10, 'is_default' => false],
        (object) ['id' => 20, 'is_default' => true],
        (object) ['id' => 30, 'is_default' => false],
    ];

    expect(AppointmentBookingComposer::defaultLocationId($locations))->toBe('20')
        ->and(AppointmentBookingComposer::defaultLocationId([
            (object) ['id' => 7, 'is_default' => false],
        ]))->toBe('7')
        ->and(AppointmentBookingComposer::defaultLocationId([]))->toBe('');
});

it('resolves location id for save from type and location count', function (): void {
    $two = [
        (object) ['id' => 1],
        (object) ['id' => 2],
    ];
    $one = [(object) ['id' => 99]];

    expect(AppointmentBookingComposer::resolveLocationIdForSave(
        AppointmentLocationType::Private->value,
        '1',
        $two,
    ))->toBe('')
        ->and(AppointmentBookingComposer::resolveLocationIdForSave(
            AppointmentLocationType::Clinic->value,
            '1',
            $one,
        ))->toBe('99')
        ->and(AppointmentBookingComposer::resolveLocationIdForSave(
            AppointmentLocationType::Clinic->value,
            '2',
            $two,
        ))->toBe('2');
});

it('requires clinic location selection only when authenticated with automation', function (): void {
    expect(AppointmentBookingComposer::clinicLocationSelectionRequired(null, true))->toBeFalse()
        ->and(AppointmentBookingComposer::clinicLocationSelectionRequired(1, false))->toBeFalse()
        ->and(AppointmentBookingComposer::clinicLocationSelectionRequired(1, true))->toBeTrue();
});

it('exposes duration presets and clock option lists', function (): void {
    expect(AppointmentBookingComposer::durationPresetValues())->toBe(['30', '45', '60', '90'])
        ->and(AppointmentBookingComposer::durationPresetLabels())->toBe([
            '30' => '30 min',
            '45' => '45 min',
            '60' => '60 min',
            '90' => '90 min',
        ])
        ->and(AppointmentBookingComposer::timeHourOptions())->toContain('1', '12')
        ->and(AppointmentBookingComposer::timeMinuteOptions()[0])->toBe('00')
        ->and(AppointmentBookingComposer::timePeriodOptions())->toBe(['AM', 'PM']);
});
