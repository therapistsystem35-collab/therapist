<?php

declare(strict_types=1);

use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;
use Illuminate\Support\Facades\Validator;

it('pads 7-digit local lebanese numbers to 8 digits and leaves 8-digit locals alone', function (): void {
    $normalizer = app(PhoneE164Normalizer::class);

    expect($normalizer->format('3123456'))->toBe('03123456')
        ->and($normalizer->format('03123456'))->toBe('03123456')
        ->and($normalizer->format('13123456'))->toBe('13123456');
});

it('keeps international numbers on the international path', function (): void {
    $normalizer = app(PhoneE164Normalizer::class);

    expect($normalizer->format('+961 3 123456'))->toBe('+9613123456')
        ->and($normalizer->format('9613123456'))->toBe('+9613123456')
        ->and($normalizer->format('+12025551234'))->toBe('+12025551234');
});

it('pads a lebanon country-code composed 7-digit local to 8 digits before validation', function (): void {
    $normalizer = app(PhoneE164Normalizer::class);

    expect($normalizer->format('+9611844622'))->toBe('01844622')
        ->and($normalizer->format('9611844622'))->toBe('01844622')
        // formatOrBlank keeps canonical E.164 on the international path (no legacy demotion).
        ->and($normalizer->formatOrBlank('+9611844622'))->toBe('+9611844622')
        ->and($normalizer->format('+9613720545'))->toBe('+9613720545')
        ->and($normalizer->format('+96170111222'))->toBe('+96170111222')
        ->and(PhoneNumberRules::isValid('+9611844622'))->toBeTrue();
});

it('accepts lebanon numbers with 7 or 8 local digits', function (): void {
    expect(PhoneNumberRules::isValid('+96170111222'))->toBeTrue()
        ->and(PhoneNumberRules::isValid('+96181234567'))->toBeTrue()
        ->and(PhoneNumberRules::isValid('+96181999923'))->toBeTrue()
        ->and(PhoneNumberRules::isValid('+9613720545'))->toBeTrue()
        ->and(PhoneNumberRules::isValid('+96103720545'))->toBeTrue()
        ->and(PhoneNumberRules::isValid('96170111222'))->toBeTrue()
        ->and(PhoneNumberRules::isValid('3123456'))->toBeFalse()
        ->and(PhoneNumberRules::isValid('03123456'))->toBeTrue()
        ->and(PhoneNumberRules::isValid('13123456'))->toBeTrue();
});

it('rejects lebanon numbers with 6 or 9 local digits', function (): void {
    expect(PhoneNumberRules::isValid('+961372054'))->toBeFalse()
        ->and(PhoneNumberRules::isValid('+961701112222'))->toBeFalse();

    $six = Validator::make(
        ['phone' => '+961372054'],
        ['phone' => PhoneNumberRules::required()],
    );
    $nine = Validator::make(
        ['phone' => '+961701112222'],
        ['phone' => PhoneNumberRules::required()],
    );

    expect($six->fails())->toBeTrue()
        ->and($six->errors()->first('phone'))->toBe(PhoneNumberRules::lebanonMessage())
        ->and($nine->fails())->toBeTrue()
        ->and($nine->errors()->first('phone'))->toBe(PhoneNumberRules::lebanonMessage());
});

it('accepts non-lebanon numbers via the permissive generic e164 path', function (): void {
    expect(PhoneNumberRules::isValid('+22507000808'))->toBeTrue()
        ->and(PhoneNumberRules::isValid('+2250700000808'))->toBeTrue()
        ->and(PhoneNumberRules::isValid('+12025551234'))->toBeTrue()
        ->and(PhoneNumberRules::isValid('+447911123456'))->toBeTrue();

    $us = Validator::make(
        ['phone' => '+12025551234'],
        ['phone' => PhoneNumberRules::required()],
    );

    expect($us->passes())->toBeTrue();
});

it('rejects malformed e164 regardless of country', function (): void {
    expect(PhoneNumberRules::isValid('+0123456789'))->toBeFalse()
        ->and(PhoneNumberRules::isValid('+12345'))->toBeFalse();
});

it('strips a lebanon trunk zero so 03 stores as 7 subscriber digits', function (): void {
    expect(PhoneNumberRules::stripLebanonTrunkZero('+96103720545'))->toBe('+9613720545')
        ->and(PhoneNumberRules::stripLebanonTrunkZero('+9613720545'))->toBe('+9613720545')
        ->and(PhoneNumberRules::stripLebanonTrunkZero('+96170111222'))->toBe('+96170111222');
});

it('treats blank values as a no-op for the closure so nullable can own emptiness', function (): void {
    $blank = Validator::make(
        ['phone' => ''],
        ['phone' => PhoneNumberRules::optional()],
    );

    expect($blank->passes())->toBeTrue();
});

it('shows the generic local-or-international validation message for malformed local values', function (): void {
    $validator = Validator::make(
        ['phone' => '123456'],
        ['phone' => PhoneNumberRules::required()],
    );

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('phone'))->toBe(PhoneNumberRules::invalidMessage());
});
