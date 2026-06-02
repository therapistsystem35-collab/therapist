<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Injuries\Actions\SavePhysicalAssessmentAction;
use App\Domains\Injuries\DTO\UpdatePhysicalAssessmentData;
use App\Domains\Injuries\Interface\Services\IPhysicalAssessmentService;
use App\Domains\Injuries\Requests\SavePhysicalAssessmentRequest;
use Livewire\Attributes\Locked;

trait ManagesPhysicalExamination
{
    public string $activeExamTab = 'impairments';

    /** @var array<int, string> */
    public array $selectedImpairments = [];

    public string $examInspection = '';

    public string $examPalpation = '';

    /** @var array<string, array{left: string, right: string}> */
    public array $romData = [
        'neck' => ['left' => '', 'right' => ''],
        'shoulder' => ['left' => '', 'right' => ''],
        'elbow' => ['left' => '', 'right' => ''],
        'wrist' => ['left' => '', 'right' => ''],
        'hip' => ['left' => '', 'right' => ''],
        'knee' => ['left' => '', 'right' => ''],
        'ankle' => ['left' => '', 'right' => ''],
    ];

    /** @var array<string, array{left: string, right: string}> */
    public array $strengthData = [
        'deltoid' => ['left' => '', 'right' => ''],
        'bicep' => ['left' => '', 'right' => ''],
        'tricep' => ['left' => '', 'right' => ''],
        'hamstring' => ['left' => '', 'right' => ''],
        'quadricep' => ['left' => '', 'right' => ''],
        'gastroc' => ['left' => '', 'right' => ''],
        'abd' => ['left' => '', 'right' => ''],
    ];

    public ?int $examPainLevel = null;

    public string $examMedicationsForProblem = '';

    public string $examFunctionalLimitations = '';

    public string $examSensoryMotorReflexes = '';

    public string $examErgoGait = '';

    /** @var 'impairments'|'inspection'|'rom'|'pain'|null */
    public ?string $editingExamTab = null;

    /**
     * @return array<int, string>
     */
    public static function physicalExamImpairmentOptions(): array
    {
        return [
            'Aerobic capacity',
            'Circulation (art./venous/lymph.)',
            'Cranial & periph. nerve integrity',
            'Ergonomics & body mechanics',
            'Gait & balance',
            'Integumentary integrity',
            'Wound',
            'Joint mobility',
            'Motor function',
            'Neuromotor dev. & sensory integration',
            'Pain assessment',
            'Posture',
            'Range of motion',
            'Reflex integrity',
            'Sensory integration',
            'Ventilation & respiration',
        ];
    }

    protected function initializePhysicalExamination(): void
    {
        $this->loadPhysicalExaminationFromDatabase();
    }

    public function toggleImpairment(string $impairment): void
    {
        $this->authorize('update', $this->ensurePatient());

        if (in_array($impairment, $this->selectedImpairments, true)) {
            $this->selectedImpairments = array_values(
                array_filter(
                    $this->selectedImpairments,
                    static fn (string $item): bool => $item !== $impairment,
                ),
            );
        } else {
            $this->selectedImpairments[] = $impairment;
        }

        if ($this->editingExamTab === 'impairments') {
            $this->autoSaveExam();
        }
    }

    public function switchExamTab(string $tab): void
    {
        if ($this->editingExamTab !== null && $this->editingExamTab !== $tab) {
            $this->savePhysicalExamination(silent: true);
        }

        $this->activeExamTab = $tab;
        $this->editingExamTab = $tab;
    }

    public function setExamPainLevel(int $level): void
    {
        $this->examPainLevel = $level;
        if ($this->editingExamTab === 'pain') {
            $this->autoSaveExam();
        }
    }

    public function autoSaveExam(): void
    {
        if ($this->editingExamTab === null) {
            return;
        }

        $this->savePhysicalExamination(silent: true);
    }

    public function savePhysicalExamination(bool $silent = false): void
    {
        $patient = $this->ensurePatient();
        $this->authorize('update', $patient);

        $this->validate(SavePhysicalAssessmentRequest::rules());

        $data = new UpdatePhysicalAssessmentData(
            injuryId: $this->caseId,
            impairments: $this->selectedImpairments === [] ? null : $this->selectedImpairments,
            inspection: blank($this->examInspection) ? null : $this->examInspection,
            palpation: blank($this->examPalpation) ? null : $this->examPalpation,
            romData: $this->cleanNumericArray($this->romData),
            strengthData: $this->cleanNumericArray($this->strengthData),
            painLevel: $this->examPainLevel,
            medicationsForProblem: blank($this->examMedicationsForProblem) ? null : $this->examMedicationsForProblem,
            functionalLimitations: blank($this->examFunctionalLimitations) ? null : $this->examFunctionalLimitations,
            sensoryMotorReflexes: blank($this->examSensoryMotorReflexes) ? null : $this->examSensoryMotorReflexes,
            ergoGait: blank($this->examErgoGait) ? null : $this->examErgoGait,
        );

        app(SavePhysicalAssessmentAction::class)->execute(
            $data,
            $this->therapistUserId(),
            (int) $patient->user_id,
        );

        $this->editingExamTab = null;

        if (! $silent) {
            $this->dispatch('notify', message: 'Physical examination saved.');
        }
    }

