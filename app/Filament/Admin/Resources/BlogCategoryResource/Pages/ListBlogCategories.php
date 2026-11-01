<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BlogCategoryResource\Pages;

use App\Filament\Admin\Resources\BlogCategoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListBlogCategories extends ListRecords
{
    protected static string $resource = BlogCategoryResource::class;

    public function mount(): void
    {

        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Create category')];
    }
}
