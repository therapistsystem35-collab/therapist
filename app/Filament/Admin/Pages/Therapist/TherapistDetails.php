<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\Therapist;

use App\Domains\Patients\Models\Patient;
use App\Domains\Storage\DTO\UpdateStorageQuotaData;
use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\Subscriptions\Models\SubscriptionPlan as SubscriptionPlanModel;
use App\Domains\Therapists\Actions\ToggleTherapistStatusAction;
use App\Domains\Therapists\Actions\UpdateTherapistAction;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use BackedEnum;
use Illuminate\Validation\Rule;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;
use Throwable;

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

    public string $dateOfBirth = '';

    public string|int $planId = '';

    public bool $showAdjustQuotaModal = false;

    public string $adjustQuotaInput = '';

    public string $adjustQuotaError = '';

    /** Used to exclude the current account from the unique email rule. */
    public ?int $therapistUserId = null;

    /** Suppresses realtime validation while programmatically filling editData in loadTherapist(). */
    private bool $suppressEditRealtimeValidation = false;

    public array $editData = [
        'therapist_id' => '',
        'first_name' => '',
        'middle_name' => '',
        'last_name' => '',
        'email' => '',
        'password' => '',
        'phone' => '',
        'date_of_birth' => '',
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

    protected IStorageService $storageService;

    public function boot(
        UpdateTherapistAction $updateAction,
        ToggleTherapistStatusAction $toggleAction,
        IStorageService $storageService,
    ): void {
        $this->updateAction = $updateAction;
        $this->toggleAction = $toggleAction;
        $this->storageService = $storageService;
    }

    public function mount(): void
    {
        $encodedId = request()->get('therapist_id');

        if ($encodedId === null || $encodedId === '') {
            abort(404);
        }

        try {
            $realId = decrypt($encodedId);
        } catch (Throwable) {
            abort(404);
        }

        $this->therapistId = (int) $realId;

        $this->loadTherapist($this->therapistId);
    }

    protected function rules(): array
    {
        return [
            'editData.first_name' => [
                'required',
                'string',
                'min:1',
                'max:100',
            ],
            'editData.middle_name' => [
                'nullable',
                'string',
                'max:100',
            ],
            'editData.last_name' => [
                'required',
                'string',
                'min:1',
                'max:100',
            ],
            'editData.email' => [
                'required',
                'email:rfc',
                ...($this->therapistUserId !== null
                    ? [Rule::unique('users', 'email')->ignore($this->therapistUserId)]
                    : [Rule::unique('users', 'email')]),
            ],
            'editData.password' => [
                'nullable',
                'string',
                'min:8',
            ],
            'editData.phone' => [
                'required',
                'string',
                'regex:/^\+[1-9]\d{6,14}$/',
            ],
            'editData.date_of_birth' => [
                'required',
                'date',
                'before:today',
                'after:1900-01-01',
            ],
            'editData.type' => [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (TherapistType $case): string => $case->value,
                    TherapistType::cases(),
                )),
            ],
            'editData.license_nb' => [
                'nullable',
                'string',
                'max:50',
            ],
            'editData.clinic_address' => [
                'nullable',
                'string',
                'max:255',
            ],
            'editData.plan_id' => [
                'required',
                'integer',
                'exists:subscription_plans,id',
            ],
            'editData.duration_months' => [
                'nullable',
                'integer',
                'in:3,6,12',
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'editData.email.required' => 'Email address is required.',
            'editData.email.email' => 'Please enter a valid email address.',
            'editData.email.unique' => 'This email is already registered.',
            'editData.password.min' => 'Password must be at least 8 characters.',
            'editData.first_name.required' => 'First name is required.',
            'editData.first_name.min' => 'First name must be at least 1 character.',
            'editData.first_name.max' => 'First name must not exceed 100 characters.',
            'editData.middle_name.max' => 'Middle name must not exceed 100 characters.',
            'editData.last_name.required' => 'Last name is required.',
            'editData.last_name.min' => 'Last name must be at least 1 character.',
            'editData.last_name.max' => 'Last name must not exceed 100 characters.',
            'editData.phone.required' => 'Phone number is required.',
            'editData.phone.regex' => 'Phone number must start with + followed by digits (e.g. +9613000001).',
            'editData.date_of_birth.required' => 'Date of birth is required.',
            'editData.date_of_birth.date' => 'Please enter a valid date.',
            'editData.date_of_birth.before' => 'Date of birth cannot be in the future.',
            'editData.date_of_birth.after' => 'Please enter a valid date of birth.',
            'editData.type.required' => 'Please select a therapist type.',
            'editData.type.in' => 'Invalid therapist type selected.',
            'editData.plan_id.required' => 'Please select a subscription plan.',
            'editData.plan_id.exists' => 'Selected plan is invalid.',
            'editData.duration_months.in' => 'Invalid duration selected.',
        ];
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        if ($this->suppressEditRealtimeValidation) {
            return;
        }

        if (! str_starts_with($propertyName, 'editData.')) {
            return;
        }

        $this->validateOnly($propertyName);
    }

    public function updateTherapistData(): void
    {
        $this->validate();

        $dto = UpdateTherapistDTO::fromArray([
            'first_name' => $this->editData['first_name'],
            'middle_name' => $this->editData['middle_name'],
            'last_name' => $this->editData['last_name'],
            'email' => $this->editData['email'],
            'password' => $this->editData['password'],
            'type' => $this->editData['type'],
            'license_nb' => $this->editData['license_nb'],
            'phone' => $this->editData['phone'],
            'date_of_birth' => $this->editData['date_of_birth'],
            'clinic_address' => $this->editData['clinic_address'],
            'plan_id' => $this->editData['plan_id'],
            'duration_months' => $this->editData['duration_months'],
        ]);

        $this->updateAction->execute(
            (int) $this->editData['therapist_id'],
            $dto,
        );

        $this->loadTherapist((int) $this->editData['therapist_id']);

        $this->dispatch('close-edit-therapist-modal');

        Notification::make()
            ->title('Therapist updated successfully')
            ->success()
            ->send();
    }

    public function resetEditForm(): void
    {
        $this->resetValidation();

        if ($this->therapistId !== null && $this->therapistId > 0) {
            $this->loadTherapist($this->therapistId);
        }
    }

    public function toggleTherapistActive(): void
    {
        $this->setTherapistActive(! $this->isActive);
    }

    public function setTherapistActive(bool $isActive): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        $this->toggleAction->execute((int) $this->therapistId, $isActive);

        $this->isActive = $isActive;
        $this->accountStatus = $isActive ? 'Active' : 'Suspended';

        Notification::make()
            ->title($isActive ? 'Therapist activated' : 'Therapist deactivated')
            ->status($isActive ? 'success' : 'warning')
            ->send();
    }

    /**
     * @return Collection<int, SubscriptionPlanModel>
     */
    public function getSelectableSubscriptionPlansProperty(): Collection
    {
        return SubscriptionPlanModel::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    public function getTitle(): string
    {
        return $this->therapistName !== '' ? $this->therapistName : 'Therapist Details';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function getBreadcrumbs(): array
    {
        return [
            Therapists::getUrl(panel: 'admin') => 'Therapists',
            null => $this->therapistName,
        ];
    }

    public function openAdjustQuotaModal(): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        $stats = $this->storageService->getStats($this->therapistId);

        $this->adjustQuotaInput = (string) $stats['quota_mb'];
        $this->adjustQuotaError = '';
        $this->showAdjustQuotaModal = true;
    }

    public function closeAdjustQuotaModal(): void
    {
        $this->showAdjustQuotaModal = false;
        $this->adjustQuotaInput = '';
        $this->adjustQuotaError = '';
    }

    public function addToAdjustQuota(int $mb): void
    {
        $current = (int) $this->adjustQuotaInput;

        if ($current <= 0 && $this->therapistId !== null && $this->therapistId > 0) {
            $current = (int) $this->storageService->getStats($this->therapistId)['quota_mb'];
        }

        $this->adjustQuotaInput = (string) ($current + $mb);
    }

    public function saveStorageQuota(): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        try {
            $this->storageService->updateQuota(new UpdateStorageQuotaData(
                therapistProfileId: $this->therapistId,
                quotaMb: (int) $this->adjustQuotaInput,
            ));
        } catch (InvalidArgumentException $exception) {
            $this->adjustQuotaError = $exception->getMessage();

            return;
        }

        $this->closeAdjustQuotaModal();

        $this->dispatch('notify', type: 'success', message: 'Storage quota updated.');
    }

    protected function getViewData(): array
    {
        $storageStats = $this->therapistId !== null && $this->therapistId > 0
            ? $this->storageService->getStats($this->therapistId)
            : [
                'used_bytes' => 0,
                'quota_mb' => 5120,
                'quota_bytes' => 5120 * 1024 * 1024,
                'file_count' => 0,
                'used_percent' => 0.0,
                'used_label' => '0 KB / 5.0 GB',
                'status' => 'normal',
                'remaining_label' => '5.0 GB',
            ];

        return array_merge(parent::getViewData(), [
            'storageStats' => $storageStats,
        ]);
    }

    private function loadTherapist(int $therapistId): void
    {
        $this->suppressEditRealtimeValidation = true;

        try {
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
            $this->therapistUserId = (int) $user->id;

            $subscription = $user->subscriptions()->latest('id')->first();

            $this->therapistName = $user->fullName();
            $this->therapistEmail = $user->email;
            $this->therapistAvatarInitials = mb_strtoupper($user->initials());

            $this->isActive = (bool) $user->is_active;
            $this->accountStatus = $this->isActive ? 'Active' : 'Suspended';
            $this->verificationStatus = 'Verified';

            $this->subscriptionPlan = $subscription?->plan?->name
                ?? (is_array($subscription?->plan_json) ? ($subscription->plan_json['name'] ?? 'None') : 'None');

            $subscriptionExpired = $subscription !== null
                && $subscription->end_date !== null
                && $subscription->end_date->isPast();
            $this->subscriptionStatus = $subscription === null
                ? 'None'
                : ($subscriptionExpired ? 'Expired' : 'Active');
            $this->paymentStatus = $this->subscriptionStatus;

            $this->totalPatients = Patient::query()
                ->where('therapist_id', (int) $profile->id)
                ->count();
            $this->storageUsed = '0 GB';
            $this->storageLimit = '10 GB';
            $this->storagePercent = 0;

            $this->specialty = $profile->type instanceof BackedEnum
                ? $profile->type->value
                : ($profile->type ?? 'N/A');
            $this->registrationDate = $profile->created_at?->format('Y-m-d') ?? 'N/A';
            $this->lastActivity = $user->updated_at?->diffForHumans() ?? 'N/A';
            $this->phone = $user->phone ?? '';
            $this->licenseNb = $profile->license_nb ?? '';
            $this->clinicAddress = $profile->clinic_address ?? '';
            $this->dateOfBirth = $user->date_of_birth?->format('Y-m-d') ?? '';
            $this->planId = $subscription?->plan_id ?? '';

            $this->renewalDate = $subscription?->end_date?->format('Y-m-d') ?? 'N/A';
            $this->licenseReviewNotes = 'No notes available.';

            $this->editData = [
                'therapist_id' => $therapistId,
                'first_name' => $user->first_name,
                'middle_name' => $user->middle_name ?? '',
                'last_name' => $user->last_name,
                'email' => $this->therapistEmail,
                'password' => '',
                'phone' => $this->phone,
                'date_of_birth' => $this->dateOfBirth,
                'type' => $profile->type instanceof BackedEnum
                    ? $profile->type->value
                    : (string) ($profile->type ?? ''),
                'license_nb' => $this->licenseNb,
                'clinic_address' => $this->clinicAddress,
                'plan_id' => $this->planId,
                'duration_months' => '',
            ];
        } finally {
            $this->suppressEditRealtimeValidation = false;
        }
    }
}
