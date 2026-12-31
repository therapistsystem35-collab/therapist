<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Domains\PublicIntake\Submissions\Jobs\SendContactFormMailJob;
use App\Domains\PublicIntake\Submissions\Mail\ContactFormReceived;
use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;
use App\Domains\PublicIntake\Submissions\Support\ContactFormProtection;
use App\Http\Controllers\PublicSite\ContactController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

/**
 * @return array<string, mixed>
 */
function contactFormToken(): string
{
    $response = test()->get(route('contact.show', ['locale' => 'en']))->assertOk();
    // The fake renderer writes the props it was given into the page body.
    preg_match('#<!--fake-render:marketing\.contact-->(\{.*\})#s', (string) $response->getContent(), $payload);
    $token = json_decode($payload[1] ?? '{}', true)['props']['form']['token'] ?? null;

    expect($token)->toBeString()->not->toBeEmpty();

    return $token;
}

function validContactPayload(array $overrides = []): array
{
    $token = contactFormToken();

    test()->travel(ContactFormProtection::MINIMUM_AGE_SECONDS + 1)->seconds();

    return array_merge([
        '_contact_token' => $token,
        'website' => '',
        'name' => 'Jane Therapist',
        'email' => 'jane@example.com',
        'phone' => '+961 70 123 456',
        'enquiry_type' => 'plans_and_pricing',
        'subject' => 'Question about clinic onboarding',
        'message' => 'I run a therapy practice and would like to learn more about TheraLink plans.',
    ], $overrides);
}

it('sends exactly one contact mail through the queued job with correct recipients and headers', function (): void {
    Mail::fake();
    config()->set('mail.from.address', 'verified-sender@theralink.test');
    config()->set('mail.from.name', 'TheraLink');

    $response = $this
        ->withServerVariables([
            'REMOTE_ADDR' => '198.51.100.42',
            'HTTP_USER_AGENT' => 'TheraLink Contact Test Browser',
        ])
        ->post(route('contact.store', ['locale' => 'en']), validContactPayload([
            'name' => '  Jane   Therapist  ',
            'email' => ' JANE@Example.com ',
        ]));

    $response
        ->assertStatus(303)
        ->assertRedirect(route('contact.show', ['locale' => 'en']))
        ->assertSessionHas('contact_success', 'Thank you. Your message has been received by the TheraLink team.');

    $submission = ContactSubmission::query()->sole();

    Mail::assertNotQueued(ContactFormReceived::class);
    Mail::assertSentCount(1);
    Mail::assertSent(ContactFormReceived::class, function (ContactFormReceived $mail): bool {
        $envelope = $mail->envelope();

        expect($envelope->from?->address)->toBe('verified-sender@theralink.test')
            ->and($envelope->from?->name)->toBe('TheraLink')
            ->and($envelope->replyTo[0]->address)->toBe('jane@example.com')
            ->and($envelope->replyTo[0]->name)->toBe('Jane Therapist')
            ->and($envelope->subject)->toBe('[TheraLink Contact] Plans and pricing — Question about clinic onboarding');

        return $mail->hasTo(config('contact.to_email'));
    });

    expect($submission->name)->toBe('Jane Therapist')
        ->and($submission->email)->toBe('jane@example.com')
        ->and($submission->phone)->toBe('+961 70 123 456')
        ->and($submission->enquiry_type->value)->toBe('plans_and_pricing')
        ->and($submission->subject)->toBe('Question about clinic onboarding')
        ->and($submission->message)->toBe('I run a therapy practice and would like to learn more about TheraLink plans.')
        ->and($submission->ip_address)->toBe('198.51.100.42')
        ->and($submission->user_agent)->toBe('TheraLink Contact Test Browser')
        ->and($submission->submitted_at)->not->toBeNull();
});

it('rejects invalid data and invalid enquiry categories without sending mail', function (): void {
    Mail::fake();

    $response = $this->from(route('contact.show', ['locale' => 'en']))->post(route('contact.store', ['locale' => 'en']), validContactPayload([
        'name' => 'J',
        'email' => 'not-an-email',
        'phone' => 'call-me',
        'enquiry_type' => 'invented-category',
        'subject' => 'No',
        'message' => 'Too short',
    ]));

    $response->assertSessionHasErrors([
        'name',
        'email',
        'phone',
        'enquiry_type',
        'subject',
        'message',
    ]);
    Mail::assertNothingSent();
});

