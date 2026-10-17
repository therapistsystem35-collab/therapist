<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BlogCategoryResource\Pages;

use App\Domains\Blog\Actions\DeleteBlogCategoryAction;
use App\Domains\Blog\Actions\UpdateBlogCategoryAction;
use App\Domains\Blog\Models\BlogCategory;
use App\Filament\Admin\Resources\BlogCategoryResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

final class EditBlogCategory extends EditRecord
{
    protected static string $resource = BlogCategoryResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(UpdateBlogCategoryAction::class)->execute($record, $data);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('delete')->color('danger')->icon('heroicon-o-trash')->requiresConfirmation()
                ->modalHeading('Permanently delete category?')->modalDescription('Categories with posts cannot be deleted. This cannot be undone.')
                ->action(function (BlogCategory $record): void {
                    app(DeleteBlogCategoryAction::class)->execute($record);
                    $this->redirect(BlogCategoryResource::getUrl());
                }),
        ];
    }
}
