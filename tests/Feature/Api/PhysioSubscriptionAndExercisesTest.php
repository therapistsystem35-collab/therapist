<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->withoutVite();
});

it('shows the therapist subscription account and ignores a client amount', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->subDay(),
    ]);
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Preview Checkout Plan',
        'price' => 40.0,
        'max_patients' => 50,
        'max_storage_mb' => 1024,
        'is_active' => true,
        'has_1_month' => true,
        'has_12_month' => true,
    ]);

    $page = $this->actingAs($user)
        ->getJson('/api/physio/subscription')
        ->assertOk()
        ->assertJsonPath('data.plans_purchase_enabled', true);

    $planId = (string) collect($page->json('data.plans'))->firstWhere('name', 'Preview Checkout Plan')['id'];

    $subscribed = $this->postJson('/api/physio/subscription', [
        'plan_id' => $planId,
        'duration_months' => 12,
        'amount' => 1,
        'total_price' => 1,
    ])->assertOk();

    $latest = Subscription::query()->where('therapist_id', $user->id)->orderByDesc('id')->first();
    $payment = Payment::query()->where('subscription_id', $latest?->id)->first();

    expect(EncryptedId::decode($planId))->toBe((int) $plan->id)
        ->and((float) $latest?->total_price)->toBeGreaterThan(1)
        ->and((float) $payment?->amount)->toBe((float) $latest?->total_price)
        ->and($subscribed->json('data.thank_you.planName'))->toBe('Preview Checkout Plan')
        ->and($subscribed->json('data.thank_you.totalLabel'))->not->toBe('$1');

    Carbon::setTestNow();
});

