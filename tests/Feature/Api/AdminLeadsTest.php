<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Leads;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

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
        ->assertOk()
        ->assertJsonPath('message', 'Lead created');

    $lead = TherapistLead::query()->where('name', 'Dr. Jane Smith')->firstOrFail();

    expect($lead->phone)->toBe('+96170123456')
        ->and($lead->phone_digits)->toBe('96170123456')
        ->and($lead->follow_up_date?->toDateString())->toBe('2026-10-01')
        ->and($lead->notes)->toBe('Called about the clinic plan.');

    $created->assertJsonPath('data.phone', '+96170123456');
    expect(EncryptedId::decode((string) $created->json('data.id')))->toBe((int) $lead->id);

    $this->getJson('/api/admin/leads?overdue=1')
        ->assertOk()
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
    ])->assertOk();

    $second = $this->postJson('/api/admin/leads', [
        'name' => 'Second',
        'phone' => '+96170222222',
        'status' => 'not_contacted',
    ])->assertOk();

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
        ->assertJsonPath('message', 'Lead updated')
        ->assertJsonPath('data.phone', '+96170333333');

    expect(TherapistLead::query()->where('name', 'Second updated')->value('phone'))->toBe('+96170333333');

    $this->deleteJson('/api/admin/leads/'.$id)
        ->assertOk()
        ->assertJsonPath('message', 'Lead deleted');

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

    $this->get('/admin-dashboard/leads')->assertRedirect('/next/admin-dashboard/leads');

    Livewire::actingAs($admin)->test(Leads::class)->assertSuccessful();
});
