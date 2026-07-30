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