it('keeps the subscription and exercise filament pages for livewire and redirects browser visits', function (): void {
    config(['theralink.react_preview' => true]);
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $exercise = Exercise::query()->create([
        'user_id' => $user->id,
        'name' => 'Preview Row',
        'is_default' => false,
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get('/physio-dashboard/subscription')
        ->assertOk()
        ->assertSee('id="root"', false);
    $this->get('/physio-dashboard/exercises')
        ->assertOk()
        ->assertSee('id="root"', false);
    $details = $this->get('/physio-dashboard/exercises/details?exercise='.$exercise->id);
    $location = (string) $details->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
    expect($location)->toContain('/physio-dashboard/exercises/details')
        ->and($location)->not->toContain('/next/')
        ->and(EncryptedId::decode((string) ($query['exercise'] ?? '')))->toBe((int) $exercise->id);
});

it('lists only the therapist library and hides raw ids', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($other)->create();
    $mine = Exercise::query()->create([
        'user_id' => $user->id,
        'name' => 'Own Bridge',
        'is_default' => false,
        'is_active' => true,
    ]);
    $shared = Exercise::query()->create([
        'user_id' => $other->id,
        'name' => 'Shared Default Bridge',
        'is_default' => true,
        'is_active' => true,
    ]);

    $response = $this->actingAs($user)
        ->getJson('/api/physio/exercises?q=Bridge')
        ->assertOk();

    $names = collect($response->json('data'))->pluck('name');
    expect($names)->toContain('Own Bridge')
        ->and($names)->toContain('Shared Default Bridge')
        ->and($response->json('data.0'))->not->toHaveKey('user_id');

    expect(EncryptedId::decode((string) collect($response->json('data'))->firstWhere('name', 'Own Bridge')['id']))->toBe((int) $mine->id);

    $this->postJson('/api/physio/exercises/'.EncryptedId::encode((int) $shared->id).'/active', ['is_active' => false])
        ->assertOk();

    expect($shared->refresh()->is_active)->toBeTrue();

    $this->actingAs($other)
        ->putJson('/api/physio/exercises/'.EncryptedId::encode((int) $mine->id), [
            'name' => 'Taken',
            'is_active' => true,
        ])
        ->assertForbidden();

    expect($mine->refresh()->name)->toBe('Own Bridge');
});

it('creates updates and deletes an owned exercise', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    $created = $this->actingAs($user)
        ->postJson('/api/physio/exercises', [
            'name' => 'New Bridge',
            'desc' => 'Core strength',
            'instructions' => 'Lift hips.',
            'video_url' => '',
            'target_munscle' => 'Not specified',
            'body_area' => 'Not specified',
            'difficulety_klevel' => 'Not specified',
            'equipment_needed' => '',
            'is_active' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.name', 'New Bridge')
        ->assertJsonPath('data.warning', null);

    $id = EncryptedId::decode((string) $created->json('data.id'));
    expect(Exercise::query()->whereKey($id)->where('user_id', $user->id)->exists())->toBeTrue();

    $this->actingAs($user)
        ->putJson('/api/physio/exercises/'.EncryptedId::encode($id), [
            'name' => 'Updated Bridge',
            'desc' => 'Core strength',
            'instructions' => 'Lift hips.',
            'video_url' => '',
            'target_munscle' => 'Not specified',
            'body_area' => 'Not specified',
            'difficulety_klevel' => 'Not specified',
            'equipment_needed' => '',
            'is_active' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Updated Bridge')
        ->assertJsonMissingPath('data.exercise');

    expect(Exercise::query()->whereKey($id)->value('name'))->toBe('Updated Bridge');

    $this->actingAs($user)
        ->deleteJson('/api/physio/exercises/'.EncryptedId::encode($id))
        ->assertOk()
        ->assertJsonPath('data.deleted', true)
        ->assertJsonPath('data.name', 'Updated Bridge');

    expect(Exercise::query()->whereKey($id)->exists())->toBeFalse();
});

it('returns exercise details and only this therapist session rows', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($other)->create();
    $patient = User::factory()->patient()->create(['first_name' => 'Sam', 'last_name' => 'Usage']);
    $exercise = Exercise::query()->create([
        'user_id' => $user->id,
        'name' => 'Usage Bridge',
        'instructions' => "1. Lie back.\n2. Lift.",
        'is_default' => false,
        'is_active' => true,
    ]);
    $injury = Injury::query()->create(['user_id' => $patient->id, 'therapist_id' => $user->id, 'title' => 'Own case']);
    $otherInjury = Injury::query()->create(['user_id' => $patient->id, 'therapist_id' => $other->id, 'title' => 'Other case']);
    $session = WorkoutSession::query()->create(['injury_id' => $injury->id, 'therapist_id' => $user->id, 'session_date' => '2026-05-01']);
    WorkoutSession::query()->create(['injury_id' => $otherInjury->id, 'therapist_id' => $other->id, 'session_date' => '2026-05-02']);
    SessionExercise::query()->create(['session_id' => $session->id, 'exercise_id' => $exercise->id, 'sets' => 3, 'reps' => 10]);
    SessionExercise::query()->create(['session_id' => WorkoutSession::query()->where('injury_id', $otherInjury->id)->value('id'), 'exercise_id' => $exercise->id, 'sets' => 9]);

    $token = EncryptedId::encode((int) $exercise->id);

    $this->actingAs($user)
        ->getJson('/api/physio/exercises/'.$token)
        ->assertOk()
        ->assertJsonPath('data.name', 'Usage Bridge')
        ->assertJsonPath('data.instruction_steps.1', 'Lift.');

    $usage = $this->getJson('/api/physio/exercises/'.$token.'/usage')
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 1);

    expect((string) $usage->json('data.rows.0.patient_name'))->toContain('Sam');

    expect($usage->json('data.rows.0'))->not->toHaveKey('patient_user_id')
        ->and(EncryptedId::decode((string) $usage->json('data.patient_filter_options.0.id')))->toBe((int) $patient->id);

    $this->actingAs($other)->getJson('/api/physio/exercises/'.$token.'/usage')->assertNotFound();
});

it('answers the library list, details and usage in their documented shape', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $exercise = Exercise::query()->create(['user_id' => $user->id, 'name' => 'Shape Bridge', 'is_default' => false, 'is_active' => true]);
    $token = EncryptedId::encode((int) $exercise->id);

    $this->actingAs($user)
        ->getJson('/api/physio/exercises')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [['id', 'name', 'is_active', 'is_default', 'can_edit', 'can_pin', 'can_toggle_active', 'is_pinned', 'body_area', 'target_munscle', 'difficulety_klevel', 'cover_url']],
            'meta' => ['total', 'per_page', 'current_page', 'has_more'],
            'stats' => ['total', 'myCustom', 'defaultLibrary'],
            'pinned_count',
            'catalog' => ['body_areas', 'target_muscles', 'difficulties', 'legacy', 'not_specified'],
            'filterOptions' => ['target_muscles_by_body_area'],
        ])
        ->assertJsonMissingPath('data.0.session_exercise_count');

    $this->getJson('/api/physio/exercises/'.$token)
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'id', 'name', 'can_edit', 'can_delete', 'desc', 'video_url', 'equipment_needed', 'body_area_label', 'difficulty_label',
                'target_muscle_label', 'instruction_steps', 'documents', 'legacy', 'catalog',
                'edit' => ['name', 'desc', 'instructions', 'video_url', 'target_munscle', 'body_area', 'difficulety_klevel', 'equipment_needed', 'is_active'],
            ],
        ]);

    $this->getJson('/api/physio/exercises/'.$token.'/usage')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'rows',
                'pagination' => ['total', 'per_page', 'current_page', 'last_page', 'from', 'to', 'capped', 'full_total'],
                'stats' => ['total', 'unique_patients', 'unique_sessions'],
                'patient_filter_options',
                'injury_filter_options',
            ],
        ]);
});

