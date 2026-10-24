<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Domains\Finance\Services\TransactionCategoryService;
use App\Filament\Physio\Concerns\InteractsWithPhysioSettingsSupport;
use App\Filament\Physio\Concerns\ManagesPhysioSettingsCategories;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class PhysioSettingsCategoriesTab extends Component
{
    use InteractsWithPhysioSettingsSupport;
    use ManagesPhysioSettingsCategories;

    public function boot(TransactionCategoryService $categoryService): void
    {
        $this->categoryService = $categoryService;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);
        $this->mountPhysioSettingsCategories();
    }

    public function updated(string $propertyName): void
    {
        $this->handleCategoryPropertyUpdated($propertyName);
    }

    public function render(): View
    {
        return view('filament.physio.livewire.physio-settings-categories-tab');
    }
}
