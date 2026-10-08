<?php

declare(strict_types=1);

use App\Domains\Templates\DTO\CreateCustomTemplateData;
use App\Domains\Templates\Enums\TemplatePublicationStatus;

it('holds correct custom template values after construction', function () {
    $fields = [
        ['label' => 'Pain level', 'type' => 'number', 'required' => true],
        ['label' => 'Notes', 'type' => 'text', 'required' => false, 'options' => null],
    ];

    $data = new CreateCustomTemplateData(
        therapistId: 12,
        name: 'Initial assessment',
        description: 'Custom intake',
        appliesToCase: true,
        appliesToSession: false,
        fields: $fields,
    );

    expect($data->therapistId)->toBe(12)
        ->and($data->name)->toBe('Initial assessment')
        ->and($data->description)->toBe('Custom intake')
        ->and($data->appliesToCase)->toBeTrue()
        ->and($data->appliesToSession)->toBeFalse()
        ->and($data->fields)->toHaveCount(2)
        ->and($data->status)->toBe(TemplatePublicationStatus::Draft);
});

it('allows a null template description', function () {
    $data = new CreateCustomTemplateData(
        therapistId: 1,
        name: 'Minimal',
        description: null,
        appliesToCase: true,
        appliesToSession: false,
        fields: [],
    );

    expect($data->description)->toBeNull()
        ->and($data->fields)->toBeEmpty();
});
