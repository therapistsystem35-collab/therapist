<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BlogPostResource\Concerns;

use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogContentRenderer;
use App\Domains\Blog\Services\BlogPostImageSyncService;
use App\Domains\Blog\Support\BlogArticleImporter;
use App\Domains\Blog\Support\BlogPostDefaults;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** Behaviour shared by the Create and Edit pages of a blog post. */
trait HandlesBlogPostForm
{
    protected function hasUnsavedDataChangesAlert(): bool
    {
        return true;
    }

    /** The Publish card owns every save/publish button. */
    protected function getFormActions(): array
    {
        return [];
    }

    public function replaceFeaturedImage(): void
    {
        $this->data['featured_replacing'] = true;
    }

    public function removeFeaturedImage(): void
    {
        $this->data['featured_existing'] = false;
        $this->data['featured_replacing'] = false;
        $this->data['featured_image'] = [];
        $this->data['featured_alt'] = '';
    }

    /**
     * @param  array<string,mixed>  $data
     * @return array<string,mixed>
     */
    protected function prepareBlogData(array $data): array
    {
        $record = method_exists($this, 'getRecord') ? $this->getRecord() : null;
        if (! config('blog.arabic_enabled')) {
            // The Language field is hidden, so new posts are English and existing posts keep their language.
            $data['locale'] = $record instanceof BlogPost ? $record->locale : 'en';
        }
        $data['author_id'] = $record instanceof BlogPost ? $record->author_id : (int) auth()->id();
        $data = BlogPostDefaults::apply($data, $record?->getKey(), $record?->published_at !== null);
        $data['robots'] = ! empty($data['hide_from_search']) ? 'noindex,follow' : 'index,follow';

        $file = self::uploadedFile($data['featured_image'] ?? null);
        if ($file !== null && trim((string) ($data['featured_alt'] ?? '')) === '') {
            throw ValidationException::withMessages(['data.featured_alt' => 'Add alt text for the featured image.']);
        }

        return $data;
    }

    protected function importArticleAction(): Action
    {
        return Action::make('importArticle')
            ->label('Import article')
            ->icon('heroicon-o-arrow-up-tray')
            ->color('gray')
            ->modalHeading('Import article')
            ->modalDescription('Paste Markdown with YAML front matter. This fills the form only; review it before saving.')
            ->modalSubmitActionLabel('Fill form')
            ->schema([
                Textarea::make('markdown')
                    ->label('Markdown with YAML front matter')
                    ->rows(18)
                    ->required()
                    ->extraInputAttributes(['class' => 'font-mono', 'dir' => 'ltr'])
                    ->helperText('Maximum 200 KB. Images are not imported.'),
            ])
            ->action(function (array $data): void {
                try {
                    $result = app(BlogArticleImporter::class)->parse((string) $data['markdown']);
                } catch (\InvalidArgumentException $exception) {
                    throw ValidationException::withMessages(['markdown' => $exception->getMessage()]);
                }

                foreach ($result['values'] as $key => $value) {
                    $this->data[$key] = $value;
                }
                if (array_key_exists('title', $result['values']) && blank($this->data['featured_alt'] ?? null)) {
                    $this->data['featured_alt'] = $result['values']['title'];
                }

                $labels = collect($result['filled'])->map(fn (string $field): string => match ($field) {
                    'blog_category_id' => 'category',
                    'locale' => 'language',
                    'summary' => 'quick answer',
                    'faqs' => 'FAQs',
                    default => str_replace('_', ' ', $field),
                })->implode(', ');

                Notification::make()->success()->title('Article added to the form')
                    ->body('Filled: '.($labels !== '' ? $labels : 'no supported fields').'. Nothing has been saved yet.')
                    ->send();
            });
    }

    /** @param  array<string,mixed>  $data */
    protected function syncBlogImages(BlogPost $post, array $data): void
    {
        $featured = self::uploadedFile($data['featured_image'] ?? null);

        app(BlogPostImageSyncService::class)->sync(
            $post,
            [
                'file' => $featured,
                'alt' => trim((string) ($data['featured_alt'] ?? '')),
                'remove' => $featured === null && empty($data['featured_existing']),
            ],
            collect($data['inline_images'] ?? [])->map(fn (array $item): array => [
                'id' => filled($item['id'] ?? null) ? (int) $item['id'] : null,
                'uuid' => filled($item['uuid'] ?? null) ? (string) $item['uuid'] : null,
                'file' => self::uploadedFile($item['file'] ?? null),
                'alt' => trim((string) ($item['alt'] ?? '')),
            ])->values()->all(),
        );
    }

    /** @return list<array<string,mixed>> */
    protected function inlineImageState(BlogPost $post): array
    {
        $renderer = app(BlogContentRenderer::class);

        return $post->images()->where('role', 'inline')->orderBy('id')->get()
            ->map(fn ($image): array => [
                'id' => $image->id, 'uuid' => $image->uuid, 'alt' => $image->alt,
                'preview' => $renderer->imageUrl($image->setRelation('post', $post), 'card'),
            ])->all();
    }

    protected static function uploadedFile(mixed $value): ?UploadedFile
    {
        if (is_array($value)) {
            $value = reset($value) ?: null;
        }

        return $value instanceof UploadedFile ? $value : null;
    }

    /** @return never */
    protected function failOnField(ValidationException $exception): void
    {
        $errors = [];
        foreach ($exception->errors() as $key => $messages) {
            $errors['data.'.$key] = $messages;
        }

        throw ValidationException::withMessages($errors);
    }
}
