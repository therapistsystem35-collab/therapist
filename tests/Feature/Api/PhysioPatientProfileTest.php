<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;

/**
 * @return array{0: User, 1: Patient, 2: string}
 */
function profileSetUp(): array
{
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);

    return [$owner, $patient, '/api/physio/patients/'.rawurlencode(EncryptedId::encode((int) $patient->id))];
}

function profileOutsider(): User
{
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);

    return $other;
}

it('answers the profile under data with its case rows, and refuses another therapist', function (): void {
    [$owner, $patient, $url] = profileSetUp();
    Injury::factory()->forPatient($patient)->create(['title' => 'Left knee', 'status' => 'active']);

    $this->actingAs(profileOutsider())->getJson($url.'/profile')->assertForbidden();

    $this->actingAs($owner)->getJson($url.'/profile')
        ->assertOk()
        ->assertJsonPath('data.name', $patient->fullName())
        ->assertJsonPath('data.total_cases', 1)
        ->assertJsonPath('data.active_cases', 1)
        ->assertJsonPath('data.cases.0.title', 'Left knee')
        ->assertJsonStructure(['data' => [
            'patient_id', 'name', 'initials', 'file_no', 'reminders_enabled', 'reminders_locked_by', 'can_remove',
            'activation' => ['can_send', 'can_resend', 'phone'],
            'age', 'gender', 'phone', 'email', 'active_cases', 'total_cases', 'next_appointment',
            'folders' => [['key', 'href', 'title', 'count', 'filled', 'desc']],
            'links' => ['appointments', 'patients'],
            'cases' => [[
                'id', 'title', 'cause', 'body_area', 'severity', 'status', 'injury_date', 'end_date', 'diagnose',
                'injury_type', 'notes', 'discharge_summary', 'assessment', 'closed', 'href',
            ]],
            'body_areas',
        ]]);
});

it('answers the same patient header on the profile and subjective info, with the next visit that has not started', function (): void {
    $this->travelTo(Carbon::parse('2026-11-07 12:00:00'));
    [$owner, $patient, $url] = profileSetUp();
    $patient->user->forceFill(['first_name' => 'Rana', 'middle_name' => 'Maya', 'last_name' => 'Haddad', 'date_of_birth' => '1990-01-01'])->save();
    Injury::factory()->forPatient($patient)->create(['status' => 'active']);
    Injury::factory()->forPatient($patient)->create(['status' => 'on_hold']);
    $visit = ['therapist_id' => $owner->id, 'patient_id' => $patient->id];
    AppointmentSchedule::factory()->completed()->create([...$visit, 'date' => '2026-11-07', 'time' => '09:00:00']);
    AppointmentSchedule::factory()->scheduled()->create([...$visit, 'date' => '2026-11-07', 'time' => '10:00:00']);
    AppointmentSchedule::factory()->scheduled()->create([...$visit, 'date' => '2026-11-09', 'time' => '14:00:00']);

    $this->actingAs($owner);
    $header = ['name' => 'Rana Maya Haddad', 'age' => '36 yrs', 'active_cases' => 1, 'total_cases' => 2];

    foreach (['/profile', '/subjective'] as $page) {
        $data = $this->getJson($url.$page)->assertOk()->json('data');

        expect($data)->toMatchArray($header)
            ->and($data['next_appointment']['date'])->toBe('2026-11-09');
    }
});

