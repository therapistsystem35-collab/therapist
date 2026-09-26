<?php

declare(strict_types=1);

use App\Core\AgenticAi\Enums\CaseAgentBriefRequestStatus;
use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\AgenticAi\Models\CaseAgentBriefRequest;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\AiUsage;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

function seedAiUsageRequest(
    CaseAgentBrief $brief,
    string $label,
    int $prompt,
    int $completion,
    CaseAgentBriefRequestStatus $status = CaseAgentBriefRequestStatus::Success,
    ?Carbon $at = null,
): CaseAgentBriefRequest {
    return CaseAgentBriefRequest::query()->create([
        'case_agent_brief_id' => $brief->id,
        'injury_id' => $brief->injury_id,
        'patient_id' => $brief->patient_id,
        'therapist_id' => $brief->therapist_id,
        'label' => $label,
        'model' => 'gpt-5.4-mini',
        'status' => $status,
        'duration_ms' => 1200,
        'prompt_tokens' => $prompt,
        'completion_tokens' => $completion,
        'total_tokens' => $prompt + $completion,
        'request_messages' => [['role' => 'user', 'content' => 'secret-toon-payload']],
        'response_body' => ['content' => 'secret-clinic-card'],
        'created_at' => $at ?? now(),
    ]);
}

it('forbids therapist users from the admin ai usage page over HTTP', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    $this->actingAs($therapist)->get('/admin-dashboard/ai-usage')->assertRedirect();
});

it('forbids therapist users from the admin ai usage Livewire page', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    $this->actingAs($therapist);

    Livewire::test(AiUsage::class)->assertForbidden();
});

it('forbids patient users from the admin ai usage page over HTTP', function (): void {
    $patient = User::factory()->patient()->create();

    $this->actingAs($patient)->get('/admin-dashboard/ai-usage')->assertRedirect();
});

it('shows usage stats, charts, and request rows without clinical payloads', function (): void {
    Carbon::setTestNow('2026-09-15 10:00:00');

    $admin = User::factory()->admin()->create();
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();
    $brief = CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $therapist->user_id,
        'status' => CaseAgentBriefStatus::Ready,
    ]);

    seedAiUsageRequest($brief, 'request_1', 5400, 900);
    seedAiUsageRequest($brief, 'request_2', 20000, 1400);

    $this->actingAs($admin);

    $component = Livewire::test(AiUsage::class)->assertSuccessful();

    expect($component->get('summary.request_count'))->toBe(2)
        ->and($component->get('summary.prompt_tokens'))->toBe(25400)
        ->and($component->get('summary.completion_tokens'))->toBe(2300)
        ->and($component->get('summary.total_tokens'))->toBe(27700)
        ->and($component->get('summary.therapist_count'))->toBe(1)
        ->and($component->get('chartPayload'))->toBeArray()
        ->and($component->get('chartPayload')['dailyTokens']['has_data'] ?? false)->toBeTrue()
        ->and($component->get('chartPayload')['dailyTokens']['requests'] ?? [])->not->toBeEmpty()
        ->and($component->get('chartPayload')['labelSplit']['has_data'] ?? false)->toBeTrue()
        ->and($component->get('chartsLoaded'))->toBeTrue();

    $component
        ->assertSee('Tokens over time')
        ->assertSee('By request')
        ->assertSee('Requests over time')
        ->assertSee('admin-ai-usage-daily-requests', false)
        ->assertSee('Clinical tools')
        ->assertSee('Clinic card')
        ->assertSee('gpt-5.4-mini')
        ->assertDontSee('secret-toon-payload')
        ->assertDontSee('secret-clinic-card');

    Carbon::setTestNow();
});

it('filters the request table when the request pill changes', function (): void {
    Carbon::setTestNow('2026-09-15 10:00:00');

    $admin = User::factory()->admin()->create();
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();
    $brief = CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $therapist->user_id,
        'status' => CaseAgentBriefStatus::Ready,
    ]);

    seedAiUsageRequest($brief, 'request_1', 100, 10);
    seedAiUsageRequest($brief, 'request_2', 200, 20);

    $this->actingAs($admin);

    Livewire::test(AiUsage::class)
        ->set('labelFilter', 'request_1')
        ->assertSet('summary.request_count', 1)
        ->assertSet('summary.prompt_tokens', 100)
        ->assertSet('summary.total_tokens', 110)
        ->assertSee('1.2s');

    Carbon::setTestNow();
});

it('rejects an incomplete custom date range and clears lying inputs', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(AiUsage::class)
        ->call('setPeriod', 'monthly')
        ->set('dateFrom', '2026-01-01')
        ->set('dateTo', '')
        ->call('applyFilters')
        ->assertSet('dateFrom', '')
        ->assertSet('dateTo', '')
        ->assertNotified();
});

it('clears custom dates when switching period pills', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(AiUsage::class)
        ->set('dateFrom', '2026-01-01')
        ->set('dateTo', '2026-01-31')
        ->call('applyFilters')
        ->call('setPeriod', 'weekly')
        ->assertSet('dateFrom', '')
        ->assertSet('dateTo', '')
        ->assertSet('period', 'weekly');
});

it('shows a true-empty state when no requests exist', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(AiUsage::class)
        ->assertSee('No AI requests yet')
        ->assertSee('No token history yet')
        ->assertSee('No request history yet');
});
