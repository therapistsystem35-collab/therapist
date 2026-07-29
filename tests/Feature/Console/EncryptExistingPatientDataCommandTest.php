<?php

declare(strict_types=1);

use App\Console\Commands\EncryptExistingPatientData;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryLifestyle;
use App\Domains\Injuries\Models\InjuryPhysicalAssessment;
use App\Domains\Injuries\Models\InjuryPsychological;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Models\SurgicalHistory;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

it('encrypts existing plaintext patient clinical fields without double-encrypting', function (): void {
    $patient = Patient::factory()->create();
    $patientId = (int) $patient->id;

    $plaintext = [
        'diagnosis' => 'Rotator cuff tendinopathy',
        'clinical_note' => 'Pain on abduction above 90 degrees.',
        'note' => 'Uses left hand for writing.',
        'pmh' => 'Asthma in childhood.',
        'family_history' => 'Mother with osteoarthritis.',
        'emergency_contact_name' => 'Layla Nassar',
        'emergency_contact_relation' => 'Mother',
        'insurance_provider' => 'Allianz',
        'insurance_holder_name' => 'Layla Nassar',
        'insurance_phone' => '+96170999888',
        'family_tel' => '+96170888777',
    ];

    DB::table('patients')->where('id', $patientId)->update($plaintext);

    $this->artisan(EncryptExistingPatientData::class)->assertSuccessful();

    $fresh = Patient::query()->findOrFail($patientId);

    foreach ($plaintext as $field => $value) {
        expect($fresh->{$field})->toBe($value);
        assertRawColumnEncrypted('patients', $patientId, $field, $value);
    }

    $alreadyEncryptedRaw = DB::table('patients')->where('id', $patientId)->value('diagnosis');

    $this->artisan(EncryptExistingPatientData::class)->assertSuccessful();

    expect(Patient::query()->findOrFail($patientId)->diagnosis)->toBe($plaintext['diagnosis'])
        ->and(DB::table('patients')->where('id', $patientId)->value('diagnosis'))->toBe($alreadyEncryptedRaw);
});

