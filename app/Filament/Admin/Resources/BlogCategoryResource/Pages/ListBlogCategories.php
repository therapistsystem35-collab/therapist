<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BlogCategoryResource\Pages;

use App\Filament\Admin\Resources\BlogCategoryResource;
use App\Http\Controllers\Spa\SpaController;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListBlogCategories extends ListRecords
{
    protected static string $resource = BlogCategoryResource::class;

    public function mount(): void
    {
        if (
            (bool) config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $this->redirect('/next/admin-dashboard/blog-categories', navigate: false);

            return;
        }

        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Create category')];
    }
}
