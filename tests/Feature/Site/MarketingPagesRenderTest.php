<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Http\Controllers\PublicSite\ContactController;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
|--------------------------------------------------------------------------
| Marketing pages, real HTML (Track B)
|--------------------------------------------------------------------------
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

it('renders the home plans with their periods, limits and the custom clinic card', function (): void {
    SubscriptionPlan::factory()->create(['name' => 'Active Care Plan', 'price' => 25, 'max_patients' => 80, 'max_storage_mb' => 2048, 'is_active' => true, 'has_1_month' => true, 'has_12_month' => true]);
    SubscriptionPlan::factory()->create(['name' => 'Conversation Plan', 'price' => 0, 'is_active' => true, 'has_1_month' => true]);

    $text = marketingPageText((string) $this->get('/en/home')->assertOk()->getContent());

    foreach (['A plan for the size of your practice.', 'Billing period', '1 mo', '12 mo', 'Active Care Plan', '$25', 'Up to 80 patients', '2.0 GB', 'Contact us', 'Capacity and storage tailored to your clinic.', 'For clinics', 'We design and build a TheraLink system around how your clinic works.', 'Workflows tailored to your clinic', 'Custom features and integrations'] as $expected) {
        expect($text)->toContain($expected);
    }

    expect($text)->not->toContain('$0');
})->group('renderer');

it('omits the home plans section when no plan is active, keeping the hero', function (): void {
    SubscriptionPlan::factory()->inactive()->create(['name' => 'Unavailable Plan', 'has_1_month' => true]);

    $html = (string) $this->get('/en/home')->assertOk()->getContent();

    expect($html)->not->toContain('id="plans"')
        ->and(marketingPageText($html))->not->toContain('A plan for the size of your practice.')
        ->and(marketingPageText($html))->toContain(marketingTrans('marketing.hero.eyebrow_line_1'))
        ->and(marketingPageText($html))->toContain(marketingTrans('marketing.hero.eyebrow_line_2'));
})->group('renderer');

it('escapes admin-entered plan names on the home page', function (): void {
    SubscriptionPlan::factory()->create(['name' => 'Plan <b>Bold</b>', 'desc' => '<script>alert(1)</script>', 'is_active' => true, 'has_1_month' => true]);

    $html = (string) $this->get('/en/home')->assertOk()->getContent();

    expect($html)->toContain('Plan &lt;b&gt;Bold&lt;/b&gt;')
        ->and($html)->not->toContain('<b>Bold</b>')
        ->and($html)->not->toContain('<script>alert(1)</script>');
})->group('renderer');

it('closes the home page with the clinical record and the waiting-list call to action', function (): void {
    $html = (string) $this->get('/en/home')->assertOk()->getContent();
    $text = marketingPageText($html);

    foreach (['From scattered notes into one clinical record', 'Scattered notes', 'The visit starts to hold', 'One patient record', 'Ready when your practice is.', 'Join the waiting list, or talk with us about setting up your clinic.', 'Join waiting list'] as $expected) {
        expect($text)->toContain($expected);
    }

    expect($html)->toContain('id="clinical-record"')
        ->and($html)->toContain('href="'.route('public.home', ['locale' => 'en']).'#waiting-list"')
        ->and($html)->toContain('Images/Logo-dashboards.svg');

    foreach (['Start today', 'Sign up free', 'Book a demo', 'Start with a guided setup.', 'Begin the enquiry', 'Practice use cases', 'Solo therapist', 'Register', 'Create account', 'Buy now'] as $claim) {
        expect($text)->not->toContain($claim);
    }

    $arabic = marketingPageText((string) $this->get('/ar/home')->assertOk()->getContent());

    foreach (['من ملاحظات مبعثرة إلى ملف سريري واحد', 'ملاحظات مبعثرة', 'ملف مريض واحد', 'جاهزون عندما تكون عيادتك جاهزة.', 'انضم إلى قائمة الانتظار', 'الرئيسية'] as $expected) {
        expect($arabic)->toContain($expected);
    }

    foreach (['ابدأ اليوم', 'سجّل مجاناً', 'ابدأ بإعداد موجَّه.'] as $claim) {
        expect($arabic)->not->toContain($claim);
    }
})->group('renderer');

it('publishes the home structured data and its seven questions', function (): void {
    $html = (string) $this->get('/en/home')->assertOk()->getContent();
    $schemas = collect(marketingJsonLd($html));

    expect($html)->toContain('id="faq"')
        ->and(marketingPageText($html))->toContain(marketingTrans('marketing.home.faq_1_question'))
        ->and(marketingPageText($html))->toContain(marketingTrans('marketing.home.faq_7_question'))
        ->and($schemas->pluck('@type')->all())->toContain('SoftwareApplication', 'WebSite', 'FAQPage', 'Organization')
        ->and($schemas->firstWhere('@type', 'SoftwareApplication')['description'])->toBe(__('site.seo.schema_description'))
        ->and($schemas->firstWhere('@type', 'Organization')['sameAs'] ?? [])->toContain('https://www.instagram.com/theralink.lb', 'https://www.facebook.com/theralink.lb')
        ->and($schemas->firstWhere('@type', 'FAQPage')['mainEntity'])->toHaveCount(7);
})->group('renderer');

