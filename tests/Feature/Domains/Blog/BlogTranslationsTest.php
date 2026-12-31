<?php

use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostTranslation;
use App\Domains\Blog\Models\BlogSlugRedirect;
use App\Domains\Blog\Services\BlogPostService;
use App\Domains\Blog\Support\BlogLocale;
use App\Domains\Blog\Support\BlogPostFormInput;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\ValidationException;

require_once dirname(__DIR__, 3).'/Support/BlogPosts.php';

/*
| A post is one row with a translation per language (en, ar, fr). These tests cover saving the languages, the slug and
| redirect rules per language, and which language a reader gets (BlogLocale::fallbackOrder()).
*/

/** @param  array<string, array<string, mixed>>  $translations */
function translatedPost(User $admin, array $translations): BlogPost
{
    return app(BlogPostService::class)->create(blogTestData($admin, ['translations' => $translations]), $admin->id);
}

/** @return array<string, mixed> */
function blogText(string $title, string $slug, string $body = 'Body text.'): array
{
    return ['title' => $title, 'slug' => $slug, 'excerpt' => '', 'tldr' => '', 'body' => $body];
}

it('saves each language as its own translation with its own slug and reading time', function (): void {
    $admin = User::factory()->admin()->create();
    $post = translatedPost($admin, [
        'en' => blogText('Knee pain', 'knee-pain', str_repeat('word ', 450)),
        'fr' => blogText('Douleur au genou', 'douleur-genou', 'Court.'),
    ]);

    expect($post->languages())->toBe(['en', 'fr'])
        ->and(BlogPostTranslation::query()->count())->toBe(2)
        ->and($post->localize('en')->slug)->toBe('knee-pain')
        ->and($post->reading_time_minutes)->toBe(3)
        ->and($post->localize('fr')->slug)->toBe('douleur-genou')
        ->and($post->reading_time_minutes)->toBe(1);
});

it('reads the wanted language, else English, Arabic, then French', function (): void {
    $admin = User::factory()->admin()->create();
    $all = translatedPost($admin, ['en' => blogText('English', 'en-1'), 'ar' => blogText('عربي', 'ar-1'), 'fr' => blogText('Français', 'fr-1')]);
    $arabicAndFrench = translatedPost($admin, ['ar' => blogText('عربي فقط', 'ar-2'), 'fr' => blogText('Français aussi', 'fr-2')]);
    $frenchOnly = translatedPost($admin, ['fr' => blogText('Seulement', 'fr-3')]);

    expect(BlogLocale::fallbackOrder('fr'))->toBe(['fr', 'en', 'ar'])
        ->and(BlogLocale::fallbackOrder('ar'))->toBe(['ar', 'en', 'fr'])
        ->and($all->localize('fr')->title)->toBe('Français')
        ->and($all->localize('ar')->locale)->toBe('ar')
        ->and($arabicAndFrench->localize('en')->title)->toBe('عربي فقط')
        ->and($arabicAndFrench->localize('fr')->title)->toBe('Français aussi')
        ->and($frenchOnly->localize('ar')->locale)->toBe('fr')
        ->and($frenchOnly->localize('ar')->title)->toBe('Seulement');
});

it('reads the app locale until localize() is called, and keeps the choice after a refresh', function (): void {
    $admin = User::factory()->admin()->create();
    $post = translatedPost($admin, ['en' => blogText('English', 'en-x'), 'fr' => blogText('Français', 'fr-x')]);

    App::setLocale('fr');
    expect($post->title)->toBe('Français');

    $post->localize('en');
    App::setLocale('ar');
    expect($post->refresh()->title)->toBe('English');
});

it('keeps slugs unique per language only', function (): void {
    $admin = User::factory()->admin()->create();
    translatedPost($admin, ['en' => blogText('First', 'shared-slug')]);

    $french = translatedPost($admin, ['fr' => blogText('Deuxième', 'shared-slug')]);
    expect($french->localize('fr')->slug)->toBe('shared-slug');

    expect(fn () => translatedPost($admin, ['fr' => blogText('Troisième', 'shared-slug')]))
        ->toThrow(ValidationException::class, 'Another post already uses this slug in this language.');
});

