<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\IsncsciCaseFit;

it('reads a spinal cord injury from the title, cause, type or diagnosis', function (array $fields, bool $fits): void {
    $case = new Injury;
    $case->forceFill($fields);

    expect(IsncsciCaseFit::fits($case))->toBe($fits);
})->with([
    'the title choice' => [['title' => 'Spinal Cord Injury Rehabilitation'], true],
    'the cause choice' => [['title' => 'Back pain', 'cause' => 'Spinal cord injury'], true],
    'a diagnosis' => [['title' => 'Rehab', 'diagnose' => 'Incomplete paraplegia after a fall'], true],
    'a referral diagnosis' => [['title' => 'Rehab', 'referral_diagnosis' => 'Tetraplegia, C6'], true],
    'an SCI abbreviation' => [['title' => 'SCI follow-up'], true],
    'Arabic' => [['title' => 'إصابة الحبل الشوكي'], true],
    'a stroke' => [['title' => 'Stroke Rehabilitation', 'injury_type' => 'Neurological Condition'], false],
    "Parkinson's" => [['title' => "Parkinson's disease", 'cause' => 'Neurological disease'], false],
    'a knee sprain' => [['title' => 'Knee sprain', 'injury_type' => 'Sprain'], false],
    'spinal stenosis' => [['title' => 'Spinal Stenosis'], false],
    'a word containing sci' => [['title' => 'Sciatica'], false],
    'nothing' => [[], false],
]);
