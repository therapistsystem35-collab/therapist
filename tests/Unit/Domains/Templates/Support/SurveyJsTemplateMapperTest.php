<?php

declare(strict_types=1);

use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Support\SurveyJsTemplateMapper;

function mapperDraftField(
    string $label,
    string $type,
    bool $required = false,
    ?array $optionJson = null,
): array {
    return [
        'id' => null,
        'label' => $label,
        'type' => $type,
        'required' => $required,
        'option_json' => $optionJson,
    ];
}

it('maps every answerable field type and omits section from answers', function (): void {
    $fields = [
        mapperDraftField('Intro', TemplateFieldType::Section->value),
        mapperDraftField('Name', TemplateFieldType::Text->value, true),
        mapperDraftField('Score', TemplateFieldType::Number->value),
        mapperDraftField('Notes', TemplateFieldType::Textarea->value),
        mapperDraftField('Side', TemplateFieldType::Select->value, false, ['options' => ['Left', 'Right']]),
        mapperDraftField('Red flags', TemplateFieldType::Boolean->value, true),
        mapperDraftField('Onset', TemplateFieldType::Date->value),
        mapperDraftField('Symptoms', TemplateFieldType::Multiselect->value, false, ['options' => ['Swelling', 'Stiffness']]),
        mapperDraftField('Pain', TemplateFieldType::Scale->value, true, ['min' => 0, 'max' => 10, 'step' => 1]),
        mapperDraftField('ROM', TemplateFieldType::Grid->value, false, [
            'rows' => [
                ['key' => 'neck', 'label' => 'Neck'],
                ['key' => 'shoulder', 'label' => 'Shoulder'],
            ],
            'columns' => [
                ['key' => 'left', 'label' => 'Left'],
                ['key' => 'right', 'label' => 'Right'],
            ],
            'input' => ['type' => 'number', 'min' => 0, 'max' => 360, 'suffix' => '°'],
        ]),
    ];

    $mapper = new SurveyJsTemplateMapper;
    $survey = $mapper->fromDraftFields($fields, 'Follow-up');
    $elements = $survey['pages'][0]['elements'];

    expect($survey['title'])->toBe('Follow-up')
        ->and($survey['showCompletedPage'])->toBeFalse()
        ->and($survey['showNavigationButtons'])->toBeFalse()
        ->and($elements[0]['type'])->toBe('html')
        ->and($elements[0]['name'])->toBe('section_0')
        ->and($elements[1])->toMatchArray(['type' => 'text', 'name' => 'field_1', 'title' => 'Name', 'isRequired' => true])
        ->and($elements[1]['maxLength'])->toBe(255)
        ->and($elements[2]['inputType'])->toBe('number')
        ->and($elements[3]['type'])->toBe('comment')
        ->and($elements[3]['maxLength'])->toBe(5000)
        ->and($elements[4]['type'])->toBe('dropdown')
        ->and($elements[4]['choices'])->toBe(['Left', 'Right'])
        ->and($elements[5]['type'])->toBe('radiogroup')
        ->and($elements[5]['choices'])->toBe([
            ['value' => '1', 'text' => 'Yes'],
            ['value' => '0', 'text' => 'No'],
        ])
        ->and($elements[6]['inputType'])->toBe('date')
        ->and($elements[7]['type'])->toBe('checkbox')
        ->and($elements[8]['type'])->toBe('rating')
        ->and($elements[8]['rateMin'])->toBe(0)
        ->and($elements[8]['rateMax'])->toBe(10)
        ->and($elements[8]['rateStep'])->toBe(1)
        ->and($elements[8]['displayMode'])->toBe('buttons')
        ->and($elements[9]['type'])->toBe('matrixdropdown')
        ->and($elements[9]['rows'][0]['value'])->toBe('neck')
        ->and($elements[9]['columns'][0]['name'])->toBe('left')
        ->and($elements[9]['columns'][0]['min'])->toBe(0)
        ->and($elements[9]['columns'][0]['max'])->toBe(360);

    $answers = $mapper->toAnswerStrings($fields, [
        'section_0' => 'should-be-ignored',
        'field_1' => 'Ada',
        'field_2' => 7,
        'field_3' => 'Long note',
        'field_4' => 'Left',
        'field_5' => '1',
        'field_6' => '2026-08-30',
        'field_7' => ['Swelling', 'Stiffness'],
        'field_8' => 4,
        'field_9' => ['neck' => ['left' => 90, 'right' => 85], 'shoulder' => ['left' => '']],
    ]);

    expect($answers)->not->toHaveKey(0)
        ->and($answers[1])->toBe('Ada')
        ->and($answers[2])->toBe('7')
        ->and($answers[5])->toBe('1')
        ->and($answers[7])->toBe('["Swelling","Stiffness"]')
        ->and($answers[8])->toBe('4')
        ->and(json_decode($answers[9], true))->toBe(['neck' => ['left' => '90', 'right' => '85']]);
});