it('rejects values above every configured maximum length', function (): void {
    Mail::fake();

    $response = $this->post(route('contact.store', ['locale' => 'en']), validContactPayload([
        'name' => str_repeat('n', 121),
        'email' => str_repeat('e', 245).'@example.com',
        'phone' => str_repeat('1', 31),
        'subject' => str_repeat('s', 151),
        'message' => str_repeat('m', 5001),
    ]));

    $response->assertSessionHasErrors(['name', 'email', 'phone', 'subject', 'message']);
    Mail::assertNothingSent();
});

it('rejects CRLF header-injection attempts', function (string $field, string $value): void {
    Mail::fake();

    $response = $this->post(route('contact.store', ['locale' => 'en']), validContactPayload([$field => $value]));

    $response->assertSessionHasErrors($field);
    Mail::assertNothingSent();
})->with([
    'name header' => ['name', "Jane\r\nBcc: victim@example.com"],
    'email header' => ['email', "jane@example.com\r\nBcc: victim@example.com"],
    'subject header' => ['subject', "Question\r\nBcc: victim@example.com"],
]);

it('silently discards honeypot submissions without sending or storing them', function (): void {
    Mail::fake();

    $response = $this->post(route('contact.store', ['locale' => 'en']), validContactPayload([
        'website' => 'https://spam.example',
    ]));

    $response->assertStatus(303)->assertRedirect(route('contact.show', ['locale' => 'en']));
    Mail::assertNothingSent();
    expect(ContactSubmission::query()->count())->toBe(0);
});

it('silently discards invalid and implausibly fast timing tokens', function (): void {
    Mail::fake();

    $this->post(route('contact.store', ['locale' => 'en']), array_merge(validContactPayload(), [
        '_contact_token' => 'invalid-token',
    ]))->assertStatus(303);

    $this->post(route('contact.store', ['locale' => 'en']), [
        '_contact_token' => contactFormToken(),
        'website' => '',
        'name' => 'Fast Bot',
        'email' => 'bot@example.com',
        'enquiry_type' => 'other',
        'subject' => 'Automated enquiry',
        'message' => 'This submission happened implausibly quickly.',
    ])->assertStatus(303);

    Mail::assertNothingSent();
});

it('consumes a valid timing token once to prevent replayed duplicate mail', function (): void {
    Mail::fake();
    $payload = validContactPayload();

    $this->post(route('contact.store', ['locale' => 'en']), $payload)->assertStatus(303);
    $this->post(route('contact.store', ['locale' => 'en']), $payload)->assertStatus(303);

    Mail::assertSentCount(1);
});

it('limits normalized email addresses to five submissions per hour', function (): void {
    Mail::fake();

    foreach (range(1, 5) as $attempt) {
        $email = $attempt % 2 === 0 ? ' JANE@EXAMPLE.COM ' : 'jane@example.com';
        $this->post(route('contact.store', ['locale' => 'en']), validContactPayload([
            'email' => $email,
            'subject' => 'Email limit attempt '.$attempt,
        ]))->assertStatus(303);
    }

    $response = $this->post(route('contact.store', ['locale' => 'en']), validContactPayload([
        'email' => 'Jane@Example.com',
        'subject' => 'Email limit attempt six',
    ]));

    $response
        ->assertStatus(429)
        ->assertHeader('Retry-After');

    app(IRenderer::class)->assertRendered('marketing.contact', fn (array $props): bool => $props['form']['error'] === ContactController::rateLimitMessage()
        && $props['chrome']['links']['contact'] === route('contact.show', ['locale' => 'en']));
    Mail::assertSentCount(5);
});

it('answers the React form with json: success with a fresh token, 422 on bad input, a neutral reload for bots', function (): void {
    Mail::fake();
    $headers = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];

    $response = $this->postJson(route('contact.store', ['locale' => 'en']), validContactPayload(), $headers)->assertOk();

    expect($response->json('ok'))->toBeTrue()
        ->and($response->json('message'))->toBe('Thank you. Your message has been received by the TheraLink team.')
        ->and($response->json('token'))->toBeString()->not->toBeEmpty();

    $this->postJson(route('contact.store', ['locale' => 'en']), validContactPayload(['name' => 'J', 'message' => 'Too short']), $headers)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'message']);

    $this->postJson(route('contact.store', ['locale' => 'en']), validContactPayload(['website' => 'https://spam.example']), $headers)
        ->assertOk()
        ->assertExactJson(['ok' => false, 'reload' => true]);

    Mail::assertSentCount(1);
});