    public function openExamEdit(): void
    {
        $this->authorize('update', $this->ensurePatient());
        $this->editingExamTab = $this->activeExamTab;
    }

    public function cancelExamEdit(): void
    {
        $this->loadPhysicalExaminationFromDatabase();
        $this->editingExamTab = null;
        $this->resetErrorBag(array_keys(SavePhysicalAssessmentRequest::rules()));
    }

    protected function loadPhysicalExaminationFromDatabase(): void
    {
        $patient = $this->patient;
        if ($patient === null || $this->caseId <= 0) {
            return;
        }

        $assessment = app(IPhysicalAssessmentService::class)->findByInjury(
            $this->caseId,
            $this->therapistUserId(),
            (int) $patient->user_id,
        );

        if ($assessment === null) {
            $this->resetPhysicalExamForm();

            return;
        }

        $this->selectedImpairments = $assessment->impairments ?? [];
        $this->examInspection = $assessment->inspection ?? '';
        $this->examPalpation = $assessment->palpation ?? '';
        $this->romData = $this->mergeRomData($assessment->rom_data ?? []);
        $this->strengthData = $this->mergeStrengthData($assessment->strength_data ?? []);
        $this->examPainLevel = $assessment->pain_level;
        $this->examMedicationsForProblem = $assessment->medications_for_problem ?? '';
        $this->examFunctionalLimitations = $assessment->functional_limitations ?? '';
        $this->examSensoryMotorReflexes = $assessment->sensory_motor_reflexes ?? '';
        $this->examErgoGait = $assessment->ergo_gait ?? '';
    }

    protected function resetPhysicalExamForm(): void
    {
        $this->activeExamTab = 'impairments';
        $this->selectedImpairments = [];
        $this->examInspection = '';
        $this->examPalpation = '';
        $this->romData = $this->defaultRomData();
        $this->strengthData = $this->defaultStrengthData();
        $this->examPainLevel = null;
        $this->examMedicationsForProblem = '';
        $this->examFunctionalLimitations = '';
        $this->examSensoryMotorReflexes = '';
        $this->examErgoGait = '';
    }

    /**
     * @param  array<string, array{left?: mixed, right?: mixed, l?: mixed, r?: mixed}>  $saved
     * @return array<string, array{left: string, right: string}>
     */
    private function mergeRomData(array $saved): array
    {
        $default = $this->defaultRomData();

        foreach ($saved as $joint => $values) {
            if (! isset($default[$joint])) {
                continue;
            }

            $default[$joint] = [
                'left' => (string) ($values['left'] ?? $values['l'] ?? ''),
                'right' => (string) ($values['right'] ?? $values['r'] ?? ''),
            ];
        }

        return $default;
    }

    /**
     * @param  array<string, array{left?: mixed, right?: mixed, l?: mixed, r?: mixed}>  $saved
     * @return array<string, array{left: string, right: string}>
     */
    private function mergeStrengthData(array $saved): array
    {
        $default = $this->defaultStrengthData();

        foreach ($saved as $muscle => $values) {
            if (! isset($default[$muscle])) {
                continue;
            }

            $default[$muscle] = [
                'left' => (string) ($values['left'] ?? $values['l'] ?? ''),
                'right' => (string) ($values['right'] ?? $values['r'] ?? ''),
            ];
        }

        return $default;
    }

    /**
     * @param  array<string, array{left: string, right: string}>  $data
     * @return array<string, array{left: int|float|string|null, right: int|float|string|null}>|null
     */
    private function cleanNumericArray(array $data): ?array
    {
        $clean = [];

        foreach ($data as $key => $sides) {
            $left = $sides['left'] !== '' ? $sides['left'] : null;
            $right = $sides['right'] !== '' ? $sides['right'] : null;

            if ($left !== null || $right !== null) {
                $clean[$key] = [
                    'left' => is_numeric($left) ? (float) $left : $left,
                    'right' => is_numeric($right) ? (float) $right : $right,
                ];
            }
        }

        return $clean === [] ? null : $clean;
    }

    /**
     * @return array<string, array{left: string, right: string}>
     */
    private function defaultRomData(): array
    {
        return [
            'neck' => ['left' => '', 'right' => ''],
            'shoulder' => ['left' => '', 'right' => ''],
            'elbow' => ['left' => '', 'right' => ''],
            'wrist' => ['left' => '', 'right' => ''],
            'hip' => ['left' => '', 'right' => ''],
            'knee' => ['left' => '', 'right' => ''],
            'ankle' => ['left' => '', 'right' => ''],
        ];
    }

    /**
     * @return array<string, array{left: string, right: string}>
     */
    private function defaultStrengthData(): array
    {
        return [
            'deltoid' => ['left' => '', 'right' => ''],
            'bicep' => ['left' => '', 'right' => ''],
            'tricep' => ['left' => '', 'right' => ''],
            'hamstring' => ['left' => '', 'right' => ''],
            'quadricep' => ['left' => '', 'right' => ''],
            'gastroc' => ['left' => '', 'right' => ''],
            'abd' => ['left' => '', 'right' => ''],
        ];
    }
}
