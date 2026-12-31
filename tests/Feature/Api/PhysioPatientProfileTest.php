<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Models\SurgicalHistory;
use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Database\Seeders\PhysicalExamTemplateSeeder;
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
            'links' => ['appointments', 'patients'],
            'cases' => [[
                'id', 'title', 'cause', 'body_area', 'severity', 'status', 'injury_date', 'end_date', 'diagnose',
                'injury_type', 'notes', 'discharge_summary', 'assessment', 'closed', 'href',
            ]],
            'body_areas',
        ]]);
});

it('answers the same patient header on the profile and subjective info; only subjective info skips a visit already held today', function (): void {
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

    foreach (['/profile' => '2026-11-07', '/subjective' => '2026-11-09'] as $page => $next) {
        $data = $this->getJson($url.$page)->assertOk()->json('data');

        expect($data)->toMatchArray($header)
            ->and($data['next_appointment']['date'])->toBe($next);
    }
});

it('answers the information card and each case\'s assessment', function (): void {
    $this->travelTo(Carbon::parse('2026-11-07 12:00:00'));
    $this->seed(PhysicalExamTemplateSeeder::class);
    [$owner, $patient, $url] = profileSetUp();
    $patient->user->forceFill(['date_of_birth' => '1990-03-15', 'gender' => 'female', 'phone' => '+96171123456'])->save();
    MedicalHistory::factory()->count(2)->create(['user_id' => $patient->user_id]);
    SurgicalHistory::factory()->create(['user_id' => $patient->user_id]);
    PreviousRehabilation::factory()->create(['user_id' => $patient->user_id]);
    PatientDocument::query()->create([
        'user_id' => $patient->user_id, 'file_path' => 'patients/'.$patient->id.'/scan.pdf', 'file_name' => 'scan.pdf',
        'file_type' => 'pdf', 'file_size' => 12, 'uploaded_by' => $owner->id,
    ]);
    MedicalHistory::factory()->create(['user_id' => makePatient((int) $owner->id)->user_id]);
    $assessed = Injury::factory()->forPatient($patient)->create(['title' => 'Assessed', 'status' => 'active', 'injury_date' => '2026-11-02']);
    Injury::factory()->forPatient($patient)->create(['title' => 'Not assessed', 'status' => 'closed', 'injury_date' => '2026-11-01']);
    $pain = Template::query()->where('name', PhysicalExamSystemTemplates::PAIN_ASSESSMENT_NAME)->firstOrFail();
    app(FormEntryService::class)->assignToCase(new AssignTemplateToCaseData(
        templateId: (int) $pain->id,
        injuryId: (int) $assessed->id,
        therapistUserId: (int) $owner->id,
    ))->forceFill(['filled_at' => now()])->save();
    AppointmentSchedule::factory()->scheduled()->create([
        'therapist_id' => $owner->id, 'patient_id' => $patient->id, 'date' => '2026-11-10', 'time' => '14:00:00',
    ]);

    $data = $this->actingAs($owner)->getJson($url.'/profile')->assertOk()->json('data');
    $assessments = collect($data['cases'])->pluck('assessment', 'title')->all();

    expect($data)->toMatchArray([
        'age' => '36 yrs',
        'age_years' => 36,
        'gender_key' => 'female',
        'date_of_birth' => '1990-03-15',
        'gender' => 'Female',
        'phone' => '+96171123456',
        'phone_display' => '+961 71 123 456',
        'health_profile_count' => 5,
        'active_cases' => 1,
        'total_cases' => 2,
    ])
        ->and($data['next_appointment']['date'])->toBe('2026-11-10')
        ->and($assessments)->toEqual(['Assessed' => 'done', 'Not assessed' => 'pending']);
});

it('answers no age, birth date or display phone when the account has none, and no age under one year', function (): void {
    $this->travelTo(Carbon::parse('2026-11-07 12:00:00'));
    [$owner, $patient, $url] = profileSetUp();
    $patient->user->forceFill(['date_of_birth' => null, 'phone' => null])->save();
    $this->actingAs($owner);

    expect($this->getJson($url.'/profile')->assertOk()->json('data'))->toMatchArray([
        'age' => null,
        'age_years' => null,
        'date_of_birth' => null,
        'phone' => null,
        'phone_display' => null,
        'health_profile_count' => 0,
    ]);

    $patient->user->forceFill(['date_of_birth' => '2026-03-01'])->save();

    expect($this->getJson($url.'/profile')->json('data'))->toMatchArray(['age' => null, 'age_years' => null, 'date_of_birth' => '2026-03-01'])
        ->and($this->getJson($url.'/subjective')->json('data.age'))->toBe('0 yrs');
});

