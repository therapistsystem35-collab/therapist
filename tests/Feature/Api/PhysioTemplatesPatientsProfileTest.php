<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\Patient;
use App\Domains\Templates\Models\Template;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function physioTherapist(): User
{
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    return $therapist;
}

function templateId(int $id): string
{
    return rawurlencode(EncryptedId::encode($id));
}

it('rejects a guest and a non physio on the template library', function (): void {
    $this->getJson('/api/physio/templates')->assertUnauthorized();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->getJson('/api/physio/templates')->assertForbidden();
});

it('lists a therapist template and hides another therapist custom template', function (): void {
    $owner = physioTherapist();
    $other = physioTherapist();
    $template = Template::query()->create([
        'user_id' => $owner->id,
        'name' => 'Knee intake',
        'desc' => 'First visit',
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $this->actingAs($owner)->getJson('/api/physio/templates')
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'name', 'description', 'is_system', 'is_active', 'publication', 'publication_label', 'icon', 'action', 'can_edit']]])
        ->assertJsonFragment(['name' => 'Knee intake', 'description' => 'First visit', 'action' => 'Delete']);

    $this->actingAs($other)->getJson('/api/physio/templates')
        ->assertOk()
        ->assertJsonMissing(['name' => 'Knee intake']);

    $this->actingAs($other)
        ->postJson('/api/physio/templates/'.templateId((int) $template->id).'/action')
        ->assertNotFound();
});

