<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPostImage;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;

require_once dirname(__DIR__, 2).'/Support/BlogPosts.php';

/*
|--------------------------------------------------------------------------
| Blog SEO HTML (R3, Track C)
|--------------------------------------------------------------------------
|
| The blog index, one category and one article, in en and ar, return 200 with
| the same <head> facts and <h1> as the S0 fixtures in tests/Fixtures/seo/blog,
| and their known body sentence is in the raw HTML before any JavaScript runs.
|
| Strict since Track C. The pages are React (SitePage), real HTML only from the
| Node renderer, so the check is in the `renderer` group (CI's renderer-contract job).
|
*/

require_once dirname(__DIR__, 2).'/Support/SeoFacts.php';

/**
 * Fixed clock, ids and copy, so the recorded URLs and image links never move.
 */
function blogSeoSeed(): void
{
    $author = User::factory()->create(['first_name' => 'Maya', 'last_name' => 'Haddad']);
    $category = BlogCategory::query()->create([
        'slug' => 'patient-care', 'name_en' => 'Patient care', 'name_ar' => 'رعاية المرضى',
        'is_active' => true, 'sort_order' => 1,
    ]);

    $posts = [
        'en' => [
            'uuid' => '6f1c2a3e-4b5d-4c6e-8f70-1a2b3c4d5e01',
            'image' => '6f1c2a3e-4b5d-4c6e-8f70-1a2b3c4d5e02',
            'title' => 'Returning to running after a knee injury',
            'slug' => 'returning-to-running-after-a-knee-injury',
            'excerpt' => 'A staged plan that helps runners rebuild load safely after a knee injury, with clear checkpoints at each step.',
            'body' => "## Start with walking\n\nBuild a steady walking base before any running, so the knee tolerates daily load without swelling.\n\n## Add short intervals\n\nAlternate one minute of easy running with two minutes of walking, three times a week.\n\n## Progress by symptoms\n\nIncrease the running time only when the knee stays calm the next morning.",
        ],
        'ar' => [
            'uuid' => '6f1c2a3e-4b5d-4c6e-8f70-1a2b3c4d5e03',
            'image' => '6f1c2a3e-4b5d-4c6e-8f70-1a2b3c4d5e04',
            'title' => 'العودة إلى الركض بعد إصابة الركبة',
            'slug' => 'al-awda-ila-al-rakd',
            'excerpt' => 'خطة متدرجة تساعد العدّائين على استعادة الحمل بأمان بعد إصابة الركبة، مع نقاط تحقق واضحة في كل مرحلة.',
            'body' => "## ابدأ بالمشي\n\nابنِ قاعدة ثابتة من المشي قبل أي ركض، حتى تتحمّل الركبة الحمل اليومي من دون تورّم.\n\n## أضف فترات قصيرة\n\nبدّل بين دقيقة من الركض الخفيف ودقيقتين من المشي، ثلاث مرات في الأسبوع.\n\n## تقدّم حسب الأعراض\n\nزِد وقت الركض فقط عندما تبقى الركبة هادئة في الصباح التالي.",
        ],
    ];

    foreach ($posts as $locale => $post) {
        $model = createBlogPost([
            'uuid' => $post['uuid'],
            'translation_group_id' => '6f1c2a3e-4b5d-4c6e-8f70-1a2b3c4d5e00',
            'locale' => $locale,
            'blog_category_id' => $category->id,
            'author_id' => $author->id,
            'title' => $post['title'],
            'slug' => $post['slug'],
            'excerpt' => $post['excerpt'],
            'tldr' => $post['excerpt'],
            'body' => $post['body'],
            'faqs' => [],
            'status' => BlogPostStatus::Published,
            'published_at' => now()->subDay(),
            'robots' => 'index,follow',
            'created_by' => $author->id,
            'updated_by' => $author->id,
        ]);

        // The Arabic text is a translation of the English post, which already has the shared cover.
        if ($model->featuredImage()->exists()) {
            continue;
        }

        BlogPostImage::query()->create([
            'uuid' => $post['image'],
            'blog_post_id' => $model->id,
            'role' => BlogImageRole::Featured,
            'storage_prefix' => 'blog/'.$post['uuid'].'/featured',
            'width' => 1800,
            'height' => 1200,
            'alt' => 'Physiotherapist guiding a runner',
            'byte_size' => 12345,
        ]);
    }
}

beforeEach(function (): void {
    Cache::flush();
    pinFixtureAppUrl();
    config(['blog.arabic_enabled' => true]);
    $this->travelTo('2026-10-15 09:00:00');
    blogSeoSeed();
});

dataset('blog pages', [
    'en index' => ['en', 'index', '/en/blog'],
    'en category' => ['en', 'category', '/en/blog/category/patient-care'],
    'en article' => ['en', 'article', '/en/blog/returning-to-running-after-a-knee-injury'],
    'ar index' => ['ar', 'index', '/ar/blog'],
    'ar category' => ['ar', 'category', '/ar/blog/category/patient-care'],
    'ar article' => ['ar', 'article', '/ar/blog/al-awda-ila-al-rakd'],
]);

test('records the blog seo fixtures', function (string $locale, string $page, string $url): void {
    $response = $this->get($url);

    writeJsonFixture(
        "tests/Fixtures/seo/blog/{$locale}/{$page}.json",
        seoRecord($url, $response->getStatusCode(), (string) $response->getContent()),
    );

    expect($response->getStatusCode())->toBe(200);
})->with('blog pages')->skip(fn (): bool => ! recordingFixtures(), 'Set RECORD_FIXTURES=1 to record.');

test('blog page html matches its seo fixture', function (string $locale, string $page, string $url): void {
    if ((string) config('renderer.token') === '') {
        $this->markTestSkipped('RENDERER_TOKEN is not set: no renderer to test against.');
    }

    config(['renderer.fake' => false]);
    app()->forgetInstance(IRenderer::class);
    $this->withoutVite();

    $fixture = readJsonFixture("tests/Fixtures/seo/blog/{$locale}/{$page}.json");
    $response = $this->get($fixture['url']);

    assertSeoMatchesFixture($response->getStatusCode(), (string) $response->getContent(), $fixture);
})->with('blog pages')->group('renderer');
