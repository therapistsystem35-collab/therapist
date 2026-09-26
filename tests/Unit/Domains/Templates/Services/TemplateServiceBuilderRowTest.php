<?php

declare(strict_types=1);

use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Services\TemplateService;

it('maps wrapped, flat, and choice-shaped select option_json into builder rows', function (): void {
    $service = app(TemplateService::class);

    $wrapped = TemplateField::query()->make([
        'id' => 1,
        'label' => 'Status',
        'type' => 'select',
        'required' => false,
        'option_json' => ['options' => ['Improved', 'Same']],
    ]);
    $flat = TemplateField::query()->make([
        'id' => 2,
        'label' => 'Compliance',
        'type' => 'select',
        'required' => false,
        'option_json' => ['Daily', 'Rarely'],
    ]);
    $choices = TemplateField::query()->make([
        'id' => 3,
        'label' => 'Side',
        'type' => 'select',
        'required' => false,
        'option_json' => ['choices' => [
            ['text' => 'Left', 'value' => 'left'],
            ['text' => 'Right', 'value' => 'right'],
        ]],
    ]);

    expect($service->builderFieldRowFromModel($wrapped)['options'])->toBe(['Improved', 'Same'])
        ->and($service->builderFieldRowFromModel($flat)['options'])->toBe(['Daily', 'Rarely'])
        ->and($service->builderFieldRowFromModel($choices)['options'])->toBe(['Left', 'Right']);
});

it('maps seeded grid option_json into builder rows', function (): void {
    $field = TemplateField::query()->make([
        'id' => 4,
        'label' => 'Range of Motion',
        'type' => 'grid',
        'required' => false,
        'option_json' => [
            'rows' => [
                ['key' => 'neck', 'label' => 'Neck'],
                ['key' => 'shoulder', 'label' => 'Shoulder'],
            ],
            'columns' => [
                ['key' => 'left', 'label' => 'Left'],
                ['key' => 'right', 'label' => 'Right'],
            ],
            'input' => ['type' => 'number', 'min' => 0, 'max' => 360, 'suffix' => '°'],
        ],
    ]);

    $row = app(TemplateService::class)->builderFieldRowFromModel($field);

    expect($row['type'])->toBe('grid')
        ->and($row['grid_rows'])->toBe([
            ['key' => 'neck', 'label' => 'Neck'],
            ['key' => 'shoulder', 'label' => 'Shoulder'],
        ])
        ->and($row['grid_columns'])->toBe([
            ['key' => 'left', 'label' => 'Left'],
            ['key' => 'right', 'label' => 'Right'],
        ])
        ->and($row['grid_input'])->toBe([
            'type' => 'number',
            'min' => 0,
            'max' => 360,
            'suffix' => '°',
        ]);
});

it('maps string grid rows and columns into keyed builder entries', function (): void {
    $field = TemplateField::query()->make([
        'id' => 5,
        'label' => 'Strength',
        'type' => 'grid',
        'required' => false,
        'option_json' => [
            'rows' => ['Deltoid', 'Bicep'],
            'columns' => ['Left', 'Right'],
            'input' => ['type' => 'number', 'min' => 0, 'max' => 5, 'suffix' => '/5'],
        ],
    ]);

    $row = app(TemplateService::class)->builderFieldRowFromModel($field);

    expect($row['grid_rows'])->toBe([
        ['key' => 'deltoid', 'label' => 'Deltoid'],
        ['key' => 'bicep', 'label' => 'Bicep'],
    ])
        ->and($row['grid_columns'])->toBe([
            ['key' => 'left', 'label' => 'Left'],
            ['key' => 'right', 'label' => 'Right'],
        ]);
});