it('serializes boolean true false into stored 1 and 0 strings', function (): void {
    $fields = [mapperDraftField('Flag', TemplateFieldType::Boolean->value, true)];
    $mapper = new SurveyJsTemplateMapper;

    expect($mapper->toAnswerStrings($fields, ['field_0' => true])[0])->toBe('1')
        ->and($mapper->toAnswerStrings($fields, ['field_0' => false])[0])->toBe('0');
});

it('serializes an empty checkbox selection as an empty json list', function (): void {
    $fields = [mapperDraftField('Symptoms', TemplateFieldType::Multiselect->value)];
    $mapper = new SurveyJsTemplateMapper;

    expect($mapper->toAnswerStrings($fields, [])[0])->toBe('[]')
        ->and($mapper->toAnswerStrings($fields, ['field_0' => []])[0])->toBe('[]');
});

it('preserves grid row and column keys when encoding survey matrix data', function (): void {
    $fields = [mapperDraftField('ROM', TemplateFieldType::Grid->value, false, [
        'rows' => [['key' => 'neck', 'label' => 'Neck']],
        'columns' => [['key' => 'left', 'label' => 'Left'], ['key' => 'right', 'label' => 'Right']],
        'input' => ['type' => 'number', 'min' => 0, 'max' => 360, 'suffix' => '°'],
    ])];

    $mapper = new SurveyJsTemplateMapper;
    $encoded = $mapper->toAnswerStrings($fields, [
        'field_0' => ['neck' => ['left' => 12, 'right' => 8]],
    ])[0];

    expect(json_decode($encoded, true))->toBe(['neck' => ['left' => '12', 'right' => '8']]);
});

it('maps builder rows with options and scale_min without option_json', function (): void {
    $mapper = new SurveyJsTemplateMapper;
    $survey = $mapper->fromBuilderRows([
        [
            'id' => null,
            'label' => '',
            'type' => TemplateFieldType::Text->value,
            'required' => false,
            'options' => [],
            'scale_min' => 0,
            'scale_max' => 10,
            'scale_step' => 1,
        ],
        [
            'id' => null,
            'label' => 'Symptoms',
            'type' => TemplateFieldType::Multiselect->value,
            'required' => true,
            'options' => ['Swelling', '', 'Stiffness'],
            'scale_min' => 0,
            'scale_max' => 10,
            'scale_step' => 1,
        ],
        [
            'id' => null,
            'label' => 'Pain',
            'type' => TemplateFieldType::Scale->value,
            'required' => true,
            'options' => [],
            'scale_min' => 0,
            'scale_max' => 5,
            'scale_step' => 1,
        ],
    ], 'Draft');

    $elements = $survey['pages'][0]['elements'];

    expect($survey['title'])->toBe('Draft')
        ->and($elements[0]['title'])->toBe('Untitled question')
        ->and($elements[1]['type'])->toBe('checkbox')
        ->and($elements[1]['choices'])->toBe(['Swelling', 'Stiffness'])
        ->and($elements[2]['type'])->toBe('rating')
        ->and($elements[2]['rateMax'])->toBe(5)
        ->and($elements[2]['displayMode'])->toBe('buttons');
});

it('maps builder grid rows without option_json into a matrixdropdown', function (): void {
    $mapper = new SurveyJsTemplateMapper;
    $survey = $mapper->fromBuilderRows([
        [
            'id' => null,
            'label' => 'Range of Motion',
            'type' => TemplateFieldType::Grid->value,
            'required' => false,
            'options' => [],
            'scale_min' => 0,
            'scale_max' => 10,
            'scale_step' => 1,
            'grid_rows' => [
                ['key' => 'neck', 'label' => 'Neck'],
            ],
            'grid_columns' => [
                ['key' => 'left', 'label' => 'Left'],
                ['key' => 'right', 'label' => 'Right'],
            ],
            'grid_input' => ['type' => 'number', 'min' => 0, 'max' => 360, 'suffix' => '°'],
        ],
    ]);

    $element = $survey['pages'][0]['elements'][0];

    expect($element['type'])->toBe('matrixdropdown')
        ->and($element['rows'])->toBe([['value' => 'neck', 'text' => 'Neck']])
        ->and($element['columns'][0]['name'])->toBe('left')
        ->and($element['columns'][1]['title'])->toBe('Right');
});

