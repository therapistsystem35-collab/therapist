<?php

declare(strict_types=1);

use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Exceptions\FormEntryAnswerCannotBeSavedException;
use App\Domains\Templates\Support\TemplateAnswerValidator;

it('rejects a required empty value', function (): void {
    expect(fn () => TemplateAnswerValidator::assert(
        TemplateFieldType::Text,
        true,
        'Note',
        null,
        '',
    ))->toThrow(FormEntryAnswerCannotBeSavedException::class, '"Note" is required.');
});

it('rejects a non-numeric number value', function (): void {
    expect(fn () => TemplateAnswerValidator::assert(
        TemplateFieldType::Number,
        false,
        'Score',
        null,
        'not-a-number',
    ))->toThrow(FormEntryAnswerCannotBeSavedException::class, '"Score" must be a number.');
});

it('rejects a scale value outside configured bounds', function (): void {
    expect(fn () => TemplateAnswerValidator::assert(
        TemplateFieldType::Scale,
        true,
        'Pain today',
        ['min' => 0, 'max' => 5, 'step' => 1],
        '7',
    ))->toThrow(FormEntryAnswerCannotBeSavedException::class, 'between 0 and 5');
});

it('normalizes wrapped, flat, and choice-shaped select option_json', function (): void {
    expect(TemplateAnswerValidator::normalizeSelectOptions(['options' => ['Improved', 'Same']]))
        ->toBe(['Improved', 'Same'])
        ->and(TemplateAnswerValidator::normalizeSelectOptions(['Daily', 'Rarely']))
        ->toBe(['Daily', 'Rarely'])
        ->and(TemplateAnswerValidator::normalizeSelectOptions([
            'choices' => [
                ['text' => 'Left', 'value' => 'left'],
                ['label' => 'Right'],
            ],
        ]))->toBe(['Left', 'Right']);
});

it('rejects a select value that is not an allowed option', function (): void {
    expect(fn () => TemplateAnswerValidator::assert(
        TemplateFieldType::Select,
        true,
        'Status',
        ['options' => ['Improved', 'Same']],
        'Worse',
    ))->toThrow(FormEntryAnswerCannotBeSavedException::class, 'allowed options');
});

it('rejects a grid cell outside min and max', function (): void {
    expect(fn () => TemplateAnswerValidator::assert(
        TemplateFieldType::Grid,
        false,
        'Range of Motion',
        [
            'rows' => [['key' => 'neck', 'label' => 'Neck']],
            'columns' => [['key' => 'left', 'label' => 'Left']],
            'input' => ['type' => 'number', 'min' => 0, 'max' => 360, 'suffix' => '°'],
        ],
        json_encode(['neck' => ['left' => '400']], JSON_THROW_ON_ERROR),
    ))->toThrow(FormEntryAnswerCannotBeSavedException::class, 'between 0 and 360');
});

it('rejects section fields as not answerable', function (): void {
    expect(fn () => TemplateAnswerValidator::assert(
        TemplateFieldType::Section,
        false,
        'Pain Assessment',
        null,
        'ignored',
    ))->toThrow(FormEntryAnswerCannotBeSavedException::class, 'cannot be saved');
});

it('accepts a valid boolean yes value', function (): void {
    TemplateAnswerValidator::assert(
        TemplateFieldType::Boolean,
        true,
        'Red flags',
        null,
        '1',
    );

    expect(true)->toBeTrue();
});

it('rejects a text answer that exceeds the maximum length', function (): void {
    expect(fn () => TemplateAnswerValidator::assert(
        TemplateFieldType::Text,
        false,
        'Note',
        null,
        str_repeat('a', TemplateAnswerValidator::TEXT_MAX_LENGTH + 1),
    ))->toThrow(FormEntryAnswerCannotBeSavedException::class, 'may not exceed 255 characters');
});

it('rejects a textarea answer that exceeds the maximum length', function (): void {
    expect(fn () => TemplateAnswerValidator::assert(
        TemplateFieldType::Textarea,
        false,
        'Notes',
        null,
        str_repeat('a', TemplateAnswerValidator::TEXTAREA_MAX_LENGTH + 1),
    ))->toThrow(FormEntryAnswerCannotBeSavedException::class, 'may not exceed 5000 characters');
});