it('adds, changes and removes languages, keeping a published language\'s old URLs as redirects', function (): void {
    $admin = User::factory()->admin()->create();
    $post = translatedPost($admin, ['en' => blogText('Knee', 'knee'), 'fr' => blogText('Genou', 'genou')]);
    $post->forceFill(['status' => BlogPostStatus::Published, 'published_at' => now()->subDay()])->save();
    $service = app(BlogPostService::class);

    $saved = $service->update($post->refresh(), blogTestData($admin, ['translations' => [
        'en' => blogText('Knee', 'knee'),
        'ar' => blogText('ركبة', 'rukba'),
    ]]), $admin->id);

    expect($saved->languages())->toBe(['en', 'ar'])
        ->and(BlogSlugRedirect::query()->where('locale', 'fr')->where('old_slug', 'genou')->value('blog_post_id'))->toBe($post->id)
        ->and($saved->content_updated_at)->not->toBeNull();

    $service->update($saved, blogTestData($admin, ['translations' => [
        'en' => blogText('Knee', 'knee-pain'),
        'ar' => blogText('ركبة', 'rukba'),
    ]]), $admin->id);

    expect(BlogSlugRedirect::query()->where('locale', 'en')->where('old_slug', 'knee')->exists())->toBeTrue()
        ->and(BlogSlugRedirect::query()->where('locale', 'ar')->exists())->toBeFalse();
});

it('does not touch content_updated_at when only shared SEO settings change', function (): void {
    $admin = User::factory()->admin()->create();
    $post = translatedPost($admin, ['en' => blogText('Knee', 'knee'), 'fr' => blogText('Genou', 'genou')]);
    $post->forceFill(['status' => BlogPostStatus::Published, 'published_at' => now()->subDay()])->save();

    $saved = app(BlogPostService::class)->update($post->refresh(), blogTestData($admin, [
        'robots' => 'noindex,follow',
        'translations' => ['en' => blogText('Knee', 'knee'), 'fr' => blogText('Genou', 'genou')],
    ]), $admin->id);

    expect($saved->content_updated_at)->toBeNull()->and($saved->robots)->toBe('noindex,follow');
});

it('publishes once one language has a title and a body', function (): void {
    $admin = User::factory()->admin()->create();
    $post = blogTestPost($admin, ['locale' => 'fr', 'title' => 'Genou', 'slug' => 'genou']);
    $post->images()->create(['uuid' => (string) str()->uuid(), 'role' => 'featured', 'storage_prefix' => "blog/{$post->uuid}/f", 'width' => 1, 'height' => 1, 'alt' => 'Un genou', 'byte_size' => 1]);

    expect(app(BlogPostService::class)->publish($post, $admin->id)->status)->toBe(BlogPostStatus::Published);
});

describe('the admin form input', function (): void {
    it('keeps the written languages with their defaults and drops the empty ones', function (): void {
        $admin = User::factory()->admin()->create();
        $data = BlogPostFormInput::normalize(['translations' => [
            'en' => ['title' => '', 'body' => ''],
            'fr' => ['title' => 'Douleur au genou', 'body' => 'Reposez le genou, puis reprenez la marche.'],
            'ar' => null,
        ]], null, $admin->id, false);

        expect(array_keys($data['translations']))->toBe(['fr'])
            ->and($data['translations']['fr']['slug'])->toBe('douleur-au-genou')
            ->and($data['translations']['fr']['excerpt'])->toBe('Reposez le genou, puis reprenez la marche.')
            ->and($data['translations']['fr']['meta_title'])->toBe('Douleur au genou')
            ->and($data['featured_alt'])->toBe('Douleur au genou');
    });

    it('needs both the title and the body of a started language', function (): void {
        $admin = User::factory()->admin()->create();

        try {
            BlogPostFormInput::normalize(['translations' => ['en' => ['title' => 'Knee', 'body' => 'Rest.'], 'fr' => ['title' => 'Genou', 'body' => '']]], null, $admin->id, false);
            $this->fail('Expected a validation error.');
        } catch (ValidationException $exception) {
            expect(array_keys($exception->errors()))->toBe(['data.translations.fr.body']);
        }
    });

    it('needs at least one language', function (): void {
        $admin = User::factory()->admin()->create();

        expect(fn () => BlogPostFormInput::normalize(['translations' => ['en' => ['title' => ' ', 'body' => '']]], null, $admin->id, false))
            ->toThrow(ValidationException::class, 'Write the title and body in at least one language.');
    });

    it('never makes up a new slug for a published language left without one, but does for a new language', function (): void {
        $admin = User::factory()->admin()->create();
        $post = blogTestPost($admin);
        $post->forceFill(['published_at' => now()->subDay()])->save();

        $data = BlogPostFormInput::normalize(['translations' => [
            'en' => ['title' => 'Safe rehabilitation guide', 'body' => 'Body', 'slug' => ''],
            'fr' => ['title' => 'Guide de rééducation', 'body' => 'Corps', 'slug' => ''],
        ]], $post->load('translations'), $admin->id, false);

        expect($data['translations']['en']['slug'])->toBe('')
            ->and($data['translations']['fr']['slug'])->toBe('guide-de-reeducation');
    });
});
