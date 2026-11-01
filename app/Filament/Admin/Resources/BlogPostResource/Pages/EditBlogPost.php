<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BlogPostResource\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Actions\PublishBlogPostAction;
use App\Domains\Blog\Actions\UnpublishBlogPostAction;
use App\Domains\Blog\Actions\UpdateBlogPostAction;
use App\Domains\Blog\DTO\BlogPostData;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogTranslationService;
use App\Filament\Admin\Resources\BlogPostResource;
use App\Filament\Admin\Resources\BlogPostResource\Concerns\HandlesBlogPostForm;
use App\Http\Controllers\Spa\SpaController;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EditBlogPost extends EditRecord
{
    use HandlesBlogPostForm;

    protected static string $resource = BlogPostResource::class;

    public function mount(int|string $record): void
    {
        if (
            (bool) config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $id = $record instanceof BlogPost ? (int) $record->getKey() : (int) $record;
            $this->redirect('/next/admin-dashboard/blog-posts/'.rawurlencode(EncryptedId::encode($id)).'/edit', navigate: false);

            return;
        }

        parent::mount($record);
    }

    public function getTitle(): string
    {
        return 'Edit post';
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var BlogPost $post */
        $post = $this->getRecord();
        $featured = $post->featuredImage()->first();
        $counterpart = app(BlogTranslationService::class)->counterpart($post);

        $data['featured_existing'] = $featured !== null;
        $data['featured_replacing'] = false;
        $data['featured_alt'] = $featured?->alt ?? '';
        $data['featured_alt_touched'] = true;
        $data['featured_image'] = [];
        $data['inline_images'] = $this->inlineImageState($post);
        $data['slug_touched'] = true;
        $data['hide_from_search'] = $post->robots === 'noindex,follow';
        $data['translation_of'] = $counterpart?->getKey();

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->prepareBlogData($data);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return DB::transaction(function () use ($record, $data): BlogPost {
                $post = app(UpdateBlogPostAction::class)->execute($record, BlogPostData::fromArray($data), (int) auth()->id());
                $this->syncBlogImages($post, $data);

                return $post;
            });
        } catch (ValidationException $exception) {
            $this->failOnField($exception);
        }
    }

    protected function afterSave(): void
    {
        $this->fillForm();
    }

    public function saveDraft(): void
    {
        $this->save();
    }

    public function publishPost(): void
    {
        $this->save(shouldRedirect: false, shouldSendSavedNotification: false);

        try {
            app(PublishBlogPostAction::class)->execute($this->getRecord()->refresh(), (int) auth()->id());
        } catch (ValidationException $exception) {
            $this->failOnField($exception);
        }

        $this->fillForm();
        Notification::make()->success()->title('Post published')->send();
    }

    public function unpublishPost(): void
    {
        app(UnpublishBlogPostAction::class)->execute($this->getRecord(), (int) auth()->id());
        $this->fillForm();
        Notification::make()->success()->title('Post returned to draft')->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->importArticleAction(),
            BlogPostResource::viewOnSiteAction(),
            BlogPostResource::previewAction(),
            Action::make('createTranslation')
                ->label(fn (BlogPost $record): string => $record->locale === 'en' ? 'Create Arabic version' : 'Create English version')
                ->icon('heroicon-o-language')->color('gray')
                ->visible(fn (BlogPost $record): bool => config('blog.arabic_enabled') && app(BlogTranslationService::class)->counterpart($record) === null)
                ->url(fn (BlogPost $record): string => BlogPostResource::getUrl('create', ['translation_of' => $record->getKey()])),
        ];
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return $this->getRecord()->status === BlogPostStatus::Published ? 'Post updated' : 'Draft saved';
    }
}
