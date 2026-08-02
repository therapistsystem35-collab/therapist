<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Enums\ToolDomain;
use App\Domains\AiAssistant\Enums\ToolProfile;
use App\Domains\AiAssistant\Enums\ToolResultMode;
use App\Domains\AiAssistant\Support\DetectToolProfile;
use App\Domains\AiAssistant\Support\FormatDirectToolReply;
use App\Domains\AiAssistant\Support\ToolProfileManifest;
use App\Domains\AiAssistant\Support\ToolResultBudget;

it('picks basic profile for common patient and appointment lookups', function (): void {
    expect(DetectToolProfile::match('Find patient Ahmad', ToolDomain::Patients))->toBe(ToolProfile::Basic)
        ->and(DetectToolProfile::match("Show Ali's appointments", ToolDomain::Appointments))->toBe(ToolProfile::Basic)
        ->and(DetectToolProfile::match('what is my attendance rate', ToolDomain::Statistics))->toBe(ToolProfile::Basic);
});

it('picks detailed profile when clinical depth is requested', function (): void {
    expect(DetectToolProfile::match('Show diagnosis for patient Ahmad', ToolDomain::Patients))->toBe(ToolProfile::Detailed)
        ->and(DetectToolProfile::match('what cases patient P-0001 have?', ToolDomain::Patients))->toBe(ToolProfile::Detailed)
        ->and(DetectToolProfile::match('List missed appointments last week', ToolDomain::Appointments))->toBe(ToolProfile::Detailed)
        ->and(DetectToolProfile::match('Show assigned exercises for this case', ToolDomain::Exercises))->toBe(ToolProfile::Detailed);
});

it('keeps simple patient lookups on basic (not bare history)', function (): void {
    expect(DetectToolProfile::match('Find patient Ahmad', ToolDomain::Patients))->toBe(ToolProfile::Basic)
        ->and(DetectToolProfile::match('how many patients do I have?', ToolDomain::Patients))->toBe(ToolProfile::Basic);
});

it('keeps basic profiles at most three tools', function (): void {
    foreach (ToolDomain::cases() as $domain) {
        if ($domain === ToolDomain::General) {
            continue;
        }

        $basic = ToolProfileManifest::tools($domain, ToolProfile::Basic);
        expect(count($basic))->toBeLessThanOrEqual(3)
            ->and(count($basic))->toBeLessThanOrEqual(count(ToolProfileManifest::tools($domain, ToolProfile::Detailed)));
    }
});

it('budgets searchPatients list items to id name file_no', function (): void {
    $payload = ToolResultBudget::apply('searchPatients', [
        'patients' => [
            [
                'id' => 1,
                'name' => 'Ali',
                'file_no' => 'P-0001',
                'status' => 'active',
                'phone' => '555',
            ],
        ],
    ], ToolResultMode::Summary);

    expect($payload['patients'][0])->toBe([
        'id' => 1,
        'name' => 'Ali',
        'file_no' => 'P-0001',
    ]);
});

it('formats direct patientCount replies', function (): void {
    expect(FormatDirectToolReply::format('patientCount', ['count' => 12, 'status' => 'active']))
        ->toBe('You have 12 patients (active).')
        ->and(FormatDirectToolReply::format('searchPatients', [
            'patients' => [
                ['id' => 1, 'name' => 'Ali', 'file_no' => 'P-0001'],
                ['id' => 2, 'name' => 'Sara', 'file_no' => 'P-0002'],
            ],
        ]))->toBeNull();
});
