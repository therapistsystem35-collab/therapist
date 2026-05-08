<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\Therapist;

use App\Domains\Therapists\Interface\Services\ITherapistService;
use Filament\Pages\Page;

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

    protected static ?string $slug = 'therapist-details';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.admin.TherapistPage.therapist-details';

    protected ITherapistService $therapistService;

    public function boot(ITherapistService $therapistService): void
    {
        $this->therapistService = $therapistService;
    }

    public function mount(): void
    {
        $this->therapistId = (int) request()->get('therapist_id', 0);

        if ($this->therapistId <= 0) {
            return;
        }

        $profile = $this->therapistService->findById($this->therapistId);
        $user = $profile->user;
        $subscription = $user->subscriptions()->latest('id')->first();

        $this->therapistName = $user->name;
        $this->therapistEmail = $user->email;
        $this->therapistAvatarInitials = mb_strtoupper(mb_substr($user->name, 0, 2));

        $this->accountStatus = $user->is_active ? 'Active' : 'Suspended';

        $this->totalPatients = $user->therapistPatients()->count();

        $this->specialty = $profile->type?->value ?? '';
        $this->registrationDate = $user->created_at?->toDateString() ?? '';

        if ($subscription !== null) {
            $this->subscriptionPlan = $subscription->plan?->name ?? '';
            $this->subscriptionStatus = ucfirst($subscription->status->value);
            $this->renewalDate = $subscription->renewal_date?->toDateString() ?? '';
        }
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
}
