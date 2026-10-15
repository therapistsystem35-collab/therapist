<?php

declare(strict_types=1);

use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\AgenticAi\Models\CaseAgentBriefUsage;
use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\CaseAgentBriefUsageMeter;
use App\Filament\Physio\Patients\Livewire\CaseAgentBriefSheet;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;

it('renders the case brief header button on case detail', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    grantCaseAgentBriefAccess((int) $user->id);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();

    CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $user->id,
        'status' => CaseAgentBriefStatus::Ready,
        'brief_sections' => [
            'en' => [['heading' => 'Do now', 'body' => 'Hidden until the sheet opens.']],
            'ar' => [],
        ],
    ]);

    $this->actingAs($user);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->assertSee('Case brief', false)
        ->assertSee('data-open-case-agent-brief', false)
        ->assertSee('data-case-agent-brief', false)
        ->assertDontSee('Hidden until the sheet opens.');
});

it('starts a brief and shows do now and picture cards', function (): void {
    fakeCaseAgentBriefCompletions();

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    grantCaseAgentBriefAccess((int) $user->id);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();

    $this->actingAs($user);

    Livewire::test(CaseAgentBriefSheet::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
    ])
        ->call('start')
        ->assertSet('status', 'ready')
        ->assertSee('Do now')
        ->assertSee('Picture')
        ->assertDontSee('Say')
        ->assertDontSee('This is a load-sensitive knee, not a dangerous one.')
        ->assertSee('English')
        ->assertSee('العربية')
        ->assertSee('Regenerate')
        ->assertDontSee('secret.pdf')
        ->assertSee('Diff')
        ->assertSee('History')
        ->assertDontSee('View diff')
        ->assertSee('افعل الآن')
        ->assertDontSee('قل للمريض')
        ->assertDontSee('هذه ركبة حساسة للحمل وليست خطرة.')
        ->call('showDiff')
        ->assertSet('sheetTab', 'diff')
        ->assertSee('Nothing new since this brief')
        ->assertDontSee('patient_main.first_name');

    $brief = CaseAgentBrief::query()->where('injury_id', $case->id)->first();

    expect($brief)->not->toBeNull()
        ->and($brief->status)->toBe(CaseAgentBriefStatus::Ready)
        ->and($brief->request_context)->toBeArray()
        ->and($brief->request_context['case_id'])->toBe((int) $case->id)
        ->and($brief->attached_document_names)->not->toContain('secret.pdf');
});

it('asks to regenerate when a ready brief has no snapshot', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();

    CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $user->id,
        'status' => CaseAgentBriefStatus::Ready,
        'brief_markdown' => '## EN\n### Do now\nTreat.',
        'brief_sections' => [
            'en' => [['heading' => 'Do now', 'body' => 'Treat.']],
            'ar' => [],
        ],
    ]);

    $this->actingAs($user);

    Livewire::test(CaseAgentBriefSheet::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
    ])
        ->call('loadForOpen')
        ->assertSee('Diff')
        ->call('showDiff')
        ->assertSet('sheetTab', 'diff')
        ->assertSee('Regenerate to capture what was sent.')
        ->assertDontSee('Nothing new since this brief');
});

it('shows only chart fields that changed after the brief', function (): void {
    fakeCaseAgentBriefCompletions();

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    grantCaseAgentBriefAccess((int) $user->id);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create([
        'title' => 'Right knee pain',
    ]);

    $this->actingAs($user);

    $sheet = Livewire::test(CaseAgentBriefSheet::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
    ])
        ->call('start')
        ->assertSet('status', 'ready');

    $case->update(['title' => 'Left knee pain after stairs']);

    $sheet->call('showDiff')
        ->assertSee('Changed')
        ->assertSee('Case · case.title')
        ->assertSee('Right knee pain')
        ->assertSee('Left knee pain after stairs')
        ->assertSee('pcd-agent-brief__diff-table-row', false)
        ->assertDontSee('patient_main.first_name')
        ->call('showDiff')
        ->assertSee('Left knee pain after stairs');
});