it('maps wide scales to dropdown display mode so values above twenty still appear', function (): void {
    $mapper = new SurveyJsTemplateMapper;
    $survey = $mapper->fromDraftFields([
        mapperDraftField('Pain', TemplateFieldType::Scale->value, true, ['min' => 0, 'max' => 50, 'step' => 1]),
    ], 'Wide scale');

    expect($survey['pages'][0]['elements'][0])->toMatchArray([
        'type' => 'rating',
        'rateMin' => 0,
        'rateMax' => 50,
        'rateStep' => 1,
        'displayMode' => 'dropdown',
    ]);
});

it('round-trips designer json back to builder rows including field ids', function (): void {
    $mapper = new SurveyJsTemplateMapper;
    $survey = $mapper->forDesigner([
        [
            'id' => 42,
            'label' => 'Pain today',
            'type' => TemplateFieldType::Scale->value,
            'required' => true,
            'options' => [],
            'scale_min' => 0,
            'scale_max' => 5,
            'scale_step' => 1,
        ],
        [
            'id' => null,
            'label' => 'Symptoms',
            'type' => TemplateFieldType::Multiselect->value,
            'required' => false,
            'options' => ['Swelling', 'Stiffness'],
            'scale_min' => 0,
            'scale_max' => 10,
            'scale_step' => 1,
        ],
        [
            'id' => 7,
            'label' => 'Range of motion',
            'type' => TemplateFieldType::Section->value,
            'required' => true,
            'options' => [],
            'scale_min' => 0,
            'scale_max' => 10,
            'scale_step' => 1,
        ],
        [
            'id' => null,
            'label' => 'Red flags',
            'type' => TemplateFieldType::Boolean->value,
            'required' => true,
            'options' => [],
            'scale_min' => 0,
            'scale_max' => 10,
            'scale_step' => 1,
        ],
    ]);

    expect($survey)->not->toHaveKey('title')
        ->and($survey['pages'][0]['elements'][0]['theralinkFieldId'])->toBe(42)
        ->and($survey['pages'][0]['elements'][2]['theralinkFieldId'])->toBe(7);

    $rows = $mapper->toBuilderRows($survey);

    expect($rows)->toHaveCount(4)
        ->and($rows[0]['id'])->toBe(42)
        ->and($rows[0]['type'])->toBe('scale')
        ->and($rows[0]['scale_max'])->toBe(5)
        ->and($rows[1]['type'])->toBe('multiselect')
        ->and($rows[1]['options'])->toBe(['Swelling', 'Stiffness'])
        ->and($rows[2]['type'])->toBe('section')
        ->and($rows[2]['required'])->toBeFalse()
        ->and($rows[3]['type'])->toBe('boolean');
});

it('hydrates survey fill data from stored answers', function (): void {
    $mapper = new SurveyJsTemplateMapper;
    $fields = [
        [
            'id' => 12,
            'label' => 'Pain',
            'type' => TemplateFieldType::Scale->value,
            'required' => true,
            'option_json' => ['min' => 0, 'max' => 10, 'step' => 1],
        ],
    ];

    $survey = $mapper->fromDraftFields($fields, 'Fill');
    $data = $mapper->surveyDataFromFillAnswers($fields, [12 => '4']);

    expect($survey['pages'][0]['elements'][0]['name'])->toBe('field_12')
        ->and($data['field_12'])->toBe(4);
});

it('maps designer number date and dropdown elements to builder rows', function (): void {
    $mapper = new SurveyJsTemplateMapper;
    $rows = $mapper->toBuilderRows([
        'pages' => [[
            'elements' => [
                ['type' => 'text', 'title' => 'Name', 'isRequired' => true],
                ['type' => 'text', 'inputType' => 'number', 'title' => 'Score'],
                ['type' => 'text', 'inputType' => 'date', 'title' => 'Onset'],
                ['type' => 'comment', 'title' => 'Notes'],
                ['type' => 'dropdown', 'title' => 'Side', 'choices' => [
                    ['value' => 'l', 'text' => 'Left'],
                    ['value' => 'r', 'text' => 'Right'],
                ]],
            ],
        ]],
    ]);

    expect($rows[0]['type'])->toBe('text')
        ->and($rows[1]['type'])->toBe('number')
        ->and($rows[2]['type'])->toBe('date')
        ->and($rows[3]['type'])->toBe('textarea')
        ->and($rows[4]['type'])->toBe('select')
        ->and($rows[4]['options'])->toBe(['Left', 'Right']);
});
