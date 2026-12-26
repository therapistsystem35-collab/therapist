<?php

declare(strict_types=1);

use App\Domains\Injuries\DTO\CreateCaseData;

it('defaults status to active when not specified', function () {
    $data = new CreateCaseData(
        patientUserId: 1,
        therapistUserId: 2,
        title: 'Case',
        diagnose: null,
        injuryType: null,
        bodyArea: null,
        severity: null,
        cause: null,
        injuryDate: null,
        notes: null,
    );

    expect($data->status)->toBe('active');
});
