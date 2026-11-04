<?php

declare(strict_types=1);

use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Support\WhatsAppTemplateCopy;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'services.meta_whatsapp.access_token' => 'test-system-user-token',
        'services.meta_whatsapp.waba_id' => '1847330349596877',
        'services.meta_whatsapp.api_version' => 'v26.0',
        'services.meta_whatsapp.base_url' => 'https://graph.facebook.com',
    ]);
});

/**
 * A template as Graph lists it, with the app's button URLs unless others are given.
 *
 * @param  array<int, string>|null  $urls
 * @return array<string, mixed>
 */
function graphTemplate(WhatsAppTemplate $template, string $status = 'APPROVED', ?array $urls = null): array
{
    // The reminder templates carry their approved copy, as WhatsAppTemplateCopy holds it.
    $copy = WhatsAppTemplateCopy::for($template);
    $labels = $copy['buttons'] ?? [];

    $buttons = $template === WhatsAppTemplate::VerificationCode
        // As Graph lists an authentication template's copy code button.
        ? [['type' => 'URL', 'text' => 'Copy code', 'url' => 'https://www.whatsapp.com/otp/code/?otp_type=COPY_CODE&code_expiration_minutes=10&code=otp{{1}}']]
        : array_map(
            static fn (int $index, string $url): array => ['type' => 'URL', 'text' => $labels[$index] ?? 'Open', 'url' => $url],
            array_keys($urls ?? $template->buttonUrls()),
            $urls ?? $template->buttonUrls(),
        );

    $texts = $copy !== null
        ? [
            ['type' => 'HEADER', 'format' => 'TEXT', 'text' => $copy['header']],
            ['type' => 'BODY', 'text' => $copy['body']],
            ['type' => 'FOOTER', 'text' => $copy['footer']],
        ]
        : [['type' => 'BODY', 'text' => 'Hello']];

    return [
        'name' => $template->metaName(),
        'status' => $status,
        'language' => 'en',
        'components' => [
            ...$texts,
            ...($buttons !== [] ? [['type' => 'BUTTONS', 'buttons' => array_values($buttons)]] : []),
        ],
    ];
}

/**
 * @return list<array<string, mixed>>
 */
function allGraphTemplates(): array
{
    return array_map(static fn (WhatsAppTemplate $template): array => graphTemplate($template), WhatsAppTemplate::cases());
}

/**
 * @param  list<array<string, mixed>>  $templates
 */
function fakeGraphTemplates(array $templates): void
{
    Http::fake(['graph.facebook.com/*' => Http::response(['data' => $templates])]);
}

it('passes when every template exists, is approved, and points at theralink.cloud', function (): void {
    fakeGraphTemplates(allGraphTemplates());

    $this->artisan('whatsapp:check-templates')
        ->expectsOutputToContain('All '.count(WhatsAppTemplate::cases()).' templates pass.')
        ->assertSuccessful();
});

it('shows the copy code button of verification_code without checking its whatsapp.com URL', function (): void {
    fakeGraphTemplates(allGraphTemplates());

    $this->artisan('whatsapp:check-templates')
        ->expectsOutputToContain('(copy code button, opens no page)')
        ->doesntExpectOutputToContain('does not start with')
        ->assertSuccessful();
});

it('still fails a theralink template whose button points at whatsapp.com/otp', function (): void {
    fakeGraphTemplates([
        ...array_filter(allGraphTemplates(), static fn (array $t): bool => $t['name'] !== 'login_ready'),
        graphTemplate(WhatsAppTemplate::LoginReady, urls: ['https://www.whatsapp.com/otp/code/?code=otp{{1}}']),
    ]);

    $this->artisan('whatsapp:check-templates')
        ->expectsOutputToContain('button 0 missing, the app fills https://theralink.cloud/{{1}}')
        ->assertFailed();
});

it('only reads: one GET to the WABA templates, with the token, and nothing sent', function (): void {
    fakeGraphTemplates(allGraphTemplates());

    $this->artisan('whatsapp:check-templates')->assertSuccessful();

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && str_starts_with($request->url(), 'https://graph.facebook.com/v26.0/1847330349596877/message_templates?')
        && $request->hasHeader('Authorization', 'Bearer test-system-user-token'));
});

