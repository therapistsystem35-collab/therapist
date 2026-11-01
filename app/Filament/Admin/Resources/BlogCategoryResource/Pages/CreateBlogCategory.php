<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BlogCategoryResource\Pages;

use App\Domains\Blog\Actions\CreateBlogCategoryAction;
use App\Filament\Admin\Resources\BlogCategoryResource;
use App\Http\Controllers\Spa\SpaController;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class CreateBlogCategory extends CreateRecord
{
    protected static string $resource = BlogCategoryResource::class;

    protected static bool $canCreateAnother = false;

    public function mount(): void
    {
        if (
            (bool) config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $this->redirect('/next/admin-dashboard/blog-categories/create', navigate: false);

            return;
        }

        parent::mount();
    }

    protected function handleRecordCreation(array $data): Model
    {
        $data['slug'] = Str::slug((string) $data['name_en']);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        return app(CreateBlogCategoryAction::class)->execute($data);
    }
}