it('encrypts all command-covered models without double-encrypting on re-run', function (): void {
    $user = User::factory()->patient()->create();
    $patient = Patient::factory()->for($user)->create();
    $medication = MedicationHistory::factory()->for($user)->create();
    $medical = MedicalHistory::factory()->for($user)->create();
    $surgical = SurgicalHistory::factory()->for($user)->create();
    $rehab = PreviousRehabilation::factory()->for($user)->create();
    $injury = Injury::factory()->create();
    $physical = InjuryPhysicalAssessment::factory()->for($injury)->create();
    $psychological = InjuryPsychological::query()->create(['injury_id' => $injury->id]);
    $lifestyle = InjuryLifestyle::query()->create(['injury_id' => $injury->id]);
    $session = WorkoutSession::factory()->create();
    $progressionSession = WorkoutSession::factory()->create();
    $therapist = User::factory()->therapist()->create();
    $template = Template::query()->create([
        'therapist_id' => $therapist->id,
        'name' => 'Integration backfill test',
        'desc' => null,
        'type' => 'custom',
        'level' => 'patient',
        'is_default' => false,
    ]);
    $templateField = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Symptoms',
        'field_key' => 'symptoms',
        'type' => 'text',
        'required' => false,
        'order_indx' => 1,
    ]);
    $formEntry = FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $user->id,
        'therapist_id' => $therapist->id,
        'assigned_at' => now(),
        'filled_at' => now(),
    ]);
    $formAnswer = FormAnswer::query()->create([
        'form_entry_id' => $formEntry->id,
        'template_field_id' => $templateField->id,
        'value' => 'placeholder',
    ]);

    /** @var list<array{table: string, id: int, field: string, plaintext: string, model: class-string, modelId: int}> $cases */
    $cases = [
        ['table' => 'users', 'id' => (int) $user->id, 'field' => 'address', 'plaintext' => 'Hamra Street, Beirut', 'model' => User::class, 'modelId' => (int) $user->id],
        ['table' => 'patients', 'id' => (int) $patient->id, 'field' => 'diagnosis', 'plaintext' => 'Lumbar strain', 'model' => Patient::class, 'modelId' => (int) $patient->id],
        ['table' => 'medication_history', 'id' => (int) $medication->id, 'field' => 'medicationm_name', 'plaintext' => 'Metformin', 'model' => MedicationHistory::class, 'modelId' => (int) $medication->id],
        ['table' => 'medical_history', 'id' => (int) $medical->id, 'field' => 'allergies', 'plaintext' => 'Penicillin', 'model' => MedicalHistory::class, 'modelId' => (int) $medical->id],
        ['table' => 'surgical_history', 'id' => (int) $surgical->id, 'field' => 'surgery_name', 'plaintext' => 'ACL reconstruction', 'model' => SurgicalHistory::class, 'modelId' => (int) $surgical->id],
        ['table' => 'previous_rehabilation', 'id' => (int) $rehab->id, 'field' => 'condition', 'plaintext' => 'Frozen shoulder', 'model' => PreviousRehabilation::class, 'modelId' => (int) $rehab->id],
        ['table' => 'injuries', 'id' => (int) $injury->id, 'field' => 'diagnose', 'plaintext' => 'Meniscus tear', 'model' => Injury::class, 'modelId' => (int) $injury->id],
        ['table' => 'injury_physical_assessments', 'id' => (int) $physical->id, 'field' => 'inspection', 'plaintext' => 'Visible swelling over lateral malleolus', 'model' => InjuryPhysicalAssessment::class, 'modelId' => (int) $physical->id],
        ['table' => 'injury_physical_assessments', 'id' => (int) $physical->id, 'field' => 'ergo_gait', 'plaintext' => 'Antalgic gait pattern', 'model' => InjuryPhysicalAssessment::class, 'modelId' => (int) $physical->id],
        ['table' => 'injury_psychological', 'id' => (int) $psychological->id, 'field' => 'notes', 'plaintext' => 'Anxious about return to sport', 'model' => InjuryPsychological::class, 'modelId' => (int) $psychological->id],
        ['table' => 'injury_lifestyles', 'id' => (int) $lifestyle->id, 'field' => 'notes', 'plaintext' => 'Desk job, limited daily walking', 'model' => InjuryLifestyle::class, 'modelId' => (int) $lifestyle->id],
        ['table' => 'workout_sessions', 'id' => (int) $session->id, 'field' => 'notes', 'plaintext' => 'Completed all prescribed exercises', 'model' => WorkoutSession::class, 'modelId' => (int) $session->id],
        ['table' => 'workout_sessions', 'id' => (int) $progressionSession->id, 'field' => 'progression_evaluation', 'plaintext' => 'Marked improvement in hip flexion ROM', 'model' => WorkoutSession::class, 'modelId' => (int) $progressionSession->id],
        ['table' => 'form_answers', 'id' => (int) $formAnswer->id, 'field' => 'value', 'plaintext' => 'Sharp pain when rising from a chair', 'model' => FormAnswer::class, 'modelId' => (int) $formAnswer->id],
    ];

    foreach ($cases as $case) {
        DB::table($case['table'])->where('id', $case['id'])->update([$case['field'] => $case['plaintext']]);
    }

    $this->artisan(EncryptExistingPatientData::class)->assertSuccessful();

    $encryptedRaw = [];

    foreach ($cases as $case) {
        $model = $case['model']::query()->findOrFail($case['modelId']);

        expect($model->{$case['field']})->toBe($case['plaintext']);
        assertRawColumnEncrypted($case['table'], $case['id'], $case['field'], $case['plaintext']);

        $encryptedRaw[] = DB::table($case['table'])->where('id', $case['id'])->value($case['field']);
    }

    $this->artisan(EncryptExistingPatientData::class)->assertSuccessful();

    foreach ($cases as $index => $case) {
        $model = $case['model']::query()->findOrFail($case['modelId']);
        $raw = DB::table($case['table'])->where('id', $case['id'])->value($case['field']);

        expect($model->{$case['field']})->toBe($case['plaintext'])
            ->and($raw)->toBe($encryptedRaw[$index]);
    }
});