it('deletes an unused custom template from the library action', function (): void {
    $owner = physioTherapist();
    $template = Template::query()->create([
        'user_id' => $owner->id,
        'name' => 'Delete me',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $this->actingAs($owner)
        ->postJson('/api/physio/templates/'.templateId((int) $template->id).'/action')
        ->assertOk()
        ->assertExactJson(['data' => ['updated' => true]]);

    expect(Template::query()->find($template->id))->toBeNull();
});

it('rejects a guest on the patient list and hides another therapist patient', function (): void {
    $owner = physioTherapist();
    $patient = makePatient((int) $owner->id);
    $other = physioTherapist();

    $this->getJson('/api/physio/patients')->assertUnauthorized();
    $this->actingAs(User::factory()->admin()->create())->getJson('/api/physio/patients')->assertForbidden();

    $this->actingAs($owner)->getJson('/api/physio/patients')
        ->assertOk()
        ->assertJsonFragment(['name' => $patient->fullName()])
        ->assertJsonStructure([
            'data' => [
                'rows' => [['id', 'name', 'initials', 'phone', 'email', 'portal_label', 'portal_variant', 'has_open_case', 'is_pinned']],
                'stats' => ['caseload', 'open_cases', 'closed_cases', 'pinned_count', 'pin_limit'],
                'pin_sort',
                'phone_countries',
            ],
            'meta' => ['per_page', 'next_cursor', 'prev_cursor', 'has_more'],
            'total',
        ]);

    $this->actingAs($other)->getJson('/api/physio/patients')
        ->assertOk()
        ->assertJsonMissing(['name' => $patient->fullName()]);

    $encoded = rawurlencode(EncryptedId::encode((int) $patient->id));
    $this->getJson('/api/physio/patients/'.$encoded.'/profile')->assertForbidden();
});

it('pins a patient and rejects a one-field patient search', function (): void {
    $owner = physioTherapist();
    $patient = makePatient((int) $owner->id);
    $encoded = rawurlencode(EncryptedId::encode((int) $patient->id));

    $this->actingAs($owner)
        ->postJson('/api/physio/patients/'.$encoded.'/pin')
        ->assertOk()
        ->assertJsonPath('data.pinned', true);

    expect($patient->fresh()->is_pinned)->toBeTrue();

    $this->actingAs(physioTherapist())
        ->postJson('/api/physio/patients/'.$encoded.'/pin')
        ->assertForbidden();
    $this->postJson('/api/physio/patients/pins', ['ids' => [EncryptedId::encode((int) $patient->id)]])
        ->assertForbidden();
    $this->postJson('/api/physio/patients/pins', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['ids']);
    $this->actingAs($owner);

    $this->postJson('/api/physio/patients/search', [
        'addForm_firstName' => 'Nora',
        'addForm_isClinicPatient' => true,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['addForm_phone']);
});

it('shows the profile to the owner and saves a case', function (): void {
    $owner = physioTherapist();
    $patient = makePatient((int) $owner->id);
    $encoded = rawurlencode(EncryptedId::encode((int) $patient->id));

    $profile = $this->actingAs($owner)->getJson('/api/physio/patients/'.$encoded.'/profile')
        ->assertOk()
        ->assertJsonPath('data.name', $patient->fullName())
        ->assertJsonStructure(['data' => ['patient_id', 'cases', 'activation', 'body_areas']]);

    expect(EncryptedId::decode((string) $profile->json('data.patient_id')))->toBe((int) $patient->id);

    $this->postJson('/api/physio/patients/'.$encoded.'/cases', [
        'caseForm' => ['title' => '', 'body_area' => 'Not a joint', 'injury_date' => now()->addDay()->toDateString()],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['caseForm.title', 'caseForm.body_area', 'caseForm.injury_date']);

    $this->postJson('/api/physio/patients/'.$encoded.'/cases', [
        'caseForm' => [
            'title' => 'Left knee',
            'body_area' => 'Knee',
            'injury_date' => now()->toDateString(),
            'severity' => 'mild',
        ],
    ])->assertCreated()
        ->assertJsonStructure(['data' => ['id']]);

    $this->putJson('/api/physio/patients/'.$encoded.'/reminders', ['enabled' => false])
        ->assertOk()
        ->assertExactJson(['data' => ['updated' => true]]);

    expect($patient->fresh()->appointment_reminders_enabled)->toBeFalse();
});

it('creates a patient for the acting therapist and rejects an incomplete payload', function (): void {
    $owner = physioTherapist();
    $phone = '+96170'.fake()->unique()->numerify('######');

    $this->actingAs($owner)
        ->postJson('/api/physio/patients', [
            'addForm_firstName' => 'Maya',
            'addForm_isClinicPatient' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['addForm_lastName', 'addForm_phone']);

    $created = $this->actingAs($owner)
        ->postJson('/api/physio/patients', [
            'addForm_firstName' => 'Maya',
            'addForm_lastName' => 'Haddad',
            'addForm_phone' => $phone,
            'addForm_isClinicPatient' => true,
            'addForm_isPrivatePatient' => false,
        ])
        ->assertCreated()
        ->assertJsonStructure(['data' => ['id']]);

    $patientId = EncryptedId::decode((string) $created->json('data.id'));
    expect(Patient::query()->whereKey($patientId)->where('therapist_id', $owner->id)->exists())->toBeTrue();

    $this->actingAs($owner)
        ->getJson('/api/physio/patients')
        ->assertOk()
        ->assertJsonFragment(['name' => 'Maya Haddad']);
});

it('searches patients and links an existing user onto the caseload', function (): void {
    $owner = physioTherapist();
    $other = physioTherapist();
    $existing = makePatient((int) $other->id);
    $user = $existing->user;
    expect($user)->toBeInstanceOf(User::class);

    $phone = '+96170'.fake()->unique()->numerify('######');
    $user->forceFill(['phone' => $phone])->save();

    $this->actingAs($owner)
        ->postJson('/api/physio/patients/search', [
            'addForm_phone' => $phone,
            'addForm_isClinicPatient' => true,
        ])
        ->assertOk()
        ->assertJsonStructure(['data' => ['state', 'results']])
        ->assertJsonPath('data.state', 'results')
        ->assertJsonFragment(['full_name' => $existing->fullName()]);

    $this->actingAs($owner)
        ->postJson('/api/physio/patients/search', [
            'addForm_phone' => '+96171'.fake()->unique()->numerify('######'),
            'addForm_firstName' => 'Nobody',
            'addForm_lastName' => 'Here',
            'addForm_isClinicPatient' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.state', 'notfound');

    $this->actingAs($owner)
        ->postJson('/api/physio/patients/search', [
            'addForm_phone' => $phone,
            'addForm_isClinicPatient' => false,
            'addForm_isPrivatePatient' => false,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['addForm_isClinicPatient']);

    $linked = $this->actingAs($owner)
        ->postJson('/api/physio/patients/link', [
            'encrypted_user_id' => EncryptedId::encode((int) $user->id),
            'addForm_phone' => $phone,
            'addForm_isClinicPatient' => true,
            'addForm_isPrivatePatient' => false,
        ])
        ->assertCreated()
        ->assertJsonStructure(['data' => ['id']]);

    $linkedId = EncryptedId::decode((string) $linked->json('data.id'));
    expect(Patient::query()->whereKey($linkedId)->where('therapist_id', $owner->id)->exists())->toBeTrue();

    $this->actingAs($owner)
        ->getJson('/api/physio/patients')
        ->assertOk()
        ->assertJsonFragment(['name' => $existing->fullName()]);
});

it('keeps the sequential file number when a therapist creates a patient, and never shows the therapist the booking code (HUS-90)', function (): void {
    $owner = physioTherapist();
    $before = makePatient((int) $owner->id);
    $add = fn (string $first) => $this->actingAs($owner)->postJson('/api/physio/patients', [
        'addForm_firstName' => $first,
        'addForm_lastName' => 'Haddad',
        'addForm_phone' => '+96170'.fake()->unique()->numerify('######'),
        'addForm_isClinicPatient' => true,
        'addForm_isPrivatePatient' => false,
    ])->assertCreated();

    $created = Patient::query()->findOrFail(EncryptedId::decode((string) $add('Maya')->json('data.id')));
    $next = Patient::query()->findOrFail(EncryptedId::decode((string) $add('Rami')->json('data.id')));

    // Generated as before: P- and a number, one after the other.
    expect($created->file_no)->toMatch('/^P-\d{4,}$/')
        ->and((int) substr((string) $next->file_no, 2))->toBe((int) substr((string) $created->file_no, 2) + 1)
        ->and($created->booking_code)->toMatch('/^['.App\Domains\Patients\Support\PatientBookingCode::ALPHABET.']{8}$/')
        ->and($created->booking_code)->not->toBe($created->file_no)
        ->and($before->fresh()?->file_no)->toBe($before->file_no);

    // The add flow opens the profile: the file number is there, the booking code is not.
    $profile = $this->actingAs($owner)->getJson('/api/physio/patients/'.rawurlencode(EncryptedId::encode((int) $created->id)).'/profile')
        ->assertOk()
        ->assertJsonPath('data.file_no', $created->file_no)
        ->assertJsonMissingPath('data.booking_code');
    expect((string) $profile->getContent())->not->toContain((string) $created->booking_code);
});
