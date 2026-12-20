<?php

declare(strict_types=1);

use App\Domains\Templates\DTO\CreateCustomTemplateData;
use App\Domains\Templates\Enums\TemplatePublicationStatus;

it('defaults a new custom template to draft', function () {
    $data = new CreateCustomTemplateData(
        therapistId: 1,
        name: 'Minimal',
        description: null,
        appliesToCase: true,
        appliesToSession: false,
        fields: [],
    );

    expect($data->status)->toBe(TemplatePublicationStatus::Draft);
});