it('shows all reasoning steps without request labels', function (): void {
    Bus::fake();

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    grantCaseAgentBriefAccess((int) $user->id);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();

    $this->actingAs($user);

    $sheet = Livewire::test(CaseAgentBriefSheet::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
    ])
        ->call('start')
        ->assertSet('status', 'pending')
        ->assertSet('stepIndex', 0)
        ->assertSee('Reading the case')
        ->assertSee('Selecting clinical references')
        ->assertSee('Attaching knowledge')
        ->assertSee('Drafting the brief')
        ->assertSee('Preparing the Arabic version')
        ->assertSee('Saving')
        ->assertDontSee('Reviewing the case')
        ->assertDontSee('Loading knowledge')
        ->assertDontSee('Request 1')
        ->assertDontSee('Request 2')
        ->assertSee('pcd-agent-brief__steps', false)
        ->assertSee('pcd-agent-brief__step-spinner', false);

    $brief = CaseAgentBrief::query()->where('injury_id', $case->id)->first();
    expect($brief)->not->toBeNull();

    $brief->update(['step_index' => 1]);

    $sheet->call('refreshStatus')
        ->assertSet('status', 'pending')
        ->assertSet('stepIndex', 1);

    $brief->update(['step_index' => 2]);

    $sheet->call('refreshStatus')
        ->assertSet('status', 'pending')
        ->assertSet('stepIndex', 2);

    $brief->update(['step_index' => 3]);

    $sheet->call('refreshStatus')
        ->assertSet('status', 'pending')
        ->assertSet('stepIndex', 3);
});

it('shows the reasoning steps again when regenerating a ready brief', function (): void {
    Bus::fake();

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    grantCaseAgentBriefAccess((int) $user->id);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();

    CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $user->id,
        'status' => CaseAgentBriefStatus::Ready,
        'brief_markdown' => '## EN\n### Do now\nKeep the old clinic card hidden.',
        'brief_sections' => [
            'en' => [['heading' => 'Do now', 'body' => 'Keep the old clinic card hidden.']],
            'ar' => [],
        ],
    ]);

    $this->actingAs($user);

    Livewire::test(CaseAgentBriefSheet::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
    ])
        ->call('loadForOpen')
        ->assertSee('Keep the old clinic card hidden.')
        ->call('start')
        ->assertSet('status', 'pending')
        ->assertSet('briefLocale', 'en')
        ->assertSee('Reading the case')
        ->assertSee('Selecting clinical references')
        ->assertSee('Attaching knowledge')
        ->assertSee('Drafting the brief')
        ->assertSee('Preparing the Arabic version')
        ->assertSee('Saving')
        ->assertDontSee('Reviewing the case')
        ->assertDontSee('Request 1')
        ->assertSee('pcd-agent-brief__steps', false)
        ->assertSee('pcd-agent-brief__step-spinner', false)
        ->assertDontSee('Keep the old clinic card hidden.')
        ->assertDontSee('Clinic card — check it, then you decide.');
});

it('styles the sidebar usage meter as a light chip on the colored theme', function (): void {
    $css = (string) file_get_contents(base_path('public/css/filament/Physio/laralcn-sidebar.css'));

    expect($css)
        ->toContain('.physio-brief-usage-slot')
        ->toContain("html[data-theme='colored'] .physio-brief-usage")
        ->toContain("html[data-theme='colored'] .physio-brief-usage__fill")
        ->toContain('background: #4caf93;');
});

it('shows case brief usage in the sidebar meter', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    grantCaseAgentBriefAccess((int) $user->id);

    $this->actingAs($user);

    Livewire::test(CaseAgentBriefUsageMeter::class)
        ->assertSee('Case briefs')
        ->assertSee('0 / 40')
        ->dispatch('case-agent-brief-usage-changed')
        ->assertSee('0 / 40');
});

it('hides the sidebar meter when the therapist has no active brief access', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(CaseAgentBriefUsageMeter::class)
        ->assertSet('enabled', false)
        ->assertDontSee('Case briefs')
        ->assertDontSee('0 / 40');
});

it('hides the case brief button when the therapist has no active brief access', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();

    $this->actingAs($user);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->assertSet('canUseCaseBrief', false)
        ->assertDontSee('data-open-case-agent-brief', false);
});

it('forbids another therapist from opening the sheet', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->create();

    $this->actingAs($other);

    Livewire::test(CaseAgentBriefSheet::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
    ])->assertForbidden();
});

