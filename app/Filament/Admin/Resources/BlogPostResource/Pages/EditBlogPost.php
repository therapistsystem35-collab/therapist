<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BlogPostResource\Pages;

use App\Domains\Blog\Actions\DeleteBlogPostAction;
use App\Domains\Blog\Actions\PublishBlogPostAction;
use App\Domains\Blog\Actions\UnpublishBlogPostAction;
use App\Domains\Blog\Actions\UpdateBlogPostAction;
use App\Domains\Blog\DTO\BlogPostData;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogPost;
use App\Filament\Admin\Resources\BlogPostResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

final class EditBlogPost extends EditRecord
{
    protected static string $resource = BlogPostResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(UpdateBlogPostAction::class)->execute($record, BlogPostData::fromArray($data), (int) auth()->id());
    }

    protected function getHeaderActions(): array
    {
        return [
            BlogPostResource::viewOnSiteAction(),
            Action::make('publish')->color('success')->icon('heroicon-o-globe-alt')->requiresConfirmation()
                ->modalDescription('Publish this post now? A featured image with alt text is required.')
                ->visible(fn (BlogPost $record): bool => $record->status === BlogPostStatus::Draft)
                ->action(function (BlogPost $record): void {
                    app(PublishBlogPostAction::class)->execute($record, (int) auth()->id());
                    $this->refreshFormData(['published_at']);
                    Notification::make()->success()->title('Post published')->send();
                }),
            Action::make('unpublish')->color('warning')->icon('heroicon-o-eye-slash')->requiresConfirmation()
                ->modalDescription('Return this post to draft? Its original publication date will be kept.')
                ->visible(fn (BlogPost $record): bool => $record->status === BlogPostStatus::Published)
                ->action(function (BlogPost $record): void {
                    app(UnpublishBlogPostAction::class)->execute($record, (int) auth()->id());
                    Notification::make()->success()->title('Post returned to draft')->send();
                }),
            Action::make('delete')->color('danger')->icon('heroicon-o-trash')->requiresConfirmation()
                ->modalHeading('Permanently delete post?')->modalDescription('This deletes the post and every image. It cannot be undone.')
                ->action(function (BlogPost $record): void {
                    app(DeleteBlogPostAction::class)->execute($record);
                    $this->redirect(BlogPostResource::getUrl());
                }),
        ];
    }
}
