<?php

declare(strict_types=1);

use App\Domains\PublicIntake\TherapistLeads\Actions\CreateTherapistLeadAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\UpdateTherapistLeadAction;
use App\Domains\PublicIntake\TherapistLeads\DTO\CreateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\DTO\UpdateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadType;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadEmailException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadInstagramException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadPhoneException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\InvalidTherapistLeadDataException;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\PublicIntake\TherapistLeads\Requests\TherapistLeadRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;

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

it('creates an Instagram-only lead with the new pipeline fields', function (): void {
    $lead = app(CreateTherapistLeadAction::class)->execute(CreateTherapistLeadData::fromArray([
        'name' => 'Insta Only',
        'phone' => '',
        'instagram_handle' => 'https://www.instagram.com/Insta.Only/',
        'status' => 'not_contacted',
        'type' => 'independent',
        'city' => 'Beirut',
        'region' => 'Hamra',
        'website' => 'https://insta-only.example',
        'followers' => '1500',
        'found_at' => '2026-11-10',
    ]));

    expect($lead->phone)->toBeNull()
        ->and($lead->phone_digits)->toBeNull()
        ->and($lead->instagram_handle)->toBe('insta.only')
        ->and($lead->type)->toBe(TherapistLeadType::Independent)
        ->and($lead->followers)->toBe(1500)
        ->and($lead->found_at?->toDateString())->toBe('2026-11-10')
        ->and($lead->import_batch)->toBeNull();
});

it('requires a phone, an Instagram handle or an email', function (): void {
    app(CreateTherapistLeadAction::class)->execute(CreateTherapistLeadData::fromArray(['name' => 'Nobody', 'status' => 'not_contacted', 'email' => '  ']));
})->throws(InvalidTherapistLeadDataException::class, 'Enter a phone number, an Instagram handle or an email address.');

it('creates an email-only lead stored trimmed and lowercase', function (): void {
    $lead = app(CreateTherapistLeadAction::class)->execute(CreateTherapistLeadData::fromArray([
        'name' => 'Mail Only',
        'email' => '  Front.Desk@Clinic.Example ',
        'status' => 'not_contacted',
    ]));

    expect($lead->phone)->toBeNull()
        ->and($lead->instagram_handle)->toBeNull()
        ->and($lead->email)->toBe('front.desk@clinic.example');
});

it('blocks a duplicate email on create and update, ignoring case', function (): void {
    $existing = TherapistLead::query()->create(['name' => 'Has Email', 'email' => 'taken@clinic.example', 'status' => 'not_contacted']);
    $other = TherapistLead::query()->create(['name' => 'Other', 'phone' => '+96170444001', 'phone_digits' => '96170444001', 'status' => 'not_contacted']);

    expect(fn () => app(CreateTherapistLeadAction::class)->execute(CreateTherapistLeadData::fromArray(['name' => 'Dup', 'email' => 'TAKEN@Clinic.Example'])))
        ->toThrow(DuplicateTherapistLeadEmailException::class, 'This email is already a lead.')
        ->and(fn () => app(UpdateTherapistLeadAction::class)->execute(UpdateTherapistLeadData::fromArray(['lead_id' => $other->id, 'name' => 'Other', 'phone' => '+96170444001', 'email' => 'Taken@clinic.example'])))
        ->toThrow(DuplicateTherapistLeadEmailException::class);

    $kept = app(UpdateTherapistLeadAction::class)->execute(UpdateTherapistLeadData::fromArray(['lead_id' => $existing->id, 'name' => 'Has Email', 'email' => 'Taken@Clinic.example']));
    expect($kept->email)->toBe('taken@clinic.example')
        ->and($other->refresh()->email)->toBeNull();
});

it('rejects an unusable Instagram handle or website', function (array $input, string $message): void {
    expect(fn () => app(CreateTherapistLeadAction::class)->execute(CreateTherapistLeadData::fromArray(array_merge(['name' => 'X', 'phone' => '+96170333111'], $input))))
        ->toThrow(InvalidTherapistLeadDataException::class, $message);
})->with([
    [['instagram_handle' => 'https://www.instagram.com/p/AbC/'], 'Instagram handle is not valid.'],
    [['website' => 'javascript:alert(1)'], 'Website must be a link starting with http:// or https://.'],
    [['phone' => 'not a phone'], 'Phone number must be in E.164 format.'],
    [['email' => 'not-an-email'], 'Email address is not valid.'],
]);

it('blocks a duplicate Instagram handle on create and update', function (): void {
    $existing = TherapistLead::query()->create(['name' => 'Has Handle', 'instagram_handle' => 'taken.handle', 'status' => 'not_contacted']);
    $other = TherapistLead::query()->create(['name' => 'Other', 'phone' => '+96170444000', 'phone_digits' => '96170444000', 'status' => 'not_contacted']);

    expect(fn () => app(CreateTherapistLeadAction::class)->execute(CreateTherapistLeadData::fromArray(['name' => 'Dup', 'instagram_handle' => '@Taken.Handle'])))
        ->toThrow(DuplicateTherapistLeadInstagramException::class, 'This Instagram handle is already a lead.')
        ->and(fn () => app(UpdateTherapistLeadAction::class)->execute(UpdateTherapistLeadData::fromArray(['lead_id' => $other->id, 'name' => 'Other', 'phone' => '+96170444000', 'instagram_handle' => 'taken.handle'])))
        ->toThrow(DuplicateTherapistLeadInstagramException::class);

    $kept = app(UpdateTherapistLeadAction::class)->execute(UpdateTherapistLeadData::fromArray(['lead_id' => $existing->id, 'name' => 'Has Handle', 'instagram_handle' => 'taken.handle']));
    expect($kept->instagram_handle)->toBe('taken.handle');
});

it('shares form rules that accept an Instagram-only or email-only lead and refuse an empty contact', function (): void {
    $rules = TherapistLeadRules::forForm('createData');
    $messages = TherapistLeadRules::messages('createData');
    $valid = Validator::make(['createData' => ['name' => 'A', 'phone' => '', 'instagram_handle' => '@a.b', 'status' => 'not_contacted']], $rules, $messages);
    $invalid = Validator::make(['createData' => ['name' => 'A', 'phone' => '', 'instagram_handle' => '', 'status' => 'not_contacted']], $rules, $messages);
    $badHandle = Validator::make(['createData' => ['name' => 'A', 'phone' => '+96170111000', 'instagram_handle' => 'instagram.com/p/x', 'status' => 'not_contacted']], $rules, $messages);
    $emailOnly = Validator::make(['createData' => ['name' => 'A', 'phone' => '', 'instagram_handle' => '', 'email' => 'a@b.example', 'status' => 'not_contacted']], $rules, $messages);
    $badEmail = Validator::make(['createData' => ['name' => 'A', 'phone' => '', 'instagram_handle' => '', 'email' => 'a@', 'status' => 'not_contacted']], $rules, $messages);
    $longEmail = Validator::make(['createData' => ['name' => 'A', 'email' => str_repeat('a', 250).'@b.co', 'status' => 'not_contacted']], $rules, $messages);

    expect($valid->passes())->toBeTrue()
        ->and($emailOnly->passes())->toBeTrue()
        ->and($badEmail->errors()->first('createData.email'))->toBe('Email address is not valid.')
        ->and($longEmail->errors()->first('createData.email'))->toBe('Email address is not valid.')
        ->and($invalid->errors()->first('createData.phone'))->toBe('Enter a phone number, an Instagram handle or an email address.')
        ->and($badHandle->errors()->first('createData.instagram_handle'))->toBe('Instagram handle is not valid.');
});
