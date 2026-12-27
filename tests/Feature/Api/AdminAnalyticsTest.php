<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Http\Resources\Admin\Analytics\AnalyticsSectionResource;

it('answers the analytics filter meta in its shape', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create(['first_name' => 'Rana', 'middle_name' => null, 'last_name' => 'Filter']);

    $this->actingAs($admin)
        ->getJson('/api/admin/analytics?'.http_build_query([
            'period' => '30_days',
            'compare' => 1,
            'therapist' => EncryptedId::encode((int) $therapist->id),
        ]))
        ->assertOk()
        ->assertJsonStructure([
            'data' => ['summary', 'cache' => ['seconds', 'label'], 'plans', 'selected_therapist', 'sections'],
        ])
        ->assertJsonPath('data.selected_therapist', 'Rana Filter');
});

it('suggests therapists for the analytics filter with encrypted user ids', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create(['first_name' => 'Zeina', 'last_name' => 'Suggest']);
    TherapistProfile::factory()->create(['user_id' => $therapist->id]);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/analytics/therapists?q=zeina')
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'name']]])
        ->assertJsonPath('data.0.name', 'Zeina Suggest');

    expect(EncryptedId::decode((string) $response->json('data.0.id')))->toBe((int) $therapist->id);

    $this->getJson('/api/admin/analytics/therapists?q=')
        ->assertOk()
        ->assertExactJson(['data' => []]);
});

it('rejects a tampered analytics plan or therapist id with the field name', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $this->getJson('/api/admin/analytics?plan=not-encrypted')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['planId']);
    $this->getJson('/api/admin/analytics/sections/kpi_primary?therapist=not-encrypted')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['therapistId']);
});

it('refuses analytics therapist suggestions to a therapist', function (): void {
    $this->actingAs(User::factory()->therapist()->create())
        ->getJson('/api/admin/analytics/therapists?q=a')
        ->assertForbidden();
});

it('formats the tracking-start days of a section as display dates', function (): void {
    $payload = (new AnalyticsSectionResource([
        'weekly' => ['tracking_started_on' => '2026-09-27'],
        'whatsapp' => ['delivery_started_on' => '2026-10-06', 'delivery_tracked' => true],
        'usage' => ['tracking_started_on' => 'Oct 6, 2026'],
    ]))->toArray(request());

    expect($payload['weekly']['tracking_started_on'])->toBe('Sep 27, 2026')
        ->and($payload['whatsapp']['delivery_started_on'])->toBe('Oct 6, 2026')
        ->and($payload['usage']['tracking_started_on'])->toBe('Oct 6, 2026');
});

it('serves the analytics hour and weekday grids as lists, not key-stripped maps', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $usage = $this->getJson('/api/admin/analytics/sections/therapist_usage?period=30_days')->assertOk()->json('data');
    expect($usage['hours'])->toBe(range(0, 23))
        ->and($usage['by_hour'])->toHaveCount(24)->and(array_is_list($usage['by_hour']))->toBeTrue()
        ->and($usage['by_day'])->toHaveCount(7)
        ->and($usage['rows'])->toHaveCount(7)
        ->and($usage['rows'][0]['cells'])->toHaveCount(24);

    $heatmap = $this->getJson('/api/admin/analytics/sections/sessions_heatmap?period=30_days')->assertOk()->json('data');
    $cells = $heatmap['heatmap']['rows'][0]['cells'] ?? $heatmap['rows'][0]['cells'] ?? [];
    expect($cells)->not->toBeEmpty()->and(array_is_list($cells))->toBeTrue();
});
