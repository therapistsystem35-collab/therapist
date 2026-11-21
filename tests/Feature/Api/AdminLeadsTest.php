<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->withoutVite();
});

it('stores the submitted lead and lists the formatted phone', function (): void {
    Carbon::setTestNow('2026-11-01 12:00:00');
    $admin = User::factory()->admin()->create();

    $created = $this->actingAs($admin)
        ->postJson('/api/admin/leads', [
            'name' => 'Dr. Jane Smith',
            'phone' => '+96170123456',
            'status' => 'contacted',
            'source' => 'referral',
            'follow_up_date' => '2026-10-01',
            'notes' => 'Called about the clinic plan.',
        ])
        ->assertCreated()
        ->assertJsonStructure(['data' => ['id']]);

    $lead = TherapistLead::query()->where('name', 'Dr. Jane Smith')->firstOrFail();

    expect($lead->phone)->toBe('+96170123456')
        ->and($lead->phone_digits)->toBe('96170123456')
        ->and($lead->follow_up_date?->toDateString())->toBe('2026-10-01')
        ->and($lead->notes)->toBe('Called about the clinic plan.');

    expect(EncryptedId::decode((string) $created->json('data.id')))->toBe((int) $lead->id);

    $this->getJson('/api/admin/leads?overdue=1')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'rows' => [['id', 'name', 'phone', 'phone_display', 'status', 'status_label', 'badge', 'source', 'source_label', 'follow_up_date', 'follow_up_label', 'overdue', 'notes', 'notes_preview']],
                'status_options' => [['value', 'label']],
                'source_options' => [['value', 'label']],
                'phone_countries',
                'filters' => ['search', 'status', 'source', 'overdue_only', 'has_active_filters'],
            ],
            'meta' => ['total', 'per_page', 'current_page', 'last_page'],
        ])
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.rows.0.name', 'Dr. Jane Smith')
        ->assertJsonPath('data.rows.0.phone_display', app(PhoneDisplayFormatter::class)->format('+96170123456'))
        ->assertJsonPath('data.rows.0.follow_up_label', 'Oct 1, 2026')
        ->assertJsonPath('data.rows.0.overdue', true)
        ->assertJsonPath('data.rows.0.source_label', 'Referral')
        ->assertJsonPath('data.rows.0.badge', 'info');

    $this->postJson('/api/admin/leads', [
        'name' => 'Duplicate',
        'phone' => '+96170123456',
        'status' => 'not_contacted',
    ])->assertUnprocessable()
        ->assertJsonPath('errors.phone.0', 'This number is already a lead.');

    expect(TherapistLead::query()->count())->toBe(1);

    $this->postJson('/api/admin/leads', [
        'name' => '',
        'phone' => '70123456',
        'status' => 'nope',
    ])->assertUnprocessable()
        ->assertJsonPath('errors.name.0', 'Name is required.')
        ->assertJsonPath('errors.phone.0', 'Phone number must be in E.164 format.')
        ->assertJsonPath('errors.status.0', 'Please select a valid status.');

    Carbon::setTestNow();
});

it('rejects a phone already used by another lead and leaves the stored number', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $this->postJson('/api/admin/leads', [
        'name' => 'First',
        'phone' => '+96170111111',
        'status' => 'not_contacted',
    ])->assertCreated();

    $second = $this->postJson('/api/admin/leads', [
        'name' => 'Second',
        'phone' => '+96170222222',
        'status' => 'not_contacted',
    ])->assertCreated();

    $id = $second->json('data.id');

    $this->putJson('/api/admin/leads/'.$id, [
        'name' => 'Second updated',
        'phone' => '+96170111111',
        'status' => 'interested',
    ])->assertUnprocessable()
        ->assertJsonPath('errors.phone.0', 'This number is already a lead.');

    $stored = TherapistLead::query()->where('name', 'Second')->firstOrFail();
    expect($stored->phone)->toBe('+96170222222')
        ->and($stored->status->value)->toBe('not_contacted');

    $this->putJson('/api/admin/leads/'.$id, [
        'name' => 'Second updated',
        'phone' => '+96170333333',
        'status' => 'interested',
        'source' => null,
        'follow_up_date' => null,
        'notes' => null,
    ])->assertOk()
        ->assertJsonPath('data.updated', true);

    expect(TherapistLead::query()->where('name', 'Second updated')->value('phone'))->toBe('+96170333333');

    $this->deleteJson('/api/admin/leads/'.$id)
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    expect(TherapistLead::query()->where('phone_digits', '96170333333')->exists())->toBeFalse();
});

it('forbids a therapist from leads', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist)->getJson('/api/admin/leads')->assertForbidden();
    $this->postJson('/api/admin/leads', [
        'name' => 'Nope',
        'phone' => '+96170123456',
        'status' => 'not_contacted',
    ])->assertForbidden();
});

it('redirects leads to the react preview', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $this->get('/admin-dashboard/leads')->assertOk()->assertSee('id="root"', false);
});

it('lists leads imported with a google maps source', function (): void {
    $admin = User::factory()->admin()->create();

    TherapistLead::query()->create([
        'name' => 'Imported Lead',
        'phone' => '+96170123456',
        'phone_digits' => '96170123456',
        'status' => 'not_contacted',
        'source' => 'google_maps',
    ]);

    $this->actingAs($admin)
        ->getJson('/api/admin/leads')
        ->assertOk()
        ->assertJsonPath('data.rows.0.source', 'google_maps')
        ->assertJsonPath('data.rows.0.source_label', 'Google Maps');
});
