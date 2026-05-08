<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\Therapist;

use App\Domains\Subscriptions\Models\SubscriptionPlan as SubscriptionPlanModel;
use App\Domains\Therapists\Actions\UpdateTherapistAction;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Interface\Services\ITherapistService;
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
    public string $subscriptionPlan = '';
    public string $subscriptionStatus = '';

    public int $totalPatients = 0;

    public string $specialty = '';
    public string $registrationDate = '';

    public string $renewalDate = '';

    public array $editData = [
        'therapist_id'    => '',
        'name'            => '',
        'email'           => '',
        'password'        => '',
        'phone'           => '',
        'dob'             => '',
        'type'            => '',
        'license_nb'      => '',
        'clinic_address'  => '',
        'plan_id'         => '',
        'duration_months' => '',
    ];

    protected static ?string $slug = 'therapist-details';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.admin.TherapistPage.therapist-details';

    protected ITherapistService $therapistService;

    protected UpdateTherapistAction $updateAction;

    public function boot(
        ITherapistService $therapistService,
        UpdateTherapistAction $updateAction,
    ): void {
        $this->therapistService = $therapistService;
        $this->updateAction = $updateAction;
    }

    public function mount(): void
    {
        $this->therapistId = (int) request()->get('therapist_id', 0);

        if ($this->therapistId <= 0) {
            return;
        }

        $this->loadTherapist($this->therapistId);
    }

    protected function rules(): array
    {
        return [
            'editData.name'            => ['required', 'string', 'max:255'],
            'editData.email'           => ['required', 'email'],
            'editData.password'        => ['nullable', 'string', 'min:8'],
            'editData.phone'           => ['required', 'string'],
            'editData.dob'             => ['required', 'date'],
            'editData.type'            => ['required', 'string', 'in:Physical Therapist'],
            'editData.license_nb'      => ['required', 'string'],
            'editData.clinic_address'  => ['required', 'string'],
            'editData.plan_id'         => ['required', 'integer', 'exists:subscription_plans,id'],
            'editData.duration_months' => ['nullable', 'integer', 'in:3,6,12'],
        ];
    }

    public function updateTherapistData(): void
    {
        $this->validate();

        $dto = UpdateTherapistDTO::fromArray([
            'name'            => $this->editData['name'],
            'email'           => $this->editData['email'],
            'password'        => $this->editData['password'],
            'type'            => $this->editData['type'],
            'license_nb'      => $this->editData['license_nb'],
            'phone'           => $this->editData['phone'],
            'dob'             => $this->editData['dob'],
            'clinic_address'  => $this->editData['clinic_address'],
            'plan_id'         => $this->editData['plan_id'],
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

    private function loadTherapist(int $id): void
    {
        $profile = $this->therapistService->findById($id);
        $user = $profile->user;
        $subscription = $user->subscriptions()->latest('id')->first();

        $this->therapistName = $user->name;
        $this->therapistEmail = $user->email;
        $this->therapistAvatarInitials = mb_strtoupper(mb_substr($user->name, 0, 2));

        $this->accountStatus = $user->is_active ? 'Active' : 'Suspended';

        $this->totalPatients = $user->therapistPatients()->count();

        $this->specialty = $profile->type?->value ?? '';
        $this->registrationDate = $user->created_at?->toDateString() ?? '';

        $this->subscriptionPlan = '';
        $this->subscriptionStatus = '';
        $this->renewalDate = '';

        if ($subscription !== null) {
            $this->subscriptionPlan = $subscription->plan?->name ?? '';
            $this->subscriptionStatus = ucfirst($subscription->status->value);
            $this->renewalDate = $subscription->renewal_date?->toDateString() ?? '';
        }

        $this->editData = [
            'therapist_id'    => $id,
            'name'            => $user->name,
            'email'           => $user->email,
            'password'        => '',
            'phone'           => $profile->phone ?? '',
            'dob'             => $profile->dob?->toDateString() ?? '',
            'type'            => $profile->type?->value ?? '',
            'license_nb'      => $profile->license_nb ?? '',
            'clinic_address'  => $profile->clinic_address ?? '',
            'plan_id'         => $subscription?->plan_id ?? '',
            'duration_months' => '',
        ];
    }
}