it('renders the contact page with its form token, enquiry types and the no-JS flash', function (): void {
    $this->withSession(['contact_success' => 'Sent.'])->get(route('contact.show', ['locale' => 'en']))->assertOk();

    app(IRenderer::class)->assertRendered('marketing.contact', fn (array $props): bool => $props['form']['success'] === 'Sent.'
        && $props['form']['enquiryTypes'] === array_keys(ContactEnquiryType::publicOptions())
        && $props['form']['contactEmail'] === config('contact.to_email')
        && $props['form']['token'] !== '');
});

it('limits a trusted client IP to twenty submissions per day', function (): void {
    Mail::fake();

    foreach (range(1, 20) as $attempt) {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.25'])
            ->post(route('contact.store', ['locale' => 'en']), validContactPayload([
                'email' => "person{$attempt}@example.com",
                'subject' => 'IP limit attempt '.$attempt,
            ]))
            ->assertStatus(303);
    }

    $response = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.25'])
        ->post(route('contact.store', ['locale' => 'en']), validContactPayload([
            'email' => 'person21@example.com',
            'subject' => 'IP limit attempt twenty one',
        ]));

    $response->assertStatus(429)->assertHeader('Retry-After');
    Mail::assertSentCount(20);
});

it('stores the row with production columns and keeps a missing phone as null', function (): void {
    Mail::fake();

    $this->post(route('contact.store', ['locale' => 'en']), validContactPayload(['phone' => '']))->assertStatus(303);

    $submission = ContactSubmission::query()->sole();

    expect($submission->phone)->toBeNull()
        ->and($submission->phone_digits)->toBeNull()
        ->and($submission->enquiry_type->value)->toBe('plans_and_pricing')
        ->and($submission->submitted_at)->not->toBeNull();
    Mail::assertSent(ContactFormReceived::class, fn (ContactFormReceived $mail): bool => $mail->submission->phone === null);
});

it('leaves the mail to the queue, so the request never waits on the renderer or SMTP', function (): void {
    Queue::fake();
    Mail::fake();
    $payload = validContactPayload();
    app(IRenderer::class)->down();

    $response = $this->postJson(route('contact.store', ['locale' => 'en']), $payload, ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);
    app(IRenderer::class)->down(false);

    $response->assertOk()->assertJsonPath('ok', true);

    $submission = ContactSubmission::query()->sole();
    Mail::assertNothingSent();
    Queue::assertPushed(SendContactFormMailJob::class, 1);
    Queue::assertPushed(SendContactFormMailJob::class, fn (SendContactFormMailJob $job): bool => $job->submissionId === (int) $submission->getKey());
});

it('logs a mail delivery failure from the job once its tries run out', function (): void {
    Queue::fake();
    Log::spy();

    $this->post(route('contact.store', ['locale' => 'en']), validContactPayload())
        ->assertStatus(303)
        ->assertSessionHas('contact_success');

    $submission = ContactSubmission::query()->sole();
    (new SendContactFormMailJob((int) $submission->getKey()))->failed(new RuntimeException('smtp down'));

    Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context): bool => $message === 'contact.mail_delivery_failed'
        && $context['submission_id'] === $submission->getKey()
        && $context['exception_type'] === RuntimeException::class);
});

it('logs a failed dispatch but still shows success and keeps the stored row', function (): void {
    Log::spy();
    Bus::shouldReceive('dispatch')
        ->with(Mockery::type(SendContactFormMailJob::class))
        ->andThrow(new RuntimeException('queue down'));

    $this->post(route('contact.store', ['locale' => 'en']), validContactPayload())
        ->assertStatus(303)
        ->assertSessionHas('contact_success');

    $submission = ContactSubmission::query()->sole();
    Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context): bool => $message === 'contact.mail_dispatch_failed'
        && $context['submission_id'] === $submission->getKey()
        && $context['exception_type'] === RuntimeException::class);
    Log::shouldNotHaveReceived('error', fn (string $message): bool => $message === 'contact.submission_persistence_failed');
});

it('excludes retired signups from contact options and rejects direct submissions', function (): void {
    Mail::fake();
    expect(contactPageForm()['enquiryTypes'])->not->toContain('waiting_list');

    $this->postJson(route('contact.store', ['locale' => 'en']), validContactPayload([
        'enquiry_type' => 'waiting_list',
    ]))->assertUnprocessable()->assertJsonValidationErrors('enquiry_type');

    expect(ContactSubmission::query()->count())->toBe(0);
    Mail::assertNothingSent();
});

