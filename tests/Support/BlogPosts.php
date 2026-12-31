<?php

declare(strict_types=1);

use App\Domains\Blog\DTO\BlogPostData;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostTranslation;
use App\Domains\Blog\Services\BlogPostService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Str;

/*
| Blog posts for tests. A post holds what every language shares and one BlogPostTranslation per language;
| these helpers keep tests short by taking the flat attributes a post had before translations.
*/

/**
 * A post from the flat attributes tests wrote before posts had translations: the text keys (title, slug, body…) and
 * `locale` become its translation, the rest goes onto the post. A `translation_group_id` seen earlier in the test adds
 * this language to that post instead of making another one, as linked posts were translations of each other.
 *
 * @param  array<string, mixed>  $attributes
 */
function createBlogPost(array $attributes): BlogPost
{
    /** @var array<string, int> $groups */
    static $groups = [];

    $locale = (string) ($attributes['locale'] ?? 'en');
    $group = isset($attributes['translation_group_id']) ? (string) $attributes['translation_group_id'] : null;
    $text = array_intersect_key($attributes, array_flip(BlogPostTranslation::TEXT_FIELDS));
    $shared = array_diff_key($attributes, array_flip([...BlogPostTranslation::TEXT_FIELDS, 'locale', 'translation_group_id', 'reading_time_minutes']));

    $post = $group !== null && isset($groups[$group]) ? BlogPost::query()->withTrashed()->find($groups[$group]) : null;
    if ($post === null) {
        $post = BlogPost::query()->create($shared + ['uuid' => (string) Str::uuid()]);
    } elseif (array_diff_key($shared, ['uuid' => true]) !== []) {
        // The post keeps its own uuid (its pictures' folder); the other shared fields follow the latest call.
        $post->forceFill(array_diff_key($shared, ['uuid' => true]))->save();
    }
    $post->translations()->create($text + ['locale' => $locale, 'excerpt' => '', 'tldr' => '', 'body' => '']);
    if ($group !== null) {
        $groups[$group] = (int) $post->id;
    }

    return $post->load('translations')->localize($locale);
}

/**
 * Changes a post's text in one language (what `$post->update(['title' => …])` did before translations).
 *
 * @param  array<string, mixed>  $text
 */
function updateBlogText(BlogPost $post, array $text, ?string $locale = null): BlogPost
{
    $post->loadMissing('translations');
    $translation = $post->translationIn($locale ?? $post->locale);
    $translation?->forceFill($text)->save();

    return $post->load('translations');
}

/**
 * The post data the tests save: flat text keys (title, slug, body…) and `locale` become that language's translation;
 * `translations` sets several languages at once.
 */
function blogTestData(User $author, array $overrides = []): BlogPostData
{
    $summary = 'This practical quick answer gives clinicians a clear overview of the topic, explains the essential decision points, highlights safe next steps, and provides enough context to act confidently while encouraging appropriate professional review whenever symptoms, risks, or individual circumstances require closer assessment and personalized care.';
    $textKeys = ['title', 'slug', 'excerpt', 'tldr', 'body', 'faqs', 'meta_title', 'meta_description', 'primary_keyword'];
    $locale = (string) ($overrides['locale'] ?? 'en');
    $text = array_merge([
        'title' => 'Safe rehabilitation guide', 'slug' => 'safe-rehabilitation-guide',
        'excerpt' => 'A concise rehabilitation guide.', 'tldr' => $summary, 'body' => '# Start safely',
        'faqs' => [['question' => 'Where should I begin?', 'answer' => 'Begin with an assessment.']],
        'meta_title' => null, 'meta_description' => null,
    ], array_intersect_key($overrides, array_flip($textKeys)));
    $shared = array_diff_key($overrides, array_flip([...$textKeys, 'locale', 'translations']));

    return BlogPostData::fromArray(array_merge([
        'blog_category_id' => null, 'author_id' => $author->id,
        'reviewer_name' => null, 'reviewer_credentials' => null, 'robots' => 'index,follow',
        'translations' => $overrides['translations'] ?? [$locale => $text],
    ], $shared));
}

function blogTestPost(User $admin, array $overrides = []): BlogPost
{
    if (! array_key_exists('blog_category_id', $overrides)) {
        $category = BlogCategory::query()->firstOrCreate(
            ['slug' => 'test-category'],
            ['name_en' => 'Test category', 'name_ar' => 'فئة اختبار', 'is_active' => true],
        );
        $overrides['blog_category_id'] = $category->id;
    }

    return app(BlogPostService::class)->create(blogTestData($admin, $overrides), $admin->id);
}