it('takes the first visit from today that is not cancelled as the next visit, whatever its time', function (): void {
    $this->travelTo(Carbon::parse('2026-11-07 12:00:00'));
    [$owner, $patient, $url] = profileSetUp();
    $visit = ['therapist_id' => $owner->id, 'patient_id' => $patient->id];
    $at = static fn (string $date, string $time, string $status = 'scheduled'): AppointmentSchedule => AppointmentSchedule::factory()
        ->create([...$visit, 'date' => $date, 'time' => $time, 'status' => $status]);
    $this->actingAs($owner);
    $next = fn (): ?array => $this->getJson($url.'/profile')->assertOk()->json('data.next_appointment');

    $at('2026-11-06', '15:00:00');
    $at('2026-11-07', '08:00:00', AppointmentStatus::Cancelled->value);
    expect($next())->toBeNull();

    $at('2026-11-08', '09:00:00');
    $at('2026-11-07', '16:00:00');
    expect($next()['date'])->toBe('2026-11-07');

    $completed = $at('2026-11-07', '10:00:00', AppointmentStatus::Completed->value);
    expect($next())->toBe(['date' => '2026-11-07', 'time' => TherapistTimezone::formatTime($completed)]);
});

it('edits an open case, refuses a closed one on `case`, and another therapist', function (): void {
    [$owner, $patient, $url] = profileSetUp();
    $open = Injury::factory()->forPatient($patient)->create(['title' => 'Left knee', 'status' => 'active']);
    $closed = Injury::factory()->forPatient($patient)->create(['title' => 'Old', 'status' => 'closed']);
    $caseUrl = static fn (Injury $case): string => $url.'/cases/'.rawurlencode(EncryptedId::encode((int) $case->id));
    $form = ['title' => 'Right knee', 'body_area' => 'Knee', 'injury_date' => now()->toDateString(), 'status' => 'active'];

    $this->actingAs(profileOutsider())->putJson($caseUrl($open), $form)->assertForbidden();

    $this->actingAs($owner)->putJson($caseUrl($closed), $form)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['case']);

    $this->putJson($caseUrl($open), ['title' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title']);

    $this->putJson($caseUrl($open), $form)
        ->assertOk()
        ->assertExactJson(['data' => ['updated' => true]]);

    expect($open->fresh()->title)->toBe('Right knee');
});

it('creates a case answering its id under data', function (): void {
    [$owner, , $url] = profileSetUp();

    $id = $this->actingAs($owner)->postJson($url.'/cases', [
        'title' => 'Ankle', 'body_area' => 'Ankle', 'injury_date' => now()->toDateString(),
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

it('shows the therapist the file number and never the patient booking code (HUS-90)', function (): void {
    [$owner, $patient, $url] = profileSetUp();

    $response = $this->actingAs($owner)->getJson($url.'/profile')
        ->assertOk()
        ->assertJsonPath('data.file_no', $patient->file_no)
        ->assertJsonMissingPath('data.booking_code');

    $code = bookingCodeFor($patient);
    $content = (string) $this->actingAs($owner)->getJson($url.'/profile')->getContent();

    expect($code)->not->toBe('')
        ->and((string) $response->getContent())->not->toContain($code)
        ->and($content)->not->toContain($code)
        ->and($content)->not->toContain('booking_code')
        ->and($content)->not->toContain('bookingCode');
});

it('saves the practice setting, needs at least one, and refuses another therapist', function (): void {
    [$owner, $patient, $url] = profileSetUp();
    $patient->forceFill(['is_clinic_patient' => true, 'is_private_patient' => false])->save();

    $this->actingAs(profileOutsider())
        ->putJson($url.'/practice-setting', ['is_clinic_patient' => false, 'is_private_patient' => true])
        ->assertForbidden();

    $this->actingAs($owner)->putJson($url.'/practice-setting', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['is_clinic_patient', 'is_private_patient']);

    $this->putJson($url.'/practice-setting', ['is_clinic_patient' => false, 'is_private_patient' => false])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['is_clinic_patient' => 'Select at least one practice setting: Clinic patient or Private patient.']);

    expect($patient->fresh())
        ->is_clinic_patient->toBeTrue()
        ->is_private_patient->toBeFalse();

    $this->putJson($url.'/practice-setting', ['is_clinic_patient' => false, 'is_private_patient' => true])
        ->assertOk()
        ->assertExactJson(['data' => ['updated' => true]]);

    expect($patient->fresh())
        ->is_clinic_patient->toBeFalse()
        ->is_private_patient->toBeTrue();
});
