<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Support\ParsePseudoToolCalls;
use App\Domains\AiAssistant\Support\ToolNameAlias;

it('aliases hallucinated appointment history tools', function () {
    expect(ToolNameAlias::resolve('getAppointmentHistory'))->toBe('searchAppointments');
    expect(ToolNameAlias::resolve('getSessionNotes'))->toBe('getLastSession');
    expect(ToolNameAlias::resolve('searchAppointments'))->toBe('searchAppointments');
});

it('parses Workers AI text tool-call markup', function () {
    $calls = ParsePseudoToolCalls::fromAssistantText(
        '<|toolcall>call:getAppointmentHistory{patientid:1}<tool_call|>'
    );

    expect($calls)->toHaveCount(1)
        ->and($calls[0]->name)->toBe('searchAppointments')
        ->and($calls[0]->arguments)->toBe(['patient_id' => 1]);
});

it('treats markup-only replies as empty after strip', function () {
    $raw = '|<|toolcall>call:getAppointmentHistory{patientid:1}<tool_call|>|';

    expect(ParsePseudoToolCalls::isOnlyToolMarkup($raw))->toBeTrue()
        ->and(ParsePseudoToolCalls::stripMarkup($raw))->toBe('');
});

it('keeps prose when stripping embedded markup', function () {
    $raw = "Here is a summary.\ncall:searchAppointments{patient_id:2}";

    expect(ParsePseudoToolCalls::stripMarkup($raw))->toBe('Here is a summary.');
});
