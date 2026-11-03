<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use Illuminate\Support\Facades\Cache;

/*
|--------------------------------------------------------------------------
| Marketing pages, real HTML (Track B)
|--------------------------------------------------------------------------
|
| Source: docs/[09] Sweid/react-conversion/8-react-only-frontend-plan.md (Track B).
|
| The copy and markup checks the Blade-era page tests made, against the HTML the
| Node renderer returns for the React pages. The default run (FakeRenderer) checks
| the props instead, in tests/Feature/Public. Text is compared after decoding
| (React and Blade escape quotes differently).
|
*/

require_once dirname(__DIR__, 2).'/Support/SeoFacts.php';

beforeEach(function (): void {
    if ((string) config('renderer.token') === '') {
        $this->markTestSkipped('RENDERER_TOKEN is not set: no renderer to test against.');
    }

    config(['renderer.fake' => false, 'app.url' => 'https://theralink.test']);
    app()->forgetInstance(IRenderer::class);
    Cache::flush();
    $this->withoutVite();
});

function marketingPageText(string $html): string
{
    return seoBodyText($html);
}

function marketingTrans(string $key, string $locale = 'en'): string
{
    return collapseWhitespace(strip_tags((string) __($key, [], $locale)));
}

/**
 * @return list<array<string, mixed>>
 */
function marketingJsonLd(string $html): array
{
    preg_match_all('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $matches);

    return array_map(static fn (string $json): array => json_decode($json, true, 512, JSON_THROW_ON_ERROR), $matches[1]);
}

it('presents the complete connected-care story on About', function (): void {
    $html = (string) $this->get('/en/about')->assertOk()->getContent();
    $text = marketingPageText($html);

    expect(seoFacts($html)['title'])->toBe(marketingTrans('marketing.about.meta_title'))
        ->and(substr_count($html, '<h1'))->toBe(1);

    foreach (['hero_heading', 'hero_lead', 'capabilities_heading', 'trust_heading', 'availability_note', 'final_heading'] as $key) {
        expect($text)->toContain(marketingTrans("marketing.about.{$key}"));
    }
})->group('renderer');

it('marks About as the current navigation destination', function (): void {
    $html = (string) $this->get('/en/about')->assertOk()->getContent();

    expect($html)->toMatch('/<a[^>]+href="[^"]*\/en\/about"[^>]+aria-current="page"[^>]*>'.preg_quote(__('site.nav.about'), '/').'<\/a>/');
})->group('renderer');

it('keeps unsupported phase-one claims off the About page', function (): void {
    $text = marketingPageText((string) $this->get('/en/about')->assertOk()->getContent());

    foreach (['secure live messaging', 'online patient booking', 'online payments', 'AI clinical advice', 'HIPAA-compliant', 'GDPR-certified', 'end-to-end encrypted', 'all disciplines are available', 'Register', 'Create account'] as $claim) {
        expect($text)->not->toContain($claim);
    }
})->group('renderer');

it('renders the verified Arabic About copy right to left', function (): void {
    $html = (string) $this->get('/ar/about')->assertOk()->getContent();

    expect($html)->toContain('dir="rtl"')
        ->and(marketingPageText($html))->toContain('الرعاية تكون أفضل عندما يبقى كل شيء مترابطاً.');
})->group('renderer');

it('renders the Policies summary, contact facts and a single heading', function (): void {
    $html = (string) $this->get('/en/policies')->assertOk()->getContent();
    $text = marketingPageText($html);

    expect(seoFacts($html)['title'])->toBe(marketingTrans('marketing.policies.meta_title'))
        ->and(substr_count($html, '<h1'))->toBe(1)
        ->and($html)->toContain('href="mailto:'.config('contact.to_email').'"');

    foreach (['glance_heading', 'glance_1_title', 'glance_2_title', 'glance_3_title', 'glance_4_title', 'contact_heading', 'last_updated_label', 'last_updated_date'] as $key) {
        expect($text)->toContain(marketingTrans("marketing.policies.{$key}"));
    }

    expect($text)->toContain(config('contact.to_email'))
        ->and($text)->toContain(__('site.nav.contact'))
        ->and($text)->toContain(__('site.nav.back_to_home'));
})->group('renderer');

it('does not render the long-form legal document sections on Policies', function (): void {
    $html = (string) $this->get('/en/policies')->assertOk()->getContent();
    $text = marketingPageText($html);

    foreach (['Document guide', 'What data we collect', 'Rules for using TheraLink', 'Policies table of contents'] as $removed) {
        expect($text)->not->toContain($removed);
    }

    expect($html)->not->toContain('id="terms-of-service"')
        ->and($html)->not->toContain('id="information-we-collect"');
})->group('renderer');

it('renders the verified Arabic Policies copy and its FAQPage', function (): void {
    $html = (string) $this->get('/ar/policies')->assertOk()->getContent();

    expect(marketingPageText($html))->toContain('الالتزامات الأكثر أهمية.')
        ->and(collect(marketingJsonLd($html))->firstWhere('@type', 'FAQPage')['mainEntity'])->toHaveCount(4);
})->group('renderer');

it('shows the About FAQ and publishes it as FAQPage', function (): void {
    $html = (string) $this->get('/en/about')->assertOk()->getContent();
    $schemas = collect(marketingJsonLd($html));

    expect($html)->toContain('id="faq"')
        ->and(marketingPageText($html))->toContain(marketingTrans('marketing.about.faq_1_question'))
        ->and(marketingPageText($html))->toContain(marketingTrans('marketing.about.faq_4_question'))
        ->and($schemas->pluck('@type')->all())->toContain('FAQPage', 'Organization')
        ->and($schemas->firstWhere('@type', 'FAQPage')['mainEntity'])->toHaveCount(4);
})->group('renderer');
