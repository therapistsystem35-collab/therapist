<?php

declare(strict_types=1);

use App\Domains\Patients\Support\NationalityHelper;
use App\Domains\Patients\Support\PhoneCountryHelper;

it('shows a leading 0 in the local field for 7-digit lebanon 03 numbers', function (): void {
    $split = PhoneCountryHelper::split('+9613720545');

    expect($split['iso'])->toBe('LB')
        ->and($split['dial'])->toBe('961')
        ->and($split['local'])->toBe('03720545')
        ->and($split['e164'])->toBe('+9613720545');
});

it('does not prepend a 0 to 8-digit lebanon mobiles', function (): void {
    $split = PhoneCountryHelper::split('+96170111222');

    expect($split['local'])->toBe('70111222');
});

it('exports theralinkReadPhoneE164 that prefers alpine e164 over a wiped hidden input', function (): void {
    $js = (string) file_get_contents(public_path('js/shared/flag-searchable-select.js'));

    expect($js)->toContain('function readPhoneE164')
        ->and($js)->toContain('window.theralinkReadPhoneE164 = readPhoneE164')
        ->and($js)->toContain('Alpine.$data(root)')
        ->and($js)->toContain('livewire:morph.updated')
        ->and($js)->toContain('function stripLebanonTrunkZero')
        ->and($js)->toContain("digits.charAt(0) === '0'");
});

it('includes flagcdn.com flag urls in phone and nationality options', function (): void {
    $phone = PhoneCountryHelper::options()[0] ?? null;
    $nationality = NationalityHelper::options()[0] ?? null;

    expect($phone)->not->toBeNull()
        ->and($phone['flag'])->toStartWith('https://flagcdn.com/24x18/')
        ->and($nationality)->not->toBeNull()
        ->and($nationality['flag'])->toStartWith('https://flagcdn.com/24x18/');
});

it('pins Lebanese first above the alphabetical nationality list', function (): void {
    $options = NationalityHelper::options();
    $first = $options[0] ?? null;
    $second = $options[1] ?? null;

    expect($first)->not->toBeNull()
        ->and($first['iso'])->toBe('LB')
        ->and($first['name'])->toBe('Lebanese')
        ->and($first['pinned'])->toBeTrue()
        ->and($second)->not->toBeNull()
        ->and($second['pinned'])->toBeFalse()
        ->and(strcasecmp($second['name'], $options[2]['name'] ?? ''))->toBeLessThanOrEqual(0);

    $unpinned = array_values(array_filter($options, static fn (array $o): bool => ! $o['pinned']));
    $names = array_column($unpinned, 'name');
    $sorted = $names;
    usort($sorted, static fn (string $a, string $b): int => strcasecmp($a, $b));

    expect($names)->toBe($sorted);
});

it('has a single American nationality mapped to the US flag', function (): void {
    $americans = array_values(array_filter(
        NationalityHelper::options(),
        static fn (array $o): bool => $o['name'] === 'American',
    ));

    expect($americans)->toHaveCount(1)
        ->and($americans[0]['iso'])->toBe('US')
        ->and(NationalityHelper::isoFor('American'))->toBe('US')
        ->and(NationalityHelper::isoFor('Northern Mariana Islander'))->toBe('MP');
});

it('has unique nationality labels across the list', function (): void {
    $names = array_column(NationalityHelper::options(), 'name');

    expect($names)->toHaveCount(count(array_unique($names)));
});

it('resolves nationality iso codes for the searchable select', function (): void {
    expect(NationalityHelper::isoFor('Lebanese'))->toBe('LB')
        ->and(NationalityHelper::isoFor(''))->toBe('')
        ->and(NationalityHelper::isoFor(null))->toBe('');
});
