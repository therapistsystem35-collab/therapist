<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\Interface\Services\IAdminPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\WithPagination;
use UnitEnum;

class Patients extends Page
{
    use WithPagination;

    public const PER_PAGE = 20;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static string|UnitEnum|null $navigationGroup = 'MANAGEMENT';

    protected string $view = 'filament.admin.pages.patients';

    protected static ?string $title = 'Patients';

    protected static ?int $navigationSort = 11;

    public string $search = '';

    public string $therapistSearch = '';

    public string $status = '';

    /** @var list<string> */
    public array $selectedIds = [];

    /** @var list<array{encrypted_id: string, name: string, type: ?string}> */
    public array $therapistSuggestions = [];

    protected IAdminPatientService $service;

    public function boot(IAdminPatientService $service): void
    {
        $this->service = $service;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedTherapistSearch(): void
    {
        $this->resetPage();
        $this->refreshTherapistSuggestions();
    }

    public function clearSelection(): void
    {
        $this->selectedIds = [];
    }

    public function bulkEnableComingSoon(): void
    {
        $this->notifyComingSoon('Bulk enable accounts');
    }

    public function bulkDisableComingSoon(): void
    {
        $this->notifyComingSoon('Bulk disable accounts');
    }

    public function disableAccountComingSoon(string $encryptedId): void
    {
        $this->setAccountActive($encryptedId, false);
    }

    public function enableAccountComingSoon(string $encryptedId): void
    {
        $this->setAccountActive($encryptedId, true);
    }

    public function removePatientComingSoon(string $encryptedId): void
    {
        unset($encryptedId);

        $this->notifyComingSoon('Remove patient');
    }

    public function viewActivityLogComingSoon(string $encryptedId): void
    {
        unset($encryptedId);

        $this->notifyComingSoon('Activity log');
    }

    public function editPatientComingSoon(string $encryptedId): void
    {
        unset($encryptedId);

        $this->notifyComingSoon('Edit patient');
    }

    protected function getViewData(): array
    {
        $paginator = $this->service->list(
            new AdminPatientFilterData(
                search: $this->search !== '' ? $this->search : null,
                therapistSearch: $this->therapistSearch !== '' ? $this->therapistSearch : null,
                status: $this->status !== '' ? $this->status : null,
            ),
            self::PER_PAGE,
        );

        return [
            'patients' => $paginator->through(fn (Patient $patient): array => $this->presentRow($patient)),
            'stats' => $this->service->stats(),
        ];
    }

    /**
     * @return array{
     *     encrypted_id: string,
     *     name: string,
     *     initials: string,
     *     file_no: string,
     *     discipline: ?string,
     *     therapist_name: ?string,
     *     therapist_discipline: ?string,
     *     therapist_encrypted_id: ?string,
     *     email: ?string,
     *     phone: ?string,
     *     status: string,
     * }
     */
    private function presentRow(Patient $patient): array
    {
        $user = $patient->user;
        $therapist = $patient->therapist;
        $therapistUser = $therapist?->user;

        $patientName = trim(($user?->first_name ?? '').' '.($user?->last_name ?? ''));
        $therapistName = trim(($therapistUser?->first_name ?? '').' '.($therapistUser?->last_name ?? ''));

        return [
            'encrypted_id' => EncryptedId::encode((int) $patient->id),
            'name' => $patientName !== '' ? $patientName : '—',
            'initials' => $patient->initials() !== '' ? $patient->initials() : '—',
            'file_no' => (string) $patient->file_no,
            'discipline' => $therapist?->type?->value,
            'therapist_name' => $therapistName !== '' ? $therapistName : null,
            'therapist_discipline' => $therapist?->type?->value,
            'therapist_encrypted_id' => $therapist !== null
                ? EncryptedId::encode((int) $therapist->id)
                : null,
            'email' => $user?->email,
            'phone' => $user?->phone,
            'status' => $patient->is_active ? 'Active' : 'Disabled',
        ];
    }

    private function setAccountActive(string $encryptedId, bool $active): void
    {
        $patientId = EncryptedId::decode($encryptedId);

        $this->service->setActiveStatus($patientId, $active);

        Notification::make()
            ->title($active ? 'Patient account enabled' : 'Patient account disabled')
            ->success()
            ->duration(3000)
            ->send();
    }

    private function refreshTherapistSuggestions(): void
    {
        $term = trim($this->therapistSearch);

        if ($term === '') {
            $this->therapistSuggestions = [];

            return;
        }

        $like = '%'.strtolower($term).'%';
        $phoneLike = '%'.$term.'%';

        $rows = TherapistProfile::withoutGlobalScopes()
            ->with('user')
            ->join('users', 'users.id', '=', 'therapist_profiles.user_id')
            ->where(function ($q) use ($like, $phoneLike): void {
                $q->whereRaw('LOWER(users.first_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(users.last_name) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(CONCAT(users.first_name, ' ', users.last_name)) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(users.email, '')) LIKE ?", [$like])
                    ->orWhere('users.phone', 'like', $phoneLike);
            })
            ->orderBy('users.first_name')
            ->select('therapist_profiles.*')
            ->limit(8)
            ->get();

        $this->therapistSuggestions = $rows
            ->map(static function (TherapistProfile $profile): array {
                $user = $profile->user;
                $name = trim(($user?->first_name ?? '').' '.($user?->last_name ?? ''));

                return [
                    'encrypted_id' => EncryptedId::encode((int) $profile->id),
                    'name' => $name !== '' ? $name : '—',
                    'type' => $profile->type?->value,
                ];
            })
            ->values()
            ->all();
    }

    private function notifyComingSoon(string $action): void
    {
        Notification::make()
            ->title($action.' — coming soon')
            ->body('This action will be available in a follow-up.')
            ->success()
            ->duration(3000)
            ->send();
    }
}