it('follows the paging until the last page', function (): void {
    $templates = allGraphTemplates();

    Http::fakeSequence('graph.facebook.com/*')
        ->push(['data' => array_slice($templates, 0, 3), 'paging' => ['next' => 'https://graph.facebook.com/v26.0/1847330349596877/message_templates?after=abc']])
        ->push(['data' => array_slice($templates, 3)]);

    $this->artisan('whatsapp:check-templates')->assertSuccessful();

    Http::assertSentCount(2);
});

it('fails a template that is missing, not approved, or has a bad button URL', function (array $templates, string $problem): void {
    fakeGraphTemplates($templates);

    $this->artisan('whatsapp:check-templates')
        ->expectsOutputToContain($problem)
        ->expectsOutputToContain('1 of '.count(WhatsAppTemplate::cases()).' templates failed.')
        ->assertFailed();
})->with([
    'missing' => fn (): array => [array_values(array_filter(
        allGraphTemplates(),
        static fn (array $t): bool => $t['name'] !== 'login_ready',
    )), 'not found in language "en"'],
    'only in another language' => fn (): array => [array_map(
        static fn (array $t): array => $t['name'] === 'login_ready' ? [...$t, 'language' => 'ar'] : $t,
        allGraphTemplates(),
    ), 'not found in language "en"'],
    'paused' => fn (): array => [array_map(
        static fn (array $t): array => $t['name'] === 'account_locked' ? [...$t, 'status' => 'PAUSED'] : $t,
        allGraphTemplates(),
    ), 'status is PAUSED, not APPROVED'],
    'encoded brace' => fn (): array => [[
        ...array_filter(allGraphTemplates(), static fn (array $t): bool => $t['name'] !== 'account_activation'),
        graphTemplate(WhatsAppTemplate::AccountActivation, urls: ['https://theralink.cloud/activate/%7B%7B1%7D%7D']),
    ], 'button 0 holds %7B'],
    'other host' => fn (): array => [[
        ...array_filter(allGraphTemplates(), static fn (array $t): bool => $t['name'] !== 'account_locked'),
        graphTemplate(WhatsAppTemplate::AccountLocked, urls: ['https://staging.theralink.cloud/forgot-password']),
    ], 'button 0 does not start with https://theralink.cloud/'],
    'other path' => fn (): array => [[
        ...array_filter(allGraphTemplates(), static fn (array $t): bool => $t['name'] !== 'appointment_reminder'),
        graphTemplate(WhatsAppTemplate::AppointmentReminder, urls: ['https://theralink.cloud/contact/{{1}}', 'https://theralink.cloud/map/{{1}}']),
    ], 'button 0 is not https://theralink.cloud/map/{{1}}'],
    'button missing' => fn (): array => [[
        ...array_filter(allGraphTemplates(), static fn (array $t): bool => $t['name'] !== 'booking_confirmed'),
        graphTemplate(WhatsAppTemplate::BookingConfirmed, urls: ['https://theralink.cloud/map/{{1}}']),
    ], 'button 1 missing'],
]);

it('fails without calling Meta when the WABA id is not set', function (): void {
    config(['services.meta_whatsapp.waba_id' => null]);
    Http::fake();

    $this->artisan('whatsapp:check-templates')
        ->expectsOutputToContain('META_WA_WABA_ID')
        ->assertFailed();

    Http::assertNothingSent();
});

it('fails with the Graph error and never prints the token', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => [
        'message' => '(#200) Requires whatsapp_business_management permission',
        'type' => 'OAuthException',
        'code' => 200,
    ]], 403)]);

    $this->artisan('whatsapp:check-templates')
        ->expectsOutputToContain('whatsapp_business_management')
        ->doesntExpectOutputToContain('test-system-user-token')
        ->assertFailed();
});

it('fails a reminder template whose approved text no longer matches the copy the log renders from', function (): void {
    $edited = graphTemplate(WhatsAppTemplate::AppointmentReminder);
    $edited['components'][1]['text'] = str_replace('Please arrive on time.', 'Please come early.', (string) $edited['components'][1]['text']);

    fakeGraphTemplates([
        ...array_filter(allGraphTemplates(), static fn (array $t): bool => $t['name'] !== 'appointment_reminder'),
        $edited,
    ]);

    $this->artisan('whatsapp:check-templates')
        ->expectsOutputToContain('body text differs from WhatsAppTemplateCopy')
        ->assertFailed();
});
