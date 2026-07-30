<?php

declare(strict_types=1);

use App\Domains\Templates\Enums\TemplateFieldType;

it('exposes answerable and option-bearing helper lists', function (): void {
    expect(TemplateFieldType::answerableValues())
        ->not->toContain('section')
        ->and(TemplateFieldType::optionBearingValues())
        ->toBe(['select', 'multiselect']);
});

it('labels boolean fields as yes or no for therapists', function (): void {
    expect(TemplateFieldType::Boolean->label())->toBe('Yes / No');
});

it('builds a validation rule covering every supported type', function (): void {
    expect(TemplateFieldType::validationInRule())
        ->toBe('in:'.implode(',', TemplateFieldType::values()));
});

it('adds a grid field type that is answerable but bears neither options nor scale config', function (): void {
    expect(TemplateFieldType::Grid->label())->toBe('Grid')
        ->and(TemplateFieldType::Grid->isAnswerable())->toBeTrue()
        ->and(TemplateFieldType::Grid->bearsOptions())->toBeFalse()
        ->and(TemplateFieldType::Grid->bearsScaleConfig())->toBeFalse()
        ->and(TemplateFieldType::Grid->bearsGridConfig())->toBeTrue()
        ->and(TemplateFieldType::values())->toContain('grid');
});

it('excludes grid from the creatable field type list while keeping every other case selectable', function (): void {
    $creatable = TemplateFieldType::creatable();

    expect($creatable)->not->toContain(TemplateFieldType::Grid)
        ->and($creatable)->toContain(TemplateFieldType::Section)
        ->and(count($creatable))->toBe(count(TemplateFieldType::cases()) - 1);
});

it('does not mark any other field type as bearing grid config', function (): void {
    $bearers = array_values(array_filter(
        TemplateFieldType::cases(),
        static fn (TemplateFieldType $case): bool => $case->bearsGridConfig(),
    ));

    expect($bearers)->toBe([TemplateFieldType::Grid]);
});
