<?php

declare(strict_types=1);

use App\Domains\Templates\DTO\CreateFormEntryData;

it('holds correct form entry values after construction', function () {
    $data = new CreateFormEntryData(
        templateId: 3,
        therapistId: 9,
        patientUserId: 20,
        injuryId: null,
        sessionId: null,
        answers: [1 => 'Yes', 2 => 'Moderate pain'],
    );

    expect($data->templateId)->toBe(3)
        ->and($data->therapistId)->toBe(9)
        ->and($data->patientUserId)->toBe(20)
        ->and($data->injuryId)->toBeNull()
        ->and($data->answers)->toBe([1 => 'Yes', 2 => 'Moderate pain']);
});

it('allows case and session scoped entries', function () {
    $data = new CreateFormEntryData(
        templateId: 1,
        therapistId: 2,
        patientUserId: 5,
        injuryId: 10,
        sessionId: 15,
        answers: [],
    );

    expect($data->injuryId)->toBe(10)
        ->and($data->sessionId)->toBe(15);
});
