<?php

declare(strict_types=1);

use App\Domains\PublicIntake\TherapistLeads\Actions\CreateTherapistLeadAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\UpdateTherapistLeadAction;
use App\Domains\PublicIntake\TherapistLeads\DTO\CreateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\DTO\UpdateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadPhoneException;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates a lead with default status and no last contacted timestamp', function (): void {
    $lead = app(CreateTherapistLeadAction::class)->execute(new CreateTherapistLeadData(
        name: 'Dr. Jane Smith',
        phone: '+96170123456',
        status: TherapistLeadStatus::NotContacted,
        notes: null,
        followUpDate: null,
        source: null,
    ));

    expect($lead->status)->toBe(TherapistLeadStatus::NotContacted)
        ->and($lead->phone_digits)->toBe('96170123456')
        ->and($lead->last_contacted_at)->toBeNull();
});

it('sets last contacted when creating with a non-default status', function (): void {
    $lead = app(CreateTherapistLeadAction::class)->execute(new CreateTherapistLeadData(
        name: 'Dr. John Doe',
        phone: '+96170987654',
        status: TherapistLeadStatus::Contacted,
        notes: 'Called today',
        followUpDate: null,
        source: null,
    ));

    expect($lead->last_contacted_at)->not->toBeNull();
});

it('blocks duplicate phone numbers with a friendly exception', function (): void {
    TherapistLead::query()->create([
        'name' => 'Existing Lead',
        'phone' => '+96170111111',
        'phone_digits' => '96170111111',
        'status' => TherapistLeadStatus::NotContacted->value,
    ]);

    app(CreateTherapistLeadAction::class)->execute(new CreateTherapistLeadData(
        name: 'Duplicate Lead',
        phone: '+96170111111',
        status: TherapistLeadStatus::NotContacted,
        notes: null,
        followUpDate: null,
        source: null,
    ));
})->throws(DuplicateTherapistLeadPhoneException::class, 'This number is already a lead.');

it('stamps last contacted on any status change including revert', function (): void {
    $lead = TherapistLead::query()->create([
        'name' => 'Status Lead',
        'phone' => '+96170222222',
        'phone_digits' => '96170222222',
        'status' => TherapistLeadStatus::Contacted->value,
        'last_contacted_at' => now()->subDay(),
    ]);

    $original = $lead->last_contacted_at;

    $updated = app(UpdateTherapistLeadAction::class)->execute(new UpdateTherapistLeadData(
        leadId: (int) $lead->id,
        name: 'Status Lead',
        phone: '+96170222222',
        status: TherapistLeadStatus::NotContacted,
        notes: null,
        followUpDate: null,
        source: null,
    ));

    expect($updated->last_contacted_at)->not->toBeNull()
        ->and($updated->last_contacted_at?->gt($original))->toBeTrue();
});
