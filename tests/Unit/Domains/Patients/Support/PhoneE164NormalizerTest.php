<?php

declare(strict_types=1);

use App\Domains\Patients\Support\PhoneE164Normalizer;
use App\Domains\Patients\Support\PhoneNumberRules;

const WHATSAPP_STRICT_E164_PATTERN = '/^\+[1-9]\d{6,14}$/';

it('keeps production 7-digit lebanese e164 +9617122442 in e164 shape for formatOrBlank and strict gate', function (): void {
    $normalizer = app(PhoneE164Normalizer::class);

    expect($normalizer->formatOrBlank('+9617122442'))->toBe('+9617122442')
        ->and($normalizer->normalizeInternationalE164('+9617122442'))->toBe('+9617122442')
        ->and(preg_match(WHATSAPP_STRICT_E164_PATTERN, (string) $normalizer->formatOrBlank('+9617122442')))->toBe(1);
});

it('normalizes bare 8-digit lebanese local with and without leading zero via normalizeLebaneseLocal', function (): void {
    $normalizer = app(PhoneE164Normalizer::class);

    expect($normalizer->normalizeLebaneseLocal('71110058'))->toBe('+96171110058')
        ->and($normalizer->normalizeLebaneseLocal('03123456'))->toBe('+9613123456')
        ->and($normalizer->formatOrBlank('71110058'))->toBe('71110058')
        ->and($normalizer->formatOrBlank('03123456'))->toBe('03123456');
});

it('normalizes bare 7-digit lebanese local via normalizeLebaneseLocal', function (): void {
    $normalizer = app(PhoneE164Normalizer::class);

    expect($normalizer->normalizeLebaneseLocal('3123456'))->toBe('+9613123456')
        ->and($normalizer->normalizeLebaneseLocal('7122442'))->toBe('+9617122442')
        ->and($normalizer->format('3123456'))->toBe('03123456');
});

it('normalizes compact +961 8-digit and 7-digit e164 via normalizeInternationalE164', function (): void {
    $normalizer = app(PhoneE164Normalizer::class);

    expect($normalizer->normalizeInternationalE164('+96171110058'))->toBe('+96171110058')
        ->and($normalizer->normalizeInternationalE164('96171110058'))->toBe('+96171110058')
        ->and($normalizer->normalizeInternationalE164('+9613720545'))->toBe('+9613720545')
        ->and($normalizer->normalizeInternationalE164('+9617122442'))->toBe('+9617122442')
        ->and($normalizer->formatOrBlank('+96170111222'))->toBe('+96170111222');
});

it('normalizes international e164 for non-lebanon countries via normalizeInternationalE164', function (): void {
    $normalizer = app(PhoneE164Normalizer::class);

    expect($normalizer->normalizeInternationalE164('+12025551234'))->toBe('+12025551234')
        ->and($normalizer->normalizeInternationalE164('+447911123456'))->toBe('+447911123456')
        ->and($normalizer->formatOrBlank('+22507000808'))->toBe('+22507000808');
});

it('returns null for malformed or non-numeric input without throwing', function (): void {
    $normalizer = app(PhoneE164Normalizer::class);

    expect($normalizer->normalizeLebaneseLocal('abc'))->toBeNull()
        ->and($normalizer->normalizeInternationalE164('not-a-phone'))->toBeNull()
        ->and($normalizer->formatOrBlank('+++'))->toBeNull()
        ->and($normalizer->formatOrBlank('+961'))->toBeNull()
        ->and($normalizer->format('hello'))->toBe('hello');
});

it('still collides +96171110058 and 71110058 for comparable dedup', function (): void {
    $normalizer = app(PhoneE164Normalizer::class);

    expect($normalizer->comparable('+96171110058'))->toBe('71110058')
        ->and($normalizer->comparable('71110058'))->toBe('71110058');
});

it('passes strict e164 regex when formatOrBlank yields a deliverable international shape', function (): void {
    $normalizer = app(PhoneE164Normalizer::class);

    $deliverable = $normalizer->formatOrBlank('+96171110058');

    expect($deliverable)->toBe('+96171110058')
        ->and(preg_match(PhoneNumberRules::E164_PATTERN, (string) $deliverable))->toBe(1);
});