it('edits an open case, refuses a closed one on `case`, and another therapist', function (): void {
    [$owner, $patient, $url] = profileSetUp();
    $open = Injury::factory()->forPatient($patient)->create(['title' => 'Left knee', 'status' => 'active']);
    $closed = Injury::factory()->forPatient($patient)->create(['title' => 'Old', 'status' => 'closed']);
    $caseUrl = static fn (Injury $case): string => $url.'/cases/'.rawurlencode(EncryptedId::encode((int) $case->id));
    $form = ['caseForm' => ['title' => 'Right knee', 'body_area' => 'Knee', 'injury_date' => now()->toDateString(), 'status' => 'active']];

    $this->actingAs(profileOutsider())->putJson($caseUrl($open), $form)->assertForbidden();

    $this->actingAs($owner)->putJson($caseUrl($closed), $form)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['case']);

    $this->putJson($caseUrl($open), ['caseForm' => ['title' => '']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['caseForm.title']);

    $this->putJson($caseUrl($open), $form)
        ->assertOk()
        ->assertExactJson(['data' => ['updated' => true]]);

    expect($open->fresh()->title)->toBe('Right knee');
});

it('creates a case answering its id under data', function (): void {
    [$owner, , $url] = profileSetUp();

    $id = $this->actingAs($owner)->postJson($url.'/cases', [
        'caseForm' => ['title' => 'Ankle', 'body_area' => 'Ankle', 'injury_date' => now()->toDateString()],
    ])->assertCreated()
        ->assertJsonStructure(['data' => ['id']])
        ->json('data.id');

    expect(Injury::query()->whereKey(EncryptedId::decode((string) $id))->where('therapist_id', $owner->id)->exists())->toBeTrue();
});

it('asks for DELETE before removing, and lists every reason when the patient has clinical data', function (): void {
    [$owner, $patient, $url] = profileSetUp();
    Injury::factory()->forPatient($patient)->create();

    $this->actingAs(profileOutsider())->postJson($url.'/unlink', ['confirm' => 'DELETE'])->assertForbidden();

    $this->actingAs($owner)->postJson($url.'/unlink', ['confirm' => 'delete'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['confirm' => 'Type DELETE to remove this patient.']);

    $this->postJson($url.'/unlink', ['confirm' => 'DELETE'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reasons']);

    expect(Patient::query()->whereKey($patient->id)->exists())->toBeTrue();
});

it('turns reminders off and answers updated under data', function (): void {
    [$owner, $patient, $url] = profileSetUp();

    $this->actingAs(profileOutsider())->putJson($url.'/reminders', ['enabled' => false])->assertForbidden();

    $this->actingAs($owner)->putJson($url.'/reminders', ['enabled' => false])
        ->assertOk()
        ->assertExactJson(['data' => ['updated' => true]]);

    expect($patient->fresh()->appointment_reminders_enabled)->toBeFalse();
});

it('refuses an activation link for a patient who already logged in, on `activation`', function (): void {
    [$owner, $patient, $url] = profileSetUp();
    $patient->user->forceFill(['account_claimed_at' => now()])->save();

    $this->actingAs($owner)->postJson($url.'/activation')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['activation']);
});

it('lists the global documents under data, validates an upload and hides another patient\'s file', function (): void {
    [$owner, $patient, $url] = profileSetUp();
    Injury::factory()->forPatient($patient)->create(['title' => 'Left knee']);

    $this->actingAs(profileOutsider())->getJson($url.'/documents')->assertForbidden();

    $this->actingAs($owner)->getJson($url.'/documents')
        ->assertOk()
        ->assertJsonPath('data.0.key', 'general')
        ->assertJsonStructure(['data' => [['key', 'title', 'open', 'files']]]);

    $this->postJson($url.'/documents', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['group' => 'Pick a group, then add files.', 'files' => 'Please choose a file to upload.']);

    $this->getJson($url.'/documents/general/'.rawurlencode(EncryptedId::encode(999999)).'/url')->assertNotFound();
});

it('refuses an upload to a closed case on `case`', function (): void {
    [$owner, $patient, $url] = profileSetUp();
    $closed = Injury::factory()->forPatient($patient)->create(['status' => 'closed']);

    $this->actingAs($owner)->post($url.'/documents', [
        'group' => EncryptedId::encode((int) $closed->id),
        'files' => [UploadedFile::fake()->create('scan.pdf', 10, 'application/pdf')],
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['case' => 'Cannot modify documents on a closed case.']);
});