it('keeps the exercise form field names and messages on a 422', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $exercise = Exercise::query()->create(['user_id' => $user->id, 'name' => 'Own Row', 'is_default' => false, 'is_active' => true]);
    $token = EncryptedId::encode((int) $exercise->id);

    $this->actingAs($user)
        ->postJson('/api/physio/exercises', ['name' => '', 'body_area' => 'Moon', 'is_active' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name' => 'Exercise name is required.', 'body_area' => 'Invalid body area.']);

    $this->postJson('/api/physio/exercises/'.$token.'/documents', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file' => 'Please choose a file to upload.']);

    $this->postJson('/api/physio/exercises/active', ['ids' => [], 'is_active' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['ids']);
});

it('pins an own exercise and refuses another therapist', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($other)->create();
    $exercise = Exercise::query()->create(['user_id' => $user->id, 'name' => 'Pinned Row', 'is_default' => false, 'is_active' => true]);
    $token = EncryptedId::encode((int) $exercise->id);

    $this->actingAs($user)
        ->postJson('/api/physio/exercises/'.$token.'/pin')
        ->assertOk()
        ->assertJsonPath('data.is_pinned', true)
        ->assertJsonPath('data.pinned_count', 1);

    $this->actingAs($other)->postJson('/api/physio/exercises/'.$token.'/pin')->assertForbidden();
    $this->getJson('/api/physio/exercises/'.$token)->assertNotFound();
    $this->deleteJson('/api/physio/exercises/'.$token)->assertForbidden();

    expect(Exercise::query()->whereKey($exercise->id)->exists())->toBeTrue();
});

it('keeps the filtered patient and case tokens in the usage filter options so the selects still match', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $patient = User::factory()->patient()->create();
    $exercise = Exercise::query()->create(['user_id' => $user->id, 'name' => 'Stable', 'is_default' => false, 'is_active' => true]);
    $injury = Injury::query()->create(['user_id' => $patient->id, 'therapist_id' => $user->id, 'title' => 'Case']);
    $session = WorkoutSession::query()->create(['injury_id' => $injury->id, 'therapist_id' => $user->id, 'session_date' => '2026-05-01']);
    SessionExercise::query()->create(['session_id' => $session->id, 'exercise_id' => $exercise->id, 'sets' => 3, 'reps' => 10]);
    $url = '/api/physio/exercises/'.EncryptedId::encode((int) $exercise->id).'/usage';

    $first = $this->actingAs($user)->getJson($url)->assertOk();
    $patientToken = (string) $first->json('data.patient_filter_options.0.id');
    $injuryToken = (string) $first->json('data.injury_filter_options.0.id');

    $this->getJson($url.'?'.http_build_query(['patient_id' => $patientToken, 'injury_id' => $injuryToken]))
        ->assertOk()
        ->assertJsonPath('data.patient_filter_options.0.id', $patientToken)
        ->assertJsonPath('data.injury_filter_options.0.id', $injuryToken);
});
