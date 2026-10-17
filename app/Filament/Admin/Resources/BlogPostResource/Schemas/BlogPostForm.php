<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BlogPostResource\Schemas;

use App\Domains\Blog\Actions\CreateBlogCategoryAction;
use App\Domains\Blog\Actions\DeleteBlogPostAction;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogImageService;
use App\Domains\Blog\Services\BlogTranslationService;
use App\Domains\Blog\Support\BlogPublishChecklist;
use App\Domains\Blog\Support\BlogSlug;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Content stays in one reading column. Only the Publish card moves into a desktop sidebar.
 */
final class BlogPostForm
{
    /** The toolbar every post gets. No "attachFiles": images may only come from the Images cards. */
    public const array TOOLBAR = [
        ['bold', 'italic', 'link'],
        ['heading'],
        ['blockquote', 'codeBlock', 'bulletList', 'orderedList'],
        ['table'],
        ['undo', 'redo'],
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Group::make([
                Hidden::make('uuid')->dehydrated(),
                Hidden::make('slug_touched')->default(false)->dehydrated(false),
                Hidden::make('featured_alt_touched')->default(false)->dehydrated(false),
                Hidden::make('translation_group_id')->default(fn (): string => (string) Str::uuid()),
                Hidden::make('featured_existing')->default(false)->dehydrated(),
                Hidden::make('featured_replacing')->default(false)->dehydrated(false),
                Group::make([self::publishCard()])->extraAttributes(['class' => 'blog-form__publish']),
                Group::make([
                    self::titleField(),
                    self::featuredImageCard(),
                    self::bodySection(),
                    self::categorySection(),
                    self::moreOptions(),
                    self::dangerZone(),
                ])
                    ->extraAttributes(['class' => 'blog-form__main']),
            ])->extraAttributes(['class' => 'blog-form']),
        ]);
    }

    private static function publishCard(): Section
    {
        return Section::make('Publish')->icon('heroicon-o-paper-airplane')->schema([
            View::make('filament.admin.blog.publish-card')->viewData(fn (?BlogPost $record): array => [
                'record' => $record,
                'items' => collect(BlogPublishChecklist::items())
                    ->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])->values()->all(),
            ]),
        ]);
    }

    private static function titleField(): TextInput
    {
        return TextInput::make('title')->label('Title')->required()->maxLength(255)
            ->extraAttributes(['class' => 'blog-title-input'])
            ->live(onBlur: true)
            ->extraInputAttributes(self::dir())
            ->afterStateUpdated(function (?string $state, Get $get, Set $set, ?BlogPost $record): void {
                if (! $get('slug_touched') && $record?->published_at === null) {
                    $set('slug', BlogSlug::unique(BlogSlug::fromTitle((string) $state, (string) ($get('locale') ?: 'en')), $record?->getKey()));
                }
                if (! $get('featured_alt_touched')) {
                    $set('featured_alt', trim((string) $state));
                }
            });
    }

    private static function slugField(): TextInput
    {
        return TextInput::make('slug')->maxLength(200)->alphaDash()
            ->unique(ignoreRecord: true)
            ->live(onBlur: true)
            ->readOnly(fn (?BlogPost $record): bool => $record?->published_at !== null)
            ->prefixIcon(fn (?BlogPost $record): ?string => $record?->published_at !== null ? 'heroicon-o-lock-closed' : null)
            ->extraInputAttributes(['dir' => 'ltr'])
            ->afterStateUpdated(function (?string $state, Set $set): void {
                $set('slug', Str::slug((string) $state));
                $set('slug_touched', true);
            })
            ->helperText(function (Get $get, ?BlogPost $record): HtmlString {
                $url = self::publicUrlPreview((string) $get('locale'), (string) $get('slug'));

                return new HtmlString(
                    '<span class="blog-url-preview" dir="ltr">'.e($url).'</span>'
                    .'<br>Permanent after the post has been published.',
                );
            });
    }

    private static function summaryFields(): array
    {
        return [
            Textarea::make('excerpt')->rows(3)->columnSpanFull()
                ->extraInputAttributes(self::dir())
                ->helperText('Optional. If empty, the first plain-text sentences of the body are used (up to 160 characters).')
                ->belowContent(self::counter('data.excerpt', 'characters', 120, 160)),
            Textarea::make('summary')->label('Quick answer')->rows(4)->columnSpanFull()
                ->extraInputAttributes(self::dir())
                ->helperText('Optional. When used, aim for 40 to 60 words; the counter is a warning only.')
                ->belowContent(self::counter('data.summary', 'words', 40, 60)),
        ];
    }

    private static function bodySection(): Section
    {
        return Section::make('Body')->description('Write in Markdown. Add pictures from the Inline images card.')->schema([
            MarkdownEditor::make('body')->hiddenLabel()->required()->columnSpanFull()
                ->toolbarButtons(self::TOOLBAR)
                ->minHeight('480px')
                ->saveUploadedFileAttachmentsUsing(static function (): never {
                    throw new \LogicException('File attachments are disabled; use the Inline images card.');
                })
                ->extraAttributes(['class' => 'blog-body-editor'] + self::dir())
                ->helperText('Markdown only. Raw HTML and unsafe links are removed when the post is shown.'),
        ]);
    }

    private static function faqField(): Repeater
    {
        return Repeater::make('faqs')->label('FAQ')->schema([
            TextInput::make('question')->required()->maxLength(255)->extraInputAttributes(self::dir()),
            Textarea::make('answer')->required()->rows(3)->extraInputAttributes(self::dir()),
        ])->addActionLabel('Add a question')->defaultItems(0)->columnSpanFull();
    }

    private static function categorySection(): Section
    {
        return Section::make('Category')->schema([
            ToggleButtons::make('blog_category_id')->hiddenLabel()->required()->inline()
                ->options(fn (?BlogPost $record): array => BlogCategory::query()
                    ->where(fn (Builder $query) => $query->where('is_active', true)
                        ->when($record?->blog_category_id, fn (Builder $q, int $id) => $q->orWhere('id', $id)))
                    ->orderBy('sort_order')->orderBy('name_en')->pluck('name_en', 'id')->all()),
            Actions::make([
                Action::make('newCategory')->label('+ New category')->color('gray')->outlined()
                    ->modalHeading('New category')->modalSubmitActionLabel('Create category')
                    ->schema([
                        TextInput::make('name_en')->label('Name (English)')->required()->maxLength(120)
                            ->autofocus(),
                        TextInput::make('name_ar')->label('Name (Arabic)')->required()->maxLength(120)->extraInputAttributes(['dir' => 'rtl']),
                    ])
                    ->action(function (array $data, $livewire): void {
                        $category = app(CreateBlogCategoryAction::class)->execute([
                            ...$data, 'slug' => Str::slug($data['name_en']), 'is_active' => true, 'sort_order' => 0,
                        ]);
                        $livewire->data['blog_category_id'] = $category->getKey();
                        Notification::make()->success()->title('Category created')->send();
                    }),
            ]),
        ])->extraAttributes(['class' => 'blog-category-chips']);
    }

    private static function moreOptions(): Section
    {
        return Section::make(fn (Get $get): string => 'More options · '.self::filledOptions($get).' filled')
            ->description('Optional publishing, translation, search, image and review details.')
            ->collapsible()->collapsed()
            ->schema([
                self::slugField(),
                Select::make('locale')->label('Language')->options(['en' => 'English', 'ar' => 'Arabic'])
                    ->visible(fn (): bool => (bool) config('blog.arabic_enabled'))
                    ->default('en')->required()->native(false)->live()
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set, ?BlogPost $record): void {
                        $service = app(BlogTranslationService::class);
                        if ($record !== null && $service->counterpart($record) !== null) {
                            return;
                        }
                        $linked = filled($get('translation_of')) ? (int) $get('translation_of') : null;
                        if ($linked !== null && $service->candidates((string) $state)->whereKey($linked)->exists()) {
                            return;
                        }
                        $set('translation_of', null);
                        $set('translation_group_id', $record?->translation_group_id ?? (string) Str::uuid());
                    }),
                Select::make('translation_of')->label('Translation of')->searchable()->native(false)
                    ->visible(fn (): bool => (bool) config('blog.arabic_enabled'))
                    ->dehydrated(false)
                    ->options(fn (Get $get, ?BlogPost $record): array => self::translationOptions((string) ($get('locale') ?: 'en'), $record))
                    ->getSearchResultsUsing(fn (string $search, Get $get, ?BlogPost $record): array => self::translationOptions((string) ($get('locale') ?: 'en'), $record, $search))
                    ->getOptionLabelUsing(fn ($value): ?string => BlogPost::query()->whereKey($value)->value('title'))
                    ->disabled(fn (?BlogPost $record): bool => $record !== null && app(BlogTranslationService::class)->counterpart($record) !== null)
                    ->placeholder('Not a translation')
                    ->helperText(fn (Get $get): string => 'Pick the '.(($get('locale') ?: 'en') === 'ar' ? 'English' : 'Arabic').' post this one translates. Only posts that do not have a translation yet are listed. Leave empty for a new article.')
                    ->afterStateUpdated(function ($state, Get $get, Set $set): void {
                        $set('translation_group_id', app(BlogTranslationService::class)
                            ->groupFor(filled($state) ? (int) $state : null, (string) ($get('locale') ?: 'en')));
                    }),
                ...self::summaryFields(),
                self::faqField(),
                self::inlineImagesCard(),
                self::seoCard(),
                TextInput::make('reviewer_name')->label('Medical reviewer')->maxLength(255),
                TextInput::make('reviewer_credentials')->label('Reviewer credentials')->maxLength(255),
            ])->columns(1);
    }

    private static function filledOptions(Get $get): int
    {
        $fields = ['slug', 'locale', 'translation_of', 'excerpt', 'summary', 'faqs', 'inline_images', 'meta_title', 'meta_description', 'hide_from_search', 'reviewer_name', 'reviewer_credentials'];

        return collect($fields)->filter(fn (string $field): bool => filled($get($field)))->count();
    }

    /** @return array<int|string,string> */
    private static function translationOptions(string $locale, ?BlogPost $record, ?string $search = null): array
    {
        return app(BlogTranslationService::class)->candidates($locale, $record)
            ->when(filled($search), fn (Builder $query) => $query->where('title', 'ilike', '%'.addcslashes((string) $search, '%_\\').'%'))
            ->limit(50)->pluck('title', 'id')->all();
    }

    private static function featuredImageCard(): Section
    {
        return Section::make('Cover image')->description('Shown at the top of the article, on the blog card and when the page is shared.')->schema([
            View::make('filament.admin.blog.featured-existing')->viewData(fn (?BlogPost $record): array => [
                'url' => $record?->featuredImage ? app(\App\Domains\Blog\Services\BlogContentRenderer::class)->imageUrl($record->featuredImage, 'card') : null,
            ])->visible(fn (Get $get): bool => (bool) $get('featured_existing') && ! $get('featured_replacing')),
            FileUpload::make('featured_image')->label('Image')->hiddenLabel()
                ->image()->storeFiles(false)->maxFiles(1)
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                ->maxSize((int) (BlogImageService::MAX_BYTES / 1024))
                ->imagePreviewHeight('180')->panelAspectRatio('16:9')->panelLayout('integrated')
                ->helperText('JPEG, PNG or WebP. Up to 8 MB and 6000 pixels on the longest side. Best at 16:9 (for example 1600 × 900).')
                ->visible(fn (Get $get): bool => ! $get('featured_existing') || (bool) $get('featured_replacing')),
            TextInput::make('featured_alt')->label('Alt text')->maxLength(BlogImageService::MAX_ALT)
                ->live(onBlur: true)
                ->afterStateUpdated(fn (Set $set) => $set('featured_alt_touched', true))
                ->extraInputAttributes(self::dir())
                ->helperText('Describe the picture for readers who cannot see it. Required to publish.')
                ->belowContent(self::counter('data.featured_alt', 'characters', null, BlogImageService::MAX_ALT)),
        ]);
    }

    private static function inlineImagesCard(): Section
    {
        return Section::make('Inline images')->description('Pictures used inside the article. Copy the Markdown and paste it into the body.')
            ->collapsible()
            ->collapsed(fn (?BlogPost $record): bool => $record === null || ! $record->images()->where('role', 'inline')->exists())
            ->schema([
                Repeater::make('inline_images')->hiddenLabel()
                    ->schema([
                        Hidden::make('id')->dehydrated(),
                        Hidden::make('uuid')->default(fn (): string => (string) Str::uuid())->dehydrated(),
                        Hidden::make('preview')->dehydrated(false),
                        View::make('filament.admin.blog.inline-thumb'),
                        FileUpload::make('file')->label('Image')->image()->storeFiles(false)->maxFiles(1)
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->maxSize((int) (BlogImageService::MAX_BYTES / 1024))
                            ->helperText('JPEG, PNG or WebP, up to 8 MB.')
                            ->visible(fn (Get $get): bool => ! filled($get('id'))),
                        TextInput::make('alt')->label('Alt text')->required()->maxLength(BlogImageService::MAX_ALT)
                            ->extraInputAttributes(self::dir()),
                        View::make('filament.admin.blog.copy-markdown'),
                    ])
                    ->addActionLabel('Add an inline image')->defaultItems(0)->reorderable(false)->itemLabel(null)
                    ->deleteAction(fn (Action $action) => $action
                        ->requiresConfirmation()
                        ->modalHeading('Delete this image?')
                        ->modalDescription(function (array $arguments, $livewire): string {
                            $item = $livewire->data['inline_images'][$arguments['item']] ?? [];
                            $uuid = (string) ($item['uuid'] ?? '');
                            $referenced = $uuid !== '' && str_contains((string) ($livewire->data['body'] ?? ''), $uuid);

                            return ($referenced ? 'Warning: this image is still used in the post body. ' : '')
                                .'It is removed when you save the post, and its files are deleted. This cannot be undone.';
                        })),
            ]);
    }

    private static function seoCard(): Section
    {
        return Section::make('SEO')->description('How the post looks in search results. Leave blank to use the title and excerpt.')->schema([
            TextInput::make('meta_title')->label('Meta title')->maxLength(60)
                ->extraInputAttributes(self::dir() + ['x-bind:placeholder' => "\$wire.data.title || 'Uses the post title'"])
                ->belowContent(self::counter('data.meta_title', 'characters', null, 60)),
            Textarea::make('meta_description')->label('Meta description')->maxLength(320)->rows(3)
                ->extraInputAttributes(self::dir() + ['x-bind:placeholder' => "\$wire.data.excerpt || 'Uses the post excerpt'"])
                ->belowContent(self::counter('data.meta_description', 'characters', null, 155)),
            View::make('filament.admin.blog.seo-preview')->viewData(fn (): array => [
                'host' => self::publicHost(),
            ]),
            Toggle::make('hide_from_search')->label('Hide from search engines')
                ->helperText('Adds a "noindex" tag so search engines will not list this post. Visitors with the link can still read it.'),
        ]);
    }

    private static function dangerZone(): Section
    {
        return Section::make('Danger zone')->extraAttributes(['class' => 'blog-danger-zone'])
            ->visible(fn (?BlogPost $record): bool => $record !== null)
            ->schema([
                Actions::make([
                    Action::make('delete')->label('Delete this post')->color('danger')->icon('heroicon-o-trash')->outlined()
                        ->requiresConfirmation()
                        ->modalHeading('Permanently delete post?')
                        ->modalDescription('This deletes the post and every image. It cannot be undone.')
                        ->action(function ($livewire): void {
                            app(DeleteBlogPostAction::class)->execute($livewire->getRecord());
                            Notification::make()->success()->title('Post deleted')->send();
                            $livewire->redirect(\App\Filament\Admin\Resources\BlogPostResource::getUrl());
                        }),
                ]),
            ]);
    }

    public static function publicHost(): string
    {
        return (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'theralink.cloud');
    }

    public static function publicUrlPreview(string $locale, string $slug): string
    {
        return self::publicHost().'/'.($locale ?: 'en').'/blog/'.($slug !== '' ? $slug : 'your-slug');
    }

    /** @return array<string,mixed> */
    private static function dir(): array
    {
        return ['x-bind:dir' => "\$wire.data.locale === 'ar' ? 'rtl' : 'ltr'"];
    }

    private static function counter(string $path, string $unit, ?int $min, ?int $max): View
    {
        return View::make('filament.admin.blog.counter')->viewData([
            'path' => $path, 'unit' => $unit, 'min' => $min, 'max' => $max,
        ]);
    }

    public static function statusLabel(?BlogPost $record): string
    {
        return $record?->status === BlogPostStatus::Published ? 'Published' : 'Draft';
    }
}
