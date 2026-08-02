<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Capabilities\Database\DatabaseToolRegistry;
use App\Domains\AiAssistant\Enums\ToolDomain;
use App\Domains\AiAssistant\Enums\ToolDomainRouteSource;
use App\Domains\AiAssistant\Support\DetectToolDomain;
use App\Domains\AiAssistant\Support\ToolDomainManifest;

it('routes clear appointment and patient messages via rules', function (): void {
    expect(DetectToolDomain::match("Show Ali's appointments")?->domain)->toBe(ToolDomain::Appointments)
        ->and(DetectToolDomain::match('Find patient Ahmad')?->domain)->toBe(ToolDomain::Patients)
        ->and(DetectToolDomain::match('patient file P-0001')?->domain)->toBe(ToolDomain::Patients)
        ->and(DetectToolDomain::match('what is my attendance rate')?->domain)->toBe(ToolDomain::Statistics)
        ->and(DetectToolDomain::match("Show Ali's appointments")?->source)->toBe(ToolDomainRouteSource::Rules);
});

it('returns null when domain rules cannot decide', function (): void {
    expect(DetectToolDomain::match('help me with something vague'))->toBeNull();
});

it('keeps every registered tool in a primary domain and loads slim declarations', function (): void {
    $registry = app(DatabaseToolRegistry::class);
    $registered = $registry->names();
    $primary = ToolDomainManifest::primaryToolNames();

    sort($registered);
    $primarySorted = $primary;
    sort($primarySorted);

    expect($primarySorted)->toBe($registered);

    $patientTools = $registry->declarationsFor(ToolDomain::Patients);
    $allTools = $registry->geminiToolDeclarations();

    expect(count($patientTools))->toBeLessThan(count($allTools))
        ->and(count($patientTools))->toBe(count(ToolDomainManifest::tools(ToolDomain::Patients)))
        ->and(count($allTools))->toBeGreaterThan(20);
});
