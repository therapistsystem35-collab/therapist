<?php

declare(strict_types=1);

use App\Domains\Patients\Support\PhoneNumberRules;
use Illuminate\Support\Facades\Validator;

it('accepts lebanon numbers with 7 or 8 local digits', function (): void {
    expect(PhoneNumberRules::isValid('+96170111222'))->toBeTrue()
        ->and(PhoneNumberRules::isValid('+96181234567'))->toBeTrue()
        ->and(PhoneNumberRules::isValid('+96181999923'))->toBeTrue()
        ->and(PhoneNumberRules::isValid('+9613720545'))->toBeTrue()
        ->and(PhoneNumberRules::isValid('+96103720545'))->toBeTrue();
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

it('accepts non-lebanon numbers via generic e164 without the 8-digit rule', function (): void {
    expect(PhoneNumberRules::isValid('+12025551234'))->toBeTrue() // US 10 local
        ->and(PhoneNumberRules::isValid('+447911123456'))->toBeTrue() // UK
        ->and(PhoneNumberRules::isValid('+33123456789'))->toBeTrue();

    $us = Validator::make(
        ['phone' => '+12025551234'],
        ['phone' => PhoneNumberRules::required()],
    );

    expect($us->passes())->toBeTrue();
});

it('rejects malformed e164 regardless of country', function (): void {
    expect(PhoneNumberRules::isValid('96170111222'))->toBeFalse()
        ->and(PhoneNumberRules::isValid('+0123456789'))->toBeFalse()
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
