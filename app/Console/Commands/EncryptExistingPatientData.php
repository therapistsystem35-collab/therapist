<?php

declare(strict_types=1);

namespace App\Console\Commands;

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
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class EncryptExistingPatientData extends Command
{
    protected $signature = 'theralink:encrypt-existing-data';

    protected $description = 'One-time: re-save existing records so encrypted casts are applied';

    public function handle(): void
    {
        $this->encryptModel(Patient::class, [
            'diagnosis',
            'clinical_note',
            'note',
            'pmh',
            'family_history',
            'emergency_contact_name',
            'emergency_contact_relation',
            'insurance_provider',
            'insurance_holder_name',
            'insurance_phone',
            'family_tel',
        ]);
        $this->encryptModel(\App\Domains\Users\Models\User::class, ['address']);
        $this->encryptModel(MedicationHistory::class, ['medicationm_name', 'dosage']);
        $this->encryptModel(MedicalHistory::class, ['chronic_disease', 'allergies', 'notes']);
        $this->encryptModel(SurgicalHistory::class, ['surgery_name', 'hospital', 'surgeon', 'notes']);
        $this->encryptModel(PreviousRehabilation::class, ['condition', 'clinic', 'notes']);
        $this->encryptModel(Injury::class, ['diagnose', 'notes', 'cause']);
        $this->encryptModel(InjuryPhysicalAssessment::class, [
            'inspection',
            'palpation',
            'functional_limitations',
            'medications_for_problem',
            'sensory_motor_reflexes',
            'ergo_gait',
        ]);
        $this->encryptModel(InjuryPsychological::class, ['notes', 'mental_barriers']);
        $this->encryptModel(InjuryLifestyle::class, ['notes']);
        $this->encryptModel(WorkoutSession::class, ['progression_evaluation', 'notes']);
        $this->encryptModel(FormAnswer::class, ['value']);

        $this->info('Done. All existing sensitive fields are now encrypted.');
    }

    /**
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $modelClass
     * @param  list<string>  $fields
     */
    private function encryptModel(string $modelClass, array $fields): void
    {
        $this->info("Encrypting {$modelClass}...");

        /** @var \Illuminate\Database\Eloquent\Model $model */
        $model = new $modelClass;
        $table = $model->getTable();
        $keyName = $model->getKeyName();

        DB::table($table)
            ->orderBy($keyName)
            ->chunkById(100, function ($rows) use ($fields, $table, $keyName): void {
                foreach ($rows as $row) {
                    $updates = [];

                    foreach ($fields as $field) {
                        $raw = $row->{$field} ?? null;

                        if (! blank($raw) && ! $this->isAlreadyEncrypted((string) $raw)) {
                            $updates[$field] = Crypt::encryptString((string) $raw);
                        }
                    }

                    if ($updates !== []) {
                        DB::table($table)
                            ->where($keyName, $row->{$keyName})
                            ->update($updates);
                    }
                }
            }, $keyName);

        $this->info("Done: {$modelClass}");
    }

    private function isAlreadyEncrypted(string $value): bool
    {
        return str_starts_with($value, 'eyJ');
    }
}
