<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\Therapist;

use App\Domains\Subscriptions\Models\SubscriptionPlan as SubscriptionPlanModel;
use App\Domains\Therapists\Actions\ToggleTherapistStatusAction;
use App\Domains\Therapists\Actions\UpdateTherapistAction;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Models\TherapistProfile;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;

class TherapistDetails extends Page
{
    public ?int $therapistId = null;

    public string $therapistName = '';

    public string $therapistEmail = '';

    public string $therapistAvatarInitials = '';

    public string $accountStatus = '';

    public bool $isActive = true;

    public string $verificationStatus = '';

    public string $subscriptionPlan = '';

    public string $subscriptionStatus = '';

    public string $paymentStatus = '';

    public int $totalPatients = 0;

    public string $storageUsed = '';

    public string $storageLimit = '';

    public int $storagePercent = 0;

    public string $specialty = '';

    public string $registrationDate = '';

    public string $lastActivity = '';

    public string $renewalDate = '';

    public string $licenseReviewNotes = '';

    public string $phone = '';

    public string $licenseNb = '';

    public string $clinicAddress = '';

    public string $dob = '';

    public string|int $planId = '';

    public array $editData = [
        'therapist_id' => '',
        'name' => '',
        'email' => '',
        'password' => '',
        'phone' => '',
        'dob' => '',
        'type' => '',
        'license_nb' => '',
        'clinic_address' => '',
        'plan_id' => '',
        'duration_months' => '',
    ];

    protected static ?string $slug = 'therapist-details';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.admin.TherapistPage.therapist-details';

    protected UpdateTherapistAction $updateAction;

    protected ToggleTherapistStatusAction $toggleAction;

    public function boot(
        UpdateTherapistAction $updateAction,
        ToggleTherapistStatusAction $toggleAction,
    ): void {
        $this->updateAction = $updateAction;
        $this->toggleAction = $toggleAction;
    }

    public function mount(): void
    {
        $this->therapistId = (int) request()->get('therapist_id', 1);

        $this->loadTherapist($this->therapistId);
    }

    protected function rules(): array
    {
        return [
            'editData.name' => ['required', 'string', 'max:255'],
            'editData.email' => ['required', 'email'],
            'editData.password' => ['nullable', 'string', 'min:8'],
            'editData.phone' => ['required', 'string'],
            'editData.dob' => ['required', 'date'],
            'editData.type' => ['required', 'string', 'in:Physical Therapist'],
            'editData.license_nb' => ['required', 'string'],
            'editData.clinic_address' => ['required', 'string'],
            'editData.plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'editData.duration_months' => ['nullable', 'integer', 'in:3,6,12'],
        ];
    }

    public function updateTherapistData(): void
    {
        $this->validate();

        $dto = UpdateTherapistDTO::fromArray([
            'name' => $this->editData['name'],
            'email' => $this->editData['email'],
            'password' => $this->editData['password'],
            'type' => $this->editData['type'],
            'license_nb' => $this->editData['license_nb'],
            'phone' => $this->editData['phone'],
            'dob' => $this->editData['dob'],
            'clinic_address' => $this->editData['clinic_address'],
            'plan_id' => $this->editData['plan_id'],
            'duration_months' => $this->editData['duration_months'],
        ]);

        $this->updateAction->execute(
            (int) $this->editData['therapist_id'],
            $dto,
        );

        $this->loadTherapist((int) $this->editData['therapist_id']);

        $this->dispatch('close-edit-therapist');

        Notification::make()
            ->title('Therapist updated successfully')
            ->success()
            ->send();
    }

    public function toggleStatus(): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        $newStatus = ! $this->isActive;

        $this->toggleAction->execute((int) $this->therapistId, $newStatus);

        $this->isActive = $newStatus;
        $this->accountStatus = $newStatus ? 'Active' : 'Suspended';

        Notification::make()
            ->title($newStatus ? 'Therapist activated successfully' : 'Therapist suspended successfully')
            ->status($newStatus ? 'success' : 'warning')
            ->send();
    }

    /**
     * @return Collection<int, SubscriptionPlanModel>
     */
    public function getSelectableSubscriptionPlansProperty(): Collection
    {
        return SubscriptionPlanModel::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function getTitle(): string
    {
        return 'Therapist Details';
    }

    public function getBreadcrumbs(): array
    {
        return [
            Therapists::getUrl(panel: 'admin') => 'Therapists',
            null => $this->therapistName,
        ];
    }

    private function loadTherapist(int $therapistId): void
    {
        $profile = TherapistProfile::query()
            ->with([
                'user',
                'user.subscriptions.plan',
            ])
            ->find($therapistId);

        if ($profile === null) {
            abort(404);
        }

        $user = $profile->user;
        $subscription = $user->subscriptions()->latest('id')->first();

        $this->therapistName = $user->name;
        $this->therapistEmail = $user->email;
        $this->therapistAvatarInitials = mb_strtoupper(mb_substr($user->name, 0, 2));

        $this->isActive = (bool) $user->is_active;
        $this->accountStatus = $this->isActive ? 'Active' : 'Suspended';
        $this->verificationStatus = 'Verified';

        $this->subscriptionPlan = $subscription?->plan?->name ?? 'None';
        $this->subscriptionStatus = $subscription !== null
            ? ucfirst($subscription->status instanceof BackedEnum ? $subscription->status->value : (string) $subscription->status)
            : 'None';
        $this->paymentStatus = $subscription?->status instanceof BackedEnum
            ? ucfirst($subscription->status->value)
            : ucfirst((string) ($subscription?->status ?? 'None'));

        $this->totalPatients = $user->therapistPatients()->count();
        $this->storageUsed = '0 GB';
        $this->storageLimit = '10 GB';
        $this->storagePercent = 0;

        $this->specialty = $profile->type instanceof BackedEnum
            ? $profile->type->value
            : ($profile->type ?? 'N/A');
        $this->registrationDate = $profile->created_at?->format('Y-m-d') ?? 'N/A';
        $this->lastActivity = $user->updated_at?->diffForHumans() ?? 'N/A';
        $this->phone = $profile->phone ?? '';
        $this->licenseNb = $profile->license_nb ?? '';
        $this->clinicAddress = $profile->clinic_address ?? '';
        $this->dob = $profile->dob?->format('Y-m-d') ?? '';
        $this->planId = $subscription?->plan_id ?? '';

        $this->renewalDate = $subscription?->renewal_date?->format('Y-m-d') ?? 'N/A';
        $this->licenseReviewNotes = 'No notes available.';

        $this->editData = [
            'therapist_id' => $therapistId,
            'name' => $this->therapistName,
            'email' => $this->therapistEmail,
            'password' => '',
            'phone' => $this->phone,
            'dob' => $this->dob,
            'type' => $profile->type instanceof BackedEnum
                ? $profile->type->value
                : (string) ($profile->type ?? ''),
            'license_nb' => $this->licenseNb,
            'clinic_address' => $this->clinicAddress,
            'plan_id' => $this->planId,
            'duration_months' => '',
        ];
    }
}