/**
 * The props the fake renderer was given for the contact page.
 *
 * @return array<string, mixed>
 */
function contactPageForm(?TestResponse $response = null): array
{
    $response ??= test()->get(route('contact.show', ['locale' => 'en']))->assertOk();
    preg_match('#<!--fake-render:marketing\.contact-->(\{.*\})#s', (string) $response->getContent(), $payload);

    return json_decode($payload[1] ?? '{}', true)['props']['form'] ?? [];
}

/** Turn the CSRF check on for one test: the base TestCase disables it, and Laravel skips it while the app runs "testing". */
function enforceCsrf(): void
{
    test()->withMiddleware([ValidateCsrfToken::class, VerifyCsrfToken::class]);
    app()['env'] = 'local';
}

it('carries the session CSRF token, every phone country and the split old phone in the form props', function (): void {
    $form = contactPageForm();

    expect($form['csrfToken'])->toBe(session()->token())
        ->and($form['token'])->toBeString()->not->toBeEmpty()
        ->and($form['phoneCountries'])->toHaveCount(count(PhoneCountryHelper::options()))
        ->and(count($form['phoneCountries']))->toBeGreaterThan(200)
        ->and($form['phone'])->toBe(['iso' => 'LB', 'local' => ''])
        ->and($form)->not->toHaveKey('phoneCountriesUrl');

    $this->withSession(['_old_input' => ['phone' => '+14155550123']])->get(route('contact.show', ['locale' => 'en']))->assertOk();
    app(IRenderer::class)->assertRendered('marketing.contact', fn (array $props): bool => $props['form']['phone'] === ['iso' => 'US', 'local' => '4155550123']
        && (((array) $props['form']['values'])['phone'] ?? null) === '+14155550123');
});

it('works as a plain POST with CSRF enforced: 419 without _token, 303 and the success flash with it', function (): void {
    Mail::fake();
    enforceCsrf();

    $payload = validContactPayload();
    $csrf = contactPageForm()['csrfToken'];

    $this->post(route('contact.store', ['locale' => 'en']), $payload)->assertStatus(419);
    Mail::assertNothingSent();

    $this->post(route('contact.store', ['locale' => 'en']), $payload + ['_token' => $csrf])
        ->assertStatus(303)
        ->assertRedirect(route('contact.show', ['locale' => 'en']))
        ->assertSessionHas('contact_success');
    Mail::assertSentCount(1);

    $this->get(route('contact.show', ['locale' => 'en']))->assertOk();
    app(IRenderer::class)->assertRendered('marketing.contact', fn (array $props): bool => $props['form']['success'] === 'Thank you. Your message has been received by the TheraLink team.');
});

it('redirects a no-JS validation failure back with the summary errors and the old input, CSRF enforced', function (): void {
    Mail::fake();
    enforceCsrf();

    $payload = validContactPayload(['name' => 'J', 'message' => 'Too short']);
    $csrf = contactPageForm()['csrfToken'];
    $show = route('contact.show', ['locale' => 'en']);

    $this->from($show)->post(route('contact.store', ['locale' => 'en']), $payload + ['_token' => $csrf])
        ->assertStatus(302)
        ->assertRedirect($show)
        ->assertSessionHasErrors(['name', 'message']);

    $this->get($show)->assertOk();
    app(IRenderer::class)->assertRendered('marketing.contact', fn (array $props): bool => (((array) $props['form']['errors'])['name'] ?? null) === 'Name must be at least 2 characters.'
        && (((array) $props['form']['errors'])['message'] ?? null) === 'Message must be at least 20 characters.'
        && (((array) $props['form']['values'])['name'] ?? null) === 'J'
        && (((array) $props['form']['values'])['email'] ?? null) === 'jane@example.com');
    Mail::assertNothingSent();
});

it('answers a no-JS honeypot with the neutral 303 and nothing else, CSRF enforced', function (): void {
    Mail::fake();
    enforceCsrf();

    $payload = validContactPayload(['website' => 'https://spam.example']);
    $csrf = contactPageForm()['csrfToken'];

    $this->post(route('contact.store', ['locale' => 'en']), $payload + ['_token' => $csrf])
        ->assertStatus(303)
        ->assertRedirect(route('contact.show', ['locale' => 'en']))
        ->assertSessionMissing('contact_success');
    Mail::assertNothingSent();
});
