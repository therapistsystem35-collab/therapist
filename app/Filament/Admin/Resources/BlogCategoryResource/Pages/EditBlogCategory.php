<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BlogCategoryResource\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Actions\DeleteBlogCategoryAction;
use App\Domains\Blog\Actions\UpdateBlogCategoryAction;
use App\Domains\Blog\Models\BlogCategory;
use App\Filament\Admin\Resources\BlogCategoryResource;
use App\Http\Controllers\Spa\SpaController;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class EditBlogCategory extends EditRecord
{
    protected static string $resource = BlogCategoryResource::class;

    public function mount(int|string $record): void
    {
        if (
            (bool) config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $id = $record instanceof BlogCategory ? (int) $record->getKey() : (int) $record;
            $this->redirect('/next/admin-dashboard/blog-categories/'.rawurlencode(EncryptedId::encode($id)).'/edit', navigate: false);

            return;
        }

        parent::mount($record);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(UpdateBlogCategoryAction::class)->execute($record, $data);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('delete')->color('danger')->icon('heroicon-o-trash')->requiresConfirmation()
                ->modalHeading('Permanently delete category?')
                ->modalDescription(fn (BlogCategory $record): string => $record->posts()->exists()
                    ? sprintf('This category is used by %d %s, so it cannot be deleted.', $record->posts()->count(), $record->posts()->count() === 1 ? 'post' : 'posts')
                    : 'This cannot be undone.')
                ->action(function (BlogCategory $record): void {
                    try {
                        app(DeleteBlogCategoryAction::class)->execute($record);
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title('Category not deleted')
                            ->body((string) collect($exception->errors())->flatten()->first())->send();

                        return;
                    }
                    $this->redirect(BlogCategoryResource::getUrl());
                }),
        ];
    }
}