it('writes the seven visible FAQ entries and the FAQPage schema from the same text, with no form token in the cached page', function (): void {
    $html = (string) $this->get('/en/home')->assertOk()->getContent();
    $entities = collect(marketingJsonLd($html))->firstWhere('@type', 'FAQPage')['mainEntity'];
    $visible = marketingPageText($html);

    expect($entities)->toHaveCount(7)
        ->and(substr_count($html, 'class="tl-faq__item"'))->toBe(7)
        ->and($html)->not->toContain('name="_token"')
        ->and($html)->not->toContain('csrf-token');

    foreach ($entities as $index => $entity) {
        expect($entity['name'])->toBe(marketingTrans('marketing.home.faq_'.($index + 1).'_question'))
            ->and($entity['acceptedAnswer']['text'])->toBe(marketingTrans('marketing.home.faq_'.($index + 1).'_answer'))
            ->and($visible)->toContain($entity['name'])
            ->and($visible)->toContain($entity['acceptedAnswer']['text']);
    }
})->group('renderer');

it('shows the waiting-list band only while the waiting list is open', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-08-21 12:00:00', config('app.timezone')));

    $open = (string) $this->get('/en/home')->assertOk()->getContent();

    expect(marketingPageText($open))->toContain('Join the TheraLink waiting list')
        ->and($open)->toContain('id="waiting-list"');

    DB::table('admin_settings')->updateOrInsert(['id' => 1], [
        'maintenance_mode' => false,
        'plans_purchase_enabled' => true,
        'waiting_list_enabled' => false,
        'whatsapp_reminders_enabled' => true,
        'payment_reminder' => true,
        'expiry_reminders' => true,
        'activation_sends_per_therapist_per_hour' => 30,
        'activation_sends_per_patient_per_15min' => 3,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    app()->forgetInstance(AdminSettingService::class);

    $closed = (string) $this->get('/en/home')->assertOk()->getContent();

    expect($closed)->not->toContain('id="waiting-list"')
        ->and(marketingPageText($closed))->not->toContain('Join the TheraLink waiting list');
})->group('renderer');

it('keeps the language menu with the sign-in action, after the page links', function (): void {
    $html = (string) $this->get('/ar/home')->assertOk()->getContent();
    $header = (string) Str::between($html, '<header', '</header>');

    $links = strpos($header, 'aria-label="'.__('site.nav.primary_aria_label', [], 'ar').'"');
    $locale = strpos($header, 'aria-label="'.__('site.nav.locale_menu_aria_label', [], 'ar').'"');
    $signIn = strpos($header, '>'.__('site.nav.sign_in', [], 'ar').'<');

    expect($links)->not->toBeFalse()
        ->and($locale)->toBeGreaterThan($links)
        ->and($signIn)->toBeGreaterThan($locale);
})->group('renderer');

it('renders the contact form, its side card and the Arabic copy', function (): void {
    $html = (string) $this->get('/en/contact')->assertOk()->getContent();
    $text = marketingPageText($html);

    expect(substr_count($html, '<h1'))->toBe(1)
        ->and($html)->toContain('id="contact-phone"')
        ->and($html)->toContain('id="contact-phone-e164"')
        ->and($html)->toContain('type="tel"')
        ->and($html)->toContain('name="enquiry_type"')
        ->and($html)->toContain('href="mailto:'.config('contact.to_email').'"');

    foreach (['page_title', 'header_lead', 'name_label', 'email_label', 'phone_label', 'enquiry_type_label', 'subject_label', 'message_label', 'submit_label', 'aside_heading', 'aside_email_title', 'aside_access_title', 'aside_response_title', 'enquiry_type_plans_and_pricing'] as $key) {
        expect($text)->toContain(marketingTrans("marketing.contact.{$key}"));
    }

    $arabic = (string) $this->get('/ar/contact')->assertOk()->getContent();

    expect($arabic)->toContain('dir="rtl"')
        ->and(marketingPageText($arabic))->toContain('كيف يمكننا المساعدة؟');
})->group('renderer');

it('shows a contact error with the email to write to instead', function (): void {
    $message = ContactController::rateLimitMessage('en');
    $html = (string) $this->withSession(['contact_error' => $message])->get('/en/contact')->assertOk()->getContent();

    expect(marketingPageText($html))->toContain($message)
        ->and(marketingPageText($html))->toContain(marketingTrans('marketing.contact.error_email_prefix'));
})->group('renderer');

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
