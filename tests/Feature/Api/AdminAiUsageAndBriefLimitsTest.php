<?php

declare(strict_types=1);

use App\Core\AgenticAi\Enums\CaseAgentBriefRequestStatus;
use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\AgenticAi\Models\CaseAgentBriefLimit;
use App\Core\AgenticAi\Models\CaseAgentBriefRequest;
use App\Core\AgenticAi\Models\CaseAgentBriefUsage;
use App\Core\AgenticAi\Support\AiUsageAdminCache;
use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->withoutVite();
    AiUsageAdminCache::bump();
});

it('reports the stored token totals and hides the clinical payload', function (): void {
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

    CaseAgentBriefRequest::query()->create([
        'case_agent_brief_id' => $brief->id,
        'injury_id' => $brief->injury_id,
        'patient_id' => $brief->patient_id,
        'therapist_id' => $brief->therapist_id,
        'label' => 'request_1',
        'model' => 'gpt-5.4-mini',
        'status' => CaseAgentBriefRequestStatus::Success,
        'duration_ms' => 1200,
        'prompt_tokens' => 5400,
        'completion_tokens' => 900,
        'total_tokens' => 6300,
        'request_messages' => [['role' => 'user', 'content' => 'secret-toon-payload']],
        'response_body' => ['content' => 'secret-clinic-card'],
        'created_at' => now(),
    ]);
    CaseAgentBriefRequest::query()->create([
        'case_agent_brief_id' => $brief->id,
        'injury_id' => $brief->injury_id,
        'patient_id' => $brief->patient_id,
        'therapist_id' => $brief->therapist_id,
        'label' => 'request_2',
        'model' => 'gpt-5.4-mini',
        'status' => CaseAgentBriefRequestStatus::Success,
        'duration_ms' => 800,
        'prompt_tokens' => 20000,
        'completion_tokens' => 1400,
        'total_tokens' => 21400,
        'created_at' => now(),
    ]);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/ai-usage?period=monthly')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'summary' => ['request_count', 'success_count', 'failed_count', 'prompt_tokens', 'completion_tokens', 'total_tokens', 'therapist_count'],
                'charts' => ['daily_tokens' => ['has_data', 'labels'], 'label_split' => ['has_data']],
                'requests' => [['id', 'created_at', 'therapist_name', 'status', 'model', 'total_tokens']],
                'has_any_requests',
                'cache' => ['seconds', 'label'],
                'filters' => ['period', 'date_from', 'date_to', 'label', 'status', 'has_active_filters'],
                'period_label',
            ],
            'meta' => ['current_page', 'last_page', 'per_page', 'total'],
        ])
        ->assertJsonPath('data.filters.has_active_filters', false)
        ->assertJsonPath('data.summary.request_count', 2)
        ->assertJsonPath('data.summary.prompt_tokens', 25400)
        ->assertJsonPath('data.summary.completion_tokens', 2300)
        ->assertJsonPath('data.summary.total_tokens', 27700)
        ->assertJsonPath('data.summary.therapist_count', 1)
        ->assertJsonPath('data.charts.daily_tokens.has_data', true)
        ->assertJsonPath('meta.total', 2);

    $body = $response->getContent();
    expect($body)->not->toContain('secret-toon-payload')
        ->and($body)->not->toContain('secret-clinic-card')
        ->and($body)->not->toContain('request_messages');

    $this->getJson('/api/admin/ai-usage?period=monthly&label=request_1')
        ->assertOk()
        ->assertJsonPath('data.summary.request_count', 1)
        ->assertJsonPath('data.summary.prompt_tokens', 5400)
        ->assertJsonPath('data.summary.total_tokens', 6300);

    Carbon::setTestNow();
});

it('rejects an incomplete ai usage date range', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson('/api/admin/ai-usage?date_from=2026-09-01')
        ->assertStatus(422)
        ->assertJsonValidationErrors('date_from');
});

it('stores the case brief limit the admin enters and refuses a limit below usage', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create([
        'first_name' => 'Lina',
        'last_name' => 'Haddad',
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $created = $this->actingAs($admin)
        ->postJson('/api/admin/ai-brief-limits', [
            'therapist_id' => EncryptedId::encode((int) $therapist->id),
            'request_limit' => 40,
        ])
        ->assertCreated()
        ->assertJsonStructure(['data' => ['id']]);

    expect(CaseAgentBriefLimit::query()->where('therapist_id', $therapist->id)->value('request_limit'))->toBe(40)
        ->and(EncryptedId::decode($created->json('data.id')))->toBe((int) CaseAgentBriefLimit::query()->where('therapist_id', $therapist->id)->value('id'));

    $this->getJson('/api/admin/ai-brief-limits')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'rows' => [['id', 'therapist_name', 'therapist_email', 'used', 'request_limit', 'status', 'status_label', 'min_limit']],
                'eligible_therapists',
                'default_limit',
                'max_limit',
                'filters' => ['search', 'status', 'has_active_filters'],
            ],
            'meta' => ['total', 'per_page', 'current_page', 'last_page'],
        ])
        ->assertJsonPath('data.rows.0.therapist_name', 'Lina Haddad')
        ->assertJsonPath('data.rows.0.used', 0)
        ->assertJsonPath('data.rows.0.request_limit', 40)
        ->assertJsonPath('data.rows.0.min_limit', 1);

    $this->postJson('/api/admin/ai-brief-limits', [
        'therapist_id' => EncryptedId::encode((int) $therapist->id),
        'request_limit' => 0,
    ])->assertStatus(422)->assertJsonValidationErrors('request_limit');

    CaseAgentBriefUsage::query()->create([
        'therapist_id' => $therapist->id,
        'used_count' => 8,
    ]);

    $id = $created->json('data.id');

    $this->putJson('/api/admin/ai-brief-limits/'.$id, ['request_limit' => 5])
        ->assertStatus(422)
        ->assertJsonPath('errors.request_limit.0', 'Limit cannot be below the 8 requests already used.');

    expect(CaseAgentBriefLimit::query()->where('therapist_id', $therapist->id)->value('request_limit'))->toBe(40);

    $this->putJson('/api/admin/ai-brief-limits/'.$id, ['request_limit' => 12])
        ->assertOk()
        ->assertJsonPath('data.updated', true);

    expect(CaseAgentBriefLimit::query()->where('therapist_id', $therapist->id)->value('request_limit'))->toBe(12);

    $toggled = $this->postJson('/api/admin/ai-brief-limits/'.$id.'/toggle')
        ->assertOk()
        ->assertJsonPath('data.status', 'inactive');

    expect(EncryptedId::decode((string) $toggled->json('data.id')))->toBe(EncryptedId::decode($id));
});

it('forbids a therapist from ai usage and brief limits', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist)->getJson('/api/admin/ai-usage')->assertForbidden();
    $this->getJson('/api/admin/ai-brief-limits')->assertForbidden();
    $this->postJson('/api/admin/ai-brief-limits', ['therapist_id' => 'x', 'request_limit' => 5])->assertForbidden();
});

it('redirects ai usage and brief limits to the react preview', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $this->get('/admin-dashboard/ai-usage')->assertOk()->assertSee('id="root"', false);
    $this->get('/admin-dashboard/ai-brief-limits')->assertOk()->assertSee('id="root"', false);
});
