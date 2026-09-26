<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Therapists\Models\TherapistProfile;

it('returns the profile timezone or the Beirut default', function (): void {
    $profile = new TherapistProfile(['timezone' => 'America/Toronto']);

    expect(TherapistTimezone::current($profile))->toBe('America/Toronto');

    $empty = new TherapistProfile(['timezone' => '']);

    expect(TherapistTimezone::current($empty))->toBe('Asia/Beirut');
});

it('returns a curated short label and falls back to the IANA city tail', function (): void {
    expect(TherapistTimezone::label('Asia/Beirut'))->toBe('Beirut Time')
        ->and(TherapistTimezone::label('America/Toronto'))->toBe('Eastern Time')
        ->and(TherapistTimezone::label('Pacific/Auckland'))->toBe('Auckland');
});

it('resolves DST abbreviations at the appointment instant, not today', function (): void {
    $winter = new DateTimeImmutable('2026-01-15 09:00:00', new DateTimeZone('America/New_York'));
    $summer = new DateTimeImmutable('2026-07-15 09:00:00', new DateTimeZone('America/New_York'));

    expect(TherapistTimezone::abbreviation('America/New_York', $winter))->toBe('EST')
        ->and(TherapistTimezone::abbreviation('America/New_York', $summer))->toBe('EDT');
});

it('formats Beirut and non-Beirut appointment clocks with the correct abbreviation', function (): void {
    $beirut = new AppointmentSchedule([
        'date' => '2026-09-12',
        'time' => '09:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'status' => AppointmentStatus::Scheduled->value,
    ]);
    $toronto = new AppointmentSchedule([
        'date' => '2026-01-15',
        'time' => '09:00:00',
        'timezone' => 'America/Toronto',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'status' => AppointmentStatus::Scheduled->value,
    ]);

    expect(TherapistTimezone::abbreviationForAppointment($beirut))->toBe('EEST')
        ->and(TherapistTimezone::formatTime($beirut))->toBe('9:00 AM EEST')
        ->and(TherapistTimezone::caption($beirut))->toBe('Beirut Time (EEST)')
        ->and(TherapistTimezone::abbreviationForAppointment($toronto))->toBe('EST')
        ->and(TherapistTimezone::formatTime($toronto))->toBe('9:00 AM EST')
        ->and(TherapistTimezone::caption($toronto))->toBe('Eastern Time (EST)');
});

it('resolves opposite-side DST abbreviations for the same zone', function (): void {
    $before = new AppointmentSchedule([
        'date' => '2026-03-07',
        'time' => '10:00:00',
        'timezone' => 'America/New_York',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'status' => AppointmentStatus::Scheduled->value,
    ]);
    $after = new AppointmentSchedule([
        'date' => '2026-03-09',
        'time' => '10:00:00',
        'timezone' => 'America/New_York',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'status' => AppointmentStatus::Scheduled->value,
    ]);

    expect(TherapistTimezone::abbreviationForAppointment($before))->toBe('EST')
        ->and(TherapistTimezone::abbreviationForAppointment($after))->toBe('EDT');
});

it('exposes the full PHP timezone catalog for the searchable picker', function (): void {
    $options = TherapistTimezone::pickerOptions(new DateTimeImmutable('2026-09-12 12:00:00', new DateTimeZone('Asia/Beirut')));

    expect($options)->toHaveKey('Asia/Beirut')
        ->and($options['Asia/Beirut'])->toContain('Beirut, Lebanon')
        ->and($options['Asia/Beirut'])->toContain('GMT+3')
        ->and($options)->toHaveKey('America/New_York')
        ->and($options)->toHaveKey('Pacific/Auckland')
        ->and(count($options))->toBeGreaterThan(200)
        ->and(count($options))->toBe(count(TherapistTimezone::identifiers()))
        ->and(TherapistTimezone::isSupported('Asia/Beirut'))->toBeTrue()
        ->and(TherapistTimezone::isSupported('Pacific/Auckland'))->toBeTrue()
        ->and(TherapistTimezone::isSupported('Not/ARealZone'))->toBeFalse();
});

it('builds searchable combobox rows with country flags and live offsets', function (): void {
    $rows = TherapistTimezone::comboboxOptions(new DateTimeImmutable('2026-09-12 12:00:00', new DateTimeZone('Asia/Beirut')));
    $beirut = collect($rows)->firstWhere('id', 'Asia/Beirut');

    expect($beirut)->not->toBeNull()
        ->and($beirut['label'])->toBe('Beirut, Lebanon (GMT+3)')
        ->and($beirut['name'])->toBe('Beirut, Lebanon')
        ->and($beirut['meta'])->toBe('GMT+3')
        ->and($beirut['iso'])->toBe('LB')
        ->and($beirut['flag'])->toContain('lb.png')
        ->and($beirut['searchText'])->toContain('lebanon')
        ->and($beirut['searchText'])->toContain('beirut');
});
