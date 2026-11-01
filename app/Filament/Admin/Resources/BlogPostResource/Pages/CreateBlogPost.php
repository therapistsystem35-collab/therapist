<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BlogPostResource\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Actions\CreateBlogPostAction;
use App\Domains\Blog\Actions\PublishBlogPostAction;
use App\Domains\Blog\DTO\BlogPostData;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogTranslationService;
use App\Filament\Admin\Resources\BlogPostResource;
use App\Filament\Admin\Resources\BlogPostResource\Concerns\HandlesBlogPostForm;
use App\Http\Controllers\Spa\SpaController;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CreateBlogPost extends CreateRecord
{
    use HandlesBlogPostForm;

    protected static string $resource = BlogPostResource::class;

    protected static bool $canCreateAnother = false;

    protected bool $publishAfterCreate = false;

    public function mount(): void
    {
        if (
            (bool) config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $source = request()->integer('translation_of');
            $query = $source > 0 ? '?translation_of='.rawurlencode(EncryptedId::encode($source)) : '';
            $this->redirect('/next/admin-dashboard/blog-posts/create'.$query, navigate: false);

            return;
        }

        parent::mount();
    }

    public function getTitle(): string
    {
        return 'Write a post';
    }

    protected function getHeaderActions(): array
    {
        return [$this->importArticleAction()];
    }

    protected function afterFill(): void
    {
        $this->data['uuid'] = (string) Str::uuid();

        $sourceId = request()->integer('translation_of');
        if (config('blog.arabic_enabled') && $sourceId > 0 && ($source = BlogPost::query()->find($sourceId)) !== null) {
            $locale = BlogTranslationService::otherLocale($source->locale);
            $service = app(BlogTranslationService::class);
            if ($service->candidates($locale)->whereKey($sourceId)->exists()) {
                $this->data['locale'] = $locale;
                $this->data['translation_of'] = $sourceId;
                $this->data['translation_group_id'] = $service->groupFor($sourceId, $locale);
            }
        }
    }

    public function saveDraft(): void
    {
        $this->publishAfterCreate = false;
        $this->create();
    }

    public function publishPost(): void
    {
        $this->publishAfterCreate = true;
        $this->create();
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->prepareBlogData($data);
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return DB::transaction(function () use ($data): BlogPost {
                $post = app(CreateBlogPostAction::class)->execute(
                    BlogPostData::fromArray($data),
                    (int) auth()->id(),
                    filled($data['uuid'] ?? null) ? (string) $data['uuid'] : null,
                );
                $this->syncBlogImages($post, $data);

                return $this->publishAfterCreate
                    ? app(PublishBlogPostAction::class)->execute($post->refresh(), (int) auth()->id())
                    : $post;
            });
        } catch (ValidationException $exception) {
            $this->failOnField($exception);
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return $this->publishAfterCreate ? 'Post published' : 'Draft saved';
    }
}
