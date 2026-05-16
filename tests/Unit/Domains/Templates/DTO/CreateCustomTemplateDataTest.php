<?php

declare(strict_types=1);

use App\Domains\Templates\DTO\CreateCustomTemplateData;

it('holds correct custom template values after construction', function () {
    $fields = [
        ['label' => 'Pain level', 'type' => 'number', 'required' => true],
        ['label' => 'Notes', 'type' => 'text', 'required' => false, 'options' => null],
    ];

    $data = new CreateCustomTemplateData(
        therapistId: 12,
        name: 'Initial assessment',
        description: 'Custom intake',
        level: 'patient',
        fields: $fields,
    );

    expect($data->therapistId)->toBe(12)
        ->and($data->name)->toBe('Initial assessment')
        ->and($data->description)->toBe('Custom intake')
        ->and($data->level)->toBe('patient')
        ->and($data->fields)->toHaveCount(2);
});

it('allows a null template description', function () {
    $data = new CreateCustomTemplateData(
        therapistId: 1,
        name: 'Minimal',
        description: null,
        level: 'case',
        fields: [],
    );

    expect($data->description)->toBeNull()
        ->and($data->fields)->toBeEmpty();
});