it('opens a previous brief and discards it without changing the request count', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();

    CaseAgentBriefUsage::query()->create([
        'therapist_id' => $user->id,
        'used_count' => 2,
    ]);

    $archived = CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $user->id,
        'status' => CaseAgentBriefStatus::Archived,
        'brief_markdown' => '## EN\n### Do now\nOld plan.',
        'brief_sections' => [
            'en' => [['heading' => 'Do now', 'body' => 'Old plan.']],
            'ar' => [],
        ],
        'preview' => 'Old plan.',
        'created_at' => now()->subDay(),
    ]);

    CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $user->id,
        'status' => CaseAgentBriefStatus::Ready,
        'brief_markdown' => '## EN\n### Do now\nNew plan.',
        'brief_sections' => [
            'en' => [['heading' => 'Do now', 'body' => 'New plan.']],
            'ar' => [],
        ],
    ]);

    $this->actingAs($user);

    Livewire::test(CaseAgentBriefSheet::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
    ])
        ->assertSee('History')
        ->call('showHistory')
        ->assertSet('sheetTab', 'history')
        ->assertSee('Old plan.')
        ->assertSee('Previous briefs stay on file')
        ->assertSee('pcd-agent-brief__history-delete', false)
        ->call('openHistoryAt', 0)
        ->assertSet('historyBriefId', (int) $archived->id)
        ->assertSet('historyViewOpen', true)
        ->assertSee('Previous brief')
        ->assertSee('Old plan.')
        ->call('askDiscardHistoryAt', 0)
        ->assertSet('historyDeleteOpen', true)
        ->call('discardHistoryBrief')
        ->assertSet('historyBriefId', 0)
        ->assertSet('historyViewOpen', false)
        ->assertSet('historyDeleteOpen', false)
        ->assertDontSee('Old plan.')
        ->assertSee('No previous briefs');

    expect($archived->fresh()?->status)->toBe(CaseAgentBriefStatus::Discarded)
        ->and(CaseAgentBrief::query()->where('injury_id', $case->id)->count())->toBe(2)
        ->and(CaseAgentBriefUsage::query()->where('therapist_id', $user->id)->value('used_count'))->toBe(2);
});

it('opens this case history as the main sheet when the request limit is reached', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    grantCaseAgentBriefAccess((int) $user->id, 1);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();

    CaseAgentBriefUsage::query()->create([
        'therapist_id' => $user->id,
        'used_count' => 1,
    ]);

    CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $user->id,
        'status' => CaseAgentBriefStatus::Archived,
        'brief_sections' => [
            'en' => [['heading' => 'Do now', 'body' => 'Old plan.']],
            'ar' => [],
        ],
        'preview' => 'Old plan.',
        'created_at' => now()->subDay(),
    ]);

    $ready = CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $user->id,
        'status' => CaseAgentBriefStatus::Ready,
        'brief_sections' => [
            'en' => [['heading' => 'Do now', 'body' => 'Latest plan.']],
            'ar' => [],
        ],
        'preview' => 'Latest plan.',
    ]);

    $this->actingAs($user);

    Livewire::test(CaseAgentBriefSheet::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
    ])
        ->call('loadForOpen')
        ->assertSet('atLimit', true)
        ->assertSet('canGenerate', false)
        ->assertSet('sheetTab', 'history')
        ->assertSee('You have used all case brief requests.')
        ->assertSee('Old plan.')
        ->assertSee('Latest plan.')
        ->call('openHistoryAt', 0)
        ->assertSet('historyBriefId', (int) $ready->id)
        ->assertSet('historyViewOpen', true)
        ->assertSet('historyCanDelete', false)
        ->assertSee('Latest plan.')
        ->call('askDiscardHistoryAt', 0)
        ->assertForbidden();
});

it('shows the latest saved brief and try again after a failed generate', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    grantCaseAgentBriefAccess((int) $user->id);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();

    CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $user->id,
        'status' => CaseAgentBriefStatus::Archived,
        'brief_sections' => [
            'en' => [['heading' => 'Do now', 'body' => 'Keep the knee quiet this week.']],
            'ar' => [],
        ],
        'preview' => 'Keep the knee quiet this week.',
        'has_request_context' => true,
        'created_at' => now()->subHour(),
    ]);

    CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $user->id,
        'status' => CaseAgentBriefStatus::Failed,
        'brief_sections' => ['en' => [], 'ar' => []],
        'failed_message' => 'The case brief could not be generated. Try again.',
    ]);

    $this->actingAs($user);

    Livewire::test(CaseAgentBriefSheet::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
    ])
        ->call('loadForOpen')
        ->assertSet('status', 'failed')
        ->assertSet('canGenerate', true)
        ->assertSet('generateIdleLabel', 'Try again')
        ->assertSet('generateBusyLabel', 'Trying…')
        ->assertSet('sheetTab', 'brief')
        ->assertSee('Keep the knee quiet this week.')
        ->assertSee('Last generate failed. Showing the latest saved brief.')
        ->assertSee('Try again')
        ->assertDontSee('Brief not generated')
        ->assertDontSee('Start');
});

it('does not open a discarded brief', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();

    $discarded = CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $user->id,
        'status' => CaseAgentBriefStatus::Discarded,
        'brief_sections' => [
            'en' => [['heading' => 'Do now', 'body' => 'Hidden plan.']],
            'ar' => [],
        ],
    ]);

    $this->actingAs($user);

    Livewire::test(CaseAgentBriefSheet::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
    ])
        ->call('showHistory')
        ->assertDontSee('Hidden plan.')
        ->call('openHistoryBrief', EncryptedId::encode((int) $discarded->id))
        ->assertForbidden();
});
