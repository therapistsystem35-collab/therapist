<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BlogPostResource\Pages;

use App\Filament\Admin\Resources\BlogPostResource;
use App\Http\Controllers\Spa\SpaController;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListBlogPosts extends ListRecords
{
    protected static string $resource = BlogPostResource::class;

    public function mount(): void
    {
        if (
            (bool) config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $this->redirect('/next/admin-dashboard/blog-posts', navigate: false);

            return;
        }

        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('viewBlog')
                ->label('View blog')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn (): string => route('blog.index', ['locale' => 'en']))
                ->openUrlInNewTab(),
            CreateAction::make()->label('Write a post'),
        ];
    }
}
