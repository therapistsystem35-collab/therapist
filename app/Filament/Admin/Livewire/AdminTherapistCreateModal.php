<?php

declare(strict_types=1);

namespace App\Filament\Admin\Livewire;

use App\Domains\Subscriptions\Repositories\DiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Filament\Admin\Concerns\ManagesAdminTherapistCreate;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

final class AdminTherapistCreateModal extends Component
{
    use ManagesAdminTherapistCreate;

    protected CreateTherapistAction $createAction;

    protected DiscountSubscriptionPlanRepository $discountRepository;

    protected SubscriptionPlanRepository $planRepository;

    public function boot(
        CreateTherapistAction $createAction,
        DiscountSubscriptionPlanRepository $discountRepository,
        SubscriptionPlanRepository $planRepository,
    ): void {
        $this->createAction = $createAction;
        $this->discountRepository = $discountRepository;
        $this->planRepository = $planRepository;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }

    #[On('open-admin-add-therapist')]
    public function handleOpenAddTherapist(): void
    {
        $this->resetCreateForm();
    }

    public function render(): View
    {
        return view('filament.admin.livewire.admin-therapist-create-modal');
    }
}
