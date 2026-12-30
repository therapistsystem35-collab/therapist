<?php

declare(strict_types=1);

use App\Domains\Injuries\Support\IsncsciScores;

it('allows sensory 0-2 and NT, with a marker only on an abnormal score', function (string $value, bool $allowed): void {
    expect(IsncsciScores::isSensory($value))->toBe($allowed);
})->with([
    ['0', true], ['1', true], ['2', true], ['NT', true],
    ['0*', true], ['1**', true], ['NT*', true], ['NT**', true],
    ['2*', false], ['2**', false], ['3', false], ['', false], ['nt', false], ['1***', false], ['*', false],
]);

it('allows motor 0-5 and NT, with a marker only on an abnormal score', function (string $value, bool $allowed): void {
    expect(IsncsciScores::isMotor($value))->toBe($allowed);
})->with([
    ['0', true], ['5', true], ['NT', true], ['4*', true], ['3**', true], ['NT**', true],
    ['5*', false], ['5**', false], ['6', false], ['-1', false],
]);

it('names the first entry that is not allowed', function (): void {
    expect(IsncsciScores::firstInvalid(['right' => ['light_touch' => ['C2' => '2', 'C3' => '', 'C4' => null]]]))->toBeNull()
        ->and(IsncsciScores::firstInvalid(['right' => ['light_touch' => ['C2' => '2', 'C3' => '5']]]))->toBe('right.light_touch.C3')
        ->and(IsncsciScores::firstInvalid(['left' => ['motor' => ['T6' => '3']]]))->toBe('left.motor.T6')
        ->and(IsncsciScores::firstInvalid(['left' => ['reflex' => []]]))->toBe('left.reflex')
        ->and(IsncsciScores::firstInvalid(['up' => []]))->toBe('up')
        ->and(IsncsciScores::firstInvalid('x'))->toBe('scores');
});

it('keeps entered scores only, and counts what is still empty', function (): void {
    $scores = IsncsciScores::normalize(['right' => ['light_touch' => ['C2' => ' 2 ', 'C3' => '', 'C1' => '2'], 'motor' => ['C5' => '5']], 'left' => 'x']);

    expect($scores['right']['light_touch'])->toBe(['C2' => '2'])
        ->and($scores['right']['motor'])->toBe(['C5' => '5'])
        ->and($scores['left'])->toBe(['motor' => [], 'light_touch' => [], 'pin_prick' => []])
        ->and(IsncsciScores::REQUIRED_COUNT)->toBe(134)
        ->and(IsncsciScores::remaining($scores, null, null))->toBe(132)
        ->and(IsncsciScores::remaining($scores, 'NT', 'No'))->toBe(130);
});
