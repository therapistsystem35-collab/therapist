<?php

declare(strict_types=1);

namespace App\Livewire\Physio;

use App\Domains\Injuries\Actions\CloseCaseAction;
use App\Domains\Injuries\Actions\UpdateCaseAction;
use App\Domains\Injuries\DTO\UpdateCaseData;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class PhysioCaseDetail extends Component
{
    public ?Patient $patient = null;

    public ?Injury $case = null;

    public bool $editingCaseInfo = false;

    public ?string $editTitle = null;

    public ?string $editDiagnose = null;

    public ?string $editInjuryType = null;

    public ?string $editCause = null;

    public ?string $editNotes = null;

    public ?string $editStatus = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $patientId = (int) request()->query('patient_id', 0);
        $caseId = (int) request()->query('case_id', 0);
        if ($patientId <= 0 || $caseId <= 0) {
            abort(404);
        }

        $patient = app(IPatientService::class)->findForTherapist($patientId, (int) auth()->id());
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('view', $patient);

        $injury = app(IInjuryService::class)->findForPatient($caseId, (int) $patient->user_id);
        if ($injury === null) {
            abort(404);
        }

        $this->patient = $patient;
        $this->case = $injury;
        $this->syncEditFieldsFromCase();
    }

    public function getRenderHookScopes(): array
    {
        return [];
    }

    public function getExtraBodyAttributes(): array
    {
        return [];
    }

    public function getTitle(): string|Htmlable
    {
        return $this->case?->title ?? 'Case';
    }

    public function editCaseInfo(): void
    {
        $this->authorizePatientUpdate();
        $this->syncEditFieldsFromCase();
        $this->editingCaseInfo = true;
    }

    public function cancelCaseInfo(): void
    {
        $this->syncEditFieldsFromCase();
        $this->editingCaseInfo = false;
        $this->resetErrorBag(array_keys($this->caseInfoRules()));
    }

    public function saveCaseInfo(): void
    {
        $this->authorizePatientUpdate();

        $case = $this->requireCase();
        $this->validate($this->caseInfoRules());

        $endDate = $this->editStatus === 'active'
            ? null
            : $case->end_date?->format('Y-m-d');

        $updated = app(UpdateCaseAction::class)->execute($case, new UpdateCaseData(
            title: trim((string) $this->editTitle),
            diagnose: $this->emptyToNullString($this->editDiagnose),
            injuryType: $this->emptyToNullString($this->editInjuryType),
            bodyArea: $case->body_area,
            severity: $case->severity,
            cause: $this->emptyToNullString($this->editCause),
            injuryDate: $case->injury_date?->format('Y-m-d'),
            notes: $this->emptyToNullString($this->editNotes),
            status: trim((string) $this->editStatus),
            endDate: $endDate,
        ));

        $this->case = $updated;
        $this->syncEditFieldsFromCase();
        $this->editingCaseInfo = false;

        Notification::make()
            ->title('Case updated')
            ->success()
            ->duration(2500)
            ->send();
    }

    public function closeCase(): void
    {
        $this->authorizePatientUpdate();
        $case = $this->requireCase();
        $updated = app(CloseCaseAction::class)->execute($case);
        $this->case = $updated;
        $this->syncEditFieldsFromCase();

        Notification::make()
            ->title('Case closed')
            ->success()
            ->duration(2500)
            ->send();
    }

    public function reopenCase(): void
    {
        $this->authorizePatientUpdate();
        $case = $this->requireCase();

        $updated = app(UpdateCaseAction::class)->execute($case, new UpdateCaseData(
            title: $case->title,
            diagnose: $case->diagnose,
            injuryType: $case->injury_type,
            bodyArea: $case->body_area,
            severity: $case->severity,
            cause: $case->cause,
            injuryDate: $case->injury_date?->format('Y-m-d'),
            notes: $case->notes,
            status: 'active',
            endDate: null,
        ));

        $this->case = $updated;
        $this->syncEditFieldsFromCase();

        Notification::make()
            ->title('Case reopened')
            ->success()
            ->duration(2500)
            ->send();
    }

    public function render(): View
    {
        return view('livewire.physio.physio-case-detail')
            ->layout('filament-panels::components.layout.index', ['livewire' => $this]);
    }

    /**
     * @return array<string, mixed>
     */
    private function caseInfoRules(): array
    {
        return [
            'editTitle' => ['required', 'string', 'max:255'],
            'editDiagnose' => ['nullable', 'string', 'max:5000'],
            'editInjuryType' => ['nullable', 'string', 'max:255'],
            'editCause' => ['nullable', 'string', 'max:255'],
            'editNotes' => ['nullable', 'string', 'max:5000'],
            'editStatus' => ['required', 'in:active,on_hold,closed'],
        ];
    }

    private function syncEditFieldsFromCase(): void
    {
        $case = $this->case;
        if ($case === null) {
            return;
        }

        $this->editTitle = $case->title ?? '';
        $this->editDiagnose = $case->diagnose ?? '';
        $this->editInjuryType = $case->injury_type ?? '';
        $this->editCause = $case->cause ?? '';
        $this->editNotes = $case->notes ?? '';
        $this->editStatus = $case->status ?? 'active';
    }

    private function requireCase(): Injury
    {
        $case = $this->case;
        if ($case === null) {
            abort(404);
        }

        return $case;
    }

    private function authorizePatientUpdate(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);
    }

    private function emptyToNullString(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
