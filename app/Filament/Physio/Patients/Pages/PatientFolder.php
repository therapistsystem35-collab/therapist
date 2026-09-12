<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Presenters\PatientPresenter;
use App\Filament\Concerns\ConvertsFilamentBreadcrumbsToPageItems;
use App\Filament\Physio\Pages\PatientsList;
use App\Filament\Physio\Patients\Support\PatientFolderStore;
use Filament\Pages\Page;

class PatientFolder extends Page
{
    use AuthorizesPhysioPatientAccess;
    use ConvertsFilamentBreadcrumbsToPageItems;
    use DecryptsRouteIds;

    public string $encryptedPatientId = '';

    private int $patientId = 0;

    public ?int $folderId = null;

    public array $folder = [];

    public array $items = [];

    public string $folderType = 'notes';

    public string $patientName = 'John Anderson';

    public ?Patient $patient = null;

    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'patient-folder';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.patients.patient-folder';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->patientId = $this->decryptPatientId();
        $this->encryptedPatientId = $this->encryptedPatientIdFromRequest($this->patientId);
        $this->authorizePatientOwnership($this->patientId);

        $patient = app(IPatientService::class)
            ->findForTherapist($this->patientId, $this->therapistUserId());

        if ($patient !== null) {
            $this->patient = $patient;
            $this->patientName = PatientPresenter::fullName($patient);
        }

        $this->folderId = (int) request()->get('folder_id', 1);
        $folderName = trim((string) request()->get('folder_name', ''));
        $folderType = (string) request()->get('folder_type', 'notes');

        if ($folderName !== '') {
            $this->folder = [
                'id' => $this->folderId,
                'name' => $folderName,
                'type' => in_array($folderType, PatientFolderStore::availableTypes(), true) ? $folderType : 'notes',
            ];
        } else {
            $this->folder = PatientFolderStore::find($this->patientId, $this->folderId)
                ?? PatientFolderStore::all($this->patientId)[0]
                ?? [
                    'id' => 0,
                    'name' => 'Folder',
                    'type' => 'notes',
                ];
        }

        $this->folderId = $this->folder['id'];
        $this->folderType = $this->folder['type'];
        $this->items = PatientFolderStore::sampleItemsFor($this->folderType);
    }

    public function getTitle(): string
    {
        return $this->folder['name'] ?? 'Folder';
    }

    public function getBreadcrumbs(): array
    {
        return [
            route(PatientsList::getRouteName()) => 'Patients',
            PatientProfile::getUrl(['patient_id' => $this->encryptedPatientId]) => $this->patientName,
            null => $this->getTitle(),
        ];
    }
}
