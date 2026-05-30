<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Interface\Services\IAdminPatientService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;
use UnitEnum;

class PatientDetail extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static string|UnitEnum|null $navigationGroup = 'MANAGEMENT';

    protected string $view = 'filament.admin.pages.patient-detail';

    protected static ?string $slug = 'patient-detail';

    protected static bool $shouldRegisterNavigation = false;

    #[Locked]
    public string $encryptedPatientId = '';

    public bool $showDisableModal = false;

    public bool $disableSubmitting = false;

    protected IAdminPatientService $service;

    public function boot(IAdminPatientService $service): void
    {
        $this->service = $service;
    }

    public function mount(): void
    {
        $encrypted = (string) request()->query('patient', '');

        if ($encrypted === '') {
            abort(404);
        }

        EncryptedId::decode($encrypted);

        $this->encryptedPatientId = $encrypted;
    }

    public function getTitle(): string
    {
        return 'Patient details';
    }

    public function getBreadcrumbs(): array
    {
        return [
            Patients::getUrl(panel: 'admin') => 'Patients',
            null => 'Details',
        ];
    }

    public function disableAccount(): void
    {
        $this->setAccountActive(false, 'Patient account disabled');
    }

    public function enableAccount(): void
    {
        $this->setAccountActive(true, 'Patient account enabled');
    }

    public function confirmDisableAccount(): void
    {
        $this->disableAccount();
    }

    protected function getViewData(): array
    {
        $patient = $this->encryptedPatientId !== ''
            ? $this->service->find(EncryptedId::decode($this->encryptedPatientId))
            : null;

        $user = $patient?->user;
        $therapist = $patient?->therapist;
        $therapistUser = $therapist?->user;
        $subscription = $therapistUser?->subscriptions?->first();
        $plan = $subscription?->plan;

        $patientName = $user !== null
            ? trim(($user->first_name ?? '').' '.($user->last_name ?? ''))
            : '';
        $therapistName = $therapistUser !== null
            ? trim(($therapistUser->first_name ?? '').' '.($therapistUser->last_name ?? ''))
            : '';

        $dob = $user?->date_of_birth;
        $firstVisit = $patient?->first_visit_date;
        $createdAt = $patient?->created_at;

        return [
            'patient' => [
                'name' => $patientName !== '' ? $patientName : '—',
                'initials' => $patient?->initials() ?: '—',
                'file_no' => $patient?->file_no ?? '—',
                'discipline' => $therapist?->type?->value,
                'status' => $patient === null ? null : ($patient->is_active ? 'Active' : 'Disabled'),
                'is_active' => (bool) ($patient?->is_active),
                'date_of_birth' => $dob !== null ? $dob->format('M d, Y') : null,
                'age' => $dob !== null ? $dob->age : null,
                'gender' => $user?->gender,
                'phone' => $user?->phone,
                'email' => $user?->email,
                'nationality' => $patient?->nationality,
                'created_on' => $createdAt !== null ? $createdAt->format('M d, Y') : null,
            ],
            'therapist' => [
                'encrypted_id' => $therapist !== null
                    ? EncryptedId::encode((int) $therapist->id)
                    : null,
                'name' => $therapistName !== '' ? $therapistName : null,
                'discipline' => $therapist?->type?->value,
                'plan' => $plan?->name,
                'file_no' => $patient?->file_no,
                'first_visit_date' => $firstVisit !== null ? $firstVisit->format('M d, Y') : null,
            ],
            'account' => [
                'status' => $patient === null ? null : ($patient->is_active ? 'Active' : 'Disabled'),
                'account_type' => 'Patient',
                'portal_access' => 'Not yet activated',
                'created_by' => $therapistName !== '' ? $therapistName : null,
                'created_on' => $createdAt !== null ? $createdAt->format('M d, Y') : null,
            ],
        ];
    }

    private function setAccountActive(bool $active, string $toastTitle): void
    {
        if ($this->encryptedPatientId === '') {
            return;
        }

        $patientId = EncryptedId::decode($this->encryptedPatientId);

        $this->service->setActiveStatus($patientId, $active);

        $this->showDisableModal = false;
        $this->disableSubmitting = false;

        Notification::make()
            ->title($toastTitle)
            ->success()
            ->duration(3000)
            ->send();

        $this->dispatch('close-disable-patient-modal');
    }
}
