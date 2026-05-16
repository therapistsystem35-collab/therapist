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
use Illuminate\Console\Command;

class EncryptExistingPatientData extends Command
{
    protected $signature = 'theralink:encrypt-existing-data';

    protected $description = 'One-time: re-save existing records so encrypted casts are applied';

    public function handle(): void
    {
        $this->encryptModel(Patient::class, ['phone', 'family_tel', 'address']);
        $this->encryptModel(MedicationHistory::class, ['medicationm_name', 'dosage']);
        $this->encryptModel(MedicalHistory::class, ['chronic_disease', 'alchohol_use', 'notes']);
        $this->encryptModel(SurgicalHistory::class, ['surgery_name', 'hospital', 'surgeon', 'notes']);
        $this->encryptModel(PreviousRehabilation::class, ['condition', 'clinic', 'notes']);
        $this->encryptModel(Injury::class, ['diagnose', 'notes', 'cause']);
        $this->encryptModel(InjuryPhysicalAssessment::class, [
            'notes',
            'mobility_limitation',
            'range_of_motion',
            'strength_level',
            'balance',
            'posture',
        ]);
        $this->encryptModel(InjuryPsychological::class, ['notes', 'mental_barriers']);
        $this->encryptModel(InjuryLifestyle::class, ['notes']);

        $this->info('Done. All existing sensitive fields are now encrypted.');
    }

    /**
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $modelClass
     * @param  list<string>  $fields
     */
    private function encryptModel(string $modelClass, array $fields): void
    {
        $this->info("Encrypting {$modelClass}...");

        $modelClass::query()->chunk(100, function ($records) use ($fields): void {
            foreach ($records as $record) {
                $dirty = false;

                foreach ($fields as $field) {
                    $raw = $record->getRawOriginal($field);

                    if (! blank($raw) && ! $this->isAlreadyEncrypted((string) $raw)) {
                        $record->{$field} = $raw;
                        $dirty = true;
                    }
                }

                if ($dirty) {
                    $record->save();
                }
            }
        });

        $this->info("Done: {$modelClass}");
    }

    private function isAlreadyEncrypted(string $value): bool
    {
        return str_starts_with($value, 'eyJ');
    }
}
