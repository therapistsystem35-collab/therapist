<?php

declare(strict_types=1);

use App\Core\AgenticAi\Enums\CaseAgentBriefLimitStatus;
use App\Core\AgenticAi\Models\CaseAgentBriefLimit;
use App\Core\AgenticAi\Models\CaseAgentBriefUsage;
use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\CaseBriefLimits;
use Livewire\Livewire;

it('forbids therapists from the admin brief limits page', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $this->actingAs($therapist)->get('/admin-dashboard/ai-brief-limits')->assertRedirect();
});

it('creates a therapist brief limit from the admin page', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create([
        'first_name' => 'Lina',
        'last_name' => 'Haddad',
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $this->actingAs($admin);

    Livewire::test(CaseBriefLimits::class)
        ->assertSee('AI Brief Limits')
        ->assertSee('No case brief access yet')
        ->set('createData.therapistId', EncryptedId::encode((int) $therapist->id))
        ->set('createData.requestLimit', '40')
        ->call('createLimit')
        ->assertHasNoErrors()
        ->assertSee('Lina Haddad')
        ->assertSee('0 / 40')
        ->assertSee('Active');

    expect(CaseAgentBriefLimit::query()->where('therapist_id', $therapist->id)->value('request_limit'))->toBe(40)
        ->and(CaseAgentBriefLimit::query()->where('therapist_id', $therapist->id)->value('status'))->toBe(CaseAgentBriefLimitStatus::Active);
});

it('keeps the create modal open when the limit is invalid', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $this->actingAs($admin);

    Livewire::test(CaseBriefLimits::class)
        ->set('createData.therapistId', EncryptedId::encode((int) $therapist->id))
        ->set('createData.requestLimit', '0')
        ->call('createLimit')
        ->assertHasErrors(['createData.requestLimit'])
        ->assertNotDispatched('close-create-brief-limit-modal');
});

it('rejects an edit that drops the limit below usage', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create([
        'first_name' => 'Rami',
        'last_name' => 'Khoury',
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $limit = grantCaseAgentBriefAccess((int) $therapist->id, 10);

    CaseAgentBriefUsage::query()->create([
        'therapist_id' => $therapist->id,
        'used_count' => 8,
    ]);

    $this->actingAs($admin);

    Livewire::test(CaseBriefLimits::class)
        ->assertSee('8 / 10')
        ->call('updateLimitFromClient', [
            'id' => EncryptedId::encode((int) $limit->id),
            'requestLimit' => '5',
        ])
        ->assertHasErrors(['editData.requestLimit'])
        ->assertNotDispatched('close-edit-brief-limit-modal');

    expect($limit->fresh()?->request_limit)->toBe(10);
});

it('updates the limit and toggles status', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create([
        'first_name' => 'Maya',
        'last_name' => 'Nassar',
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $limit = grantCaseAgentBriefAccess((int) $therapist->id, 10);

    $this->actingAs($admin);

    Livewire::test(CaseBriefLimits::class)
        ->assertSee('data-id=', false)
        ->assertSee('data-limit="10"', false)
        ->assertSee('data-status="active"', false)
        ->assertSee('x-on:click="openEdit($event.currentTarget)"', false)
        ->assertSee('x-on:click="openToggle($event.currentTarget)"', false)
        ->call('updateLimitFromClient', [
            'id' => EncryptedId::encode((int) $limit->id),
            'requestLimit' => '25',
        ])
        ->assertHasNoErrors()
        ->assertSee('0 / 25')
        ->call('toggleStatus', EncryptedId::encode((int) $limit->id))
        ->assertSee('Inactive');

    expect($limit->fresh()?->request_limit)->toBe(25)
        ->and($limit->fresh()?->status)->toBe(CaseAgentBriefLimitStatus::Inactive);
});
