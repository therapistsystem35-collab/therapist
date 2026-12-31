<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Blog;

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogAuthor;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogImageService;
use App\Domains\Blog\Support\BlogLocale;
use App\Domains\Blog\Support\BlogPublishChecklist;
use App\Http\Data\Shared\KeyLabelData;
use App\Http\Data\Shared\NamedOptionData;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The post editor's pickers, publish checklist and field limits. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BlogPostFormOptionsData extends Data
{
    /**
     * @param  list<BlogCategoryOptionData>  $categories
     * @param  list<NamedOptionData>  $authors
     * @param  list<BlogRelatedOptionData>  $relatedPosts
     * @param  list<string>  $blogLocales  the languages the public blog is shown in (BlogLocale::enabled())
     * @param  list<KeyLabelData>  $checklist
     * @param  array<string, array<string, int>>  $limits  {min?, max?, max_length?} per field
     */
    public function __construct(
        public bool $arabicEnabled,
        public array $blogLocales,
        public array $categories,
        public array $authors,
        public array $relatedPosts,
        public array $checklist,
        public string $host,
        public array $limits,
        /** The media URL with POST_UUID and IMAGE_UUID to fill in. */
        public string $mediaTemplate,
    ) {}

    /**
     * @param  Collection<int, BlogCategory>  $categories
     * @param  Collection<int, BlogAuthor>  $authors
     * @param  Collection<int, BlogPost>  $relatedPosts
     */
    public static function forPickers(Collection $categories, Collection $authors, Collection $relatedPosts): self
    {
        return new self(
            arabicEnabled: (bool) config('blog.arabic_enabled'),
            blogLocales: BlogLocale::enabled(),
            categories: $categories->map(static fn (BlogCategory $category): BlogCategoryOptionData => new BlogCategoryOptionData(
                id: EncryptedId::encode((int) $category->id),
                name: (string) $category->name_en,
                slug: (string) $category->slug,
            ))->values()->all(),
            authors: $authors->map(static fn (BlogAuthor $author): NamedOptionData => new NamedOptionData(EncryptedId::encode((int) $author->id), $author->displayName()))->values()->all(),
            relatedPosts: $relatedPosts->map(static function (BlogPost $post): BlogRelatedOptionData {
                $public = $post->status === BlogPostStatus::Published && $post->published_at !== null;
                $urls = [];
                foreach (BlogLocale::CONTENT as $locale) {
                    $slug = $post->bestTranslation($locale)?->slug;
                    if ($public && filled($slug)) {
                        $urls[$locale] = route('blog.show', ['locale' => $locale, 'slug' => $slug]);
                    }
                }

                return new BlogRelatedOptionData(
                    id: EncryptedId::encode((int) $post->id),
                    name: (string) $post->localize('en')->title,
                    url: $urls['en'] ?? null,
                    urls: $urls,
                );
            })->values()->all(),
            checklist: collect(BlogPublishChecklist::items())->map(static fn (string $label, string $key): KeyLabelData => new KeyLabelData($key, $label))->values()->all(),
            host: (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'theralink.cloud'),
            limits: [
                'excerpt' => ['min' => 120, 'max' => 160],
                'tldr' => ['min' => BlogPublishChecklist::TLDR_MIN_WORDS, 'max' => BlogPublishChecklist::TLDR_MAX_WORDS],
                'alt' => ['max' => BlogImageService::MAX_ALT],
                'caption' => ['max' => 255],
                'related' => ['max' => 6],
                'meta_title' => ['max' => 60],
                'meta_description' => ['max' => 155, 'max_length' => 320],
            ],
            mediaTemplate: route('blog.media', ['postUuid' => 'POST_UUID', 'imageUuid' => 'IMAGE_UUID', 'variant' => 'hero']),
        );
    }

    /**
     * The option id an options list carries for `$id` (EncryptedId is not deterministic, so the form must reuse it).
     *
     * @param  list<BlogCategoryOptionData|NamedOptionData|BlogRelatedOptionData>  $options
     */
    public static function optionKey(array $options, int|string|null $id): ?string
    {
        if ($id === null) {
            return null;
        }

        foreach ($options as $option) {
            if (EncryptedId::tryDecode($option->id) === (int) $id) {
                return $option->id;
            }
        }

        return null;
    }
}
