<?php

declare(strict_types=1);

use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionData;
use App\Domains\PublicIntake\Submissions\Mail\ContactFormReceived;
use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;
use App\Domains\PublicIntake\Submissions\Services\ContactSubmissionService;
use App\Domains\PublicIntake\Submissions\Support\ContactFormProtection;
use App\Http\Controllers\PublicSite\ContactController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

/**
 * @return array<string, mixed>
 */
function validContactPayload(array $overrides = []): array
{
    $html = test()->get(route('contact.show', ['locale' => 'en']))->assertOk()->getContent();

    preg_match('/name="_contact_token" value="([^"]+)"/', $html, $matches);
    expect($matches[1] ?? null)->toBeString()->not->toBeEmpty();

    test()->travel(ContactFormProtection::MINIMUM_AGE_SECONDS + 1)->seconds();

    return array_merge([
        '_contact_token' => html_entity_decode($matches[1], ENT_QUOTES),
        'website' => '',
        'name' => 'Jane Therapist',
        'email' => 'jane@example.com',
        'phone' => '+961 70 123 456',
        'enquiry_type' => 'plans_and_pricing',
        'subject' => 'Question about clinic onboarding',
        'message' => 'I run a therapy practice and would like to learn more about TheraLink plans.',
    ], $overrides);
}

it('renders the contact page with its configured recipient and active navigation', function (): void {
    $response = $this->get(route('contact.show', ['locale' => 'en']))
        ->assertOk()
        ->assertSee(__('public/contact.page_title'))
        ->assertSee(config('contact.to_email'))
        ->assertSee('mailto:'.config('contact.to_email'), false)
        ->assertSee('aria-current="page"', false)
        ->assertDontSee('[Placeholder', false);

    expect(substr_count($response->getContent(), '<h1'))->toBe(1);
});

it('uses the required default contact recipient', function (): void {
    expect(config('contact.to_email'))->toBe('info@theralink.cloud');
});

it('contains no Turnstile widget, field, or script on the contact page', function (): void {
    $this->get(route('contact.show', ['locale' => 'en']))
        ->assertOk()
        ->assertDontSee('cf-turnstile', false)
        ->assertDontSee('cf-turnstile-response', false)
        ->assertDontSee('challenges.cloudflare.com', false)
        ->assertDontSee('turnstile/v0/api.js', false);
});

it('retains Turnstile on authentication pages that currently require it', function (): void {
    foreach ([route('login'), route('password.request')] as $url) {
        $this->get($url)
            ->assertOk()
            ->assertSee('cf-turnstile', false)
            ->assertSee('challenges.cloudflare.com/turnstile/v0/api.js', false);
    }
});

it('sends exactly one synchronous mailable with correct recipients and headers', function (): void {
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
    Mail::assertNothingQueued();

    $submission = ContactSubmission::query()->sole();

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

it('renders all submitted fields in both safe HTML and plain-text mail bodies', function (): void {
    Mail::fake();

    $this->post(route('contact.store', ['locale' => 'en']), validContactPayload([
        'message' => 'Hello <script>alert("unsafe")</script>. Please send product information.',
    ]))->assertStatus(303);

    Mail::assertSent(ContactFormReceived::class, function (ContactFormReceived $mail): bool {
        $mail->assertSeeInHtml('Jane Therapist')
            ->assertSeeInHtml('jane@example.com')
            ->assertSeeInHtml('+961 70 123 456')
            ->assertSeeInHtml('Plans and pricing')
            ->assertSeeInHtml('Question about clinic onboarding')
            ->assertSeeInHtml('Hello <script>alert("unsafe")</script>. Please send product information.')
            ->assertDontSeeInHtml('<script>alert("unsafe")</script>', false)
            ->assertSeeInText('Jane Therapist')
            ->assertSeeInText('Plans and pricing')
            ->assertSeeInText('Question about clinic onboarding')
            ->assertSeeInText('This email originated from the public TheraLink contact form.');

        return true;
    });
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

    $html = $this->get(route('contact.show', ['locale' => 'en']))->assertOk()->getContent();
    preg_match('/name="_contact_token" value="([^"]+)"/', $html, $matches);

    $this->post(route('contact.store', ['locale' => 'en']), [
        '_contact_token' => html_entity_decode($matches[1], ENT_QUOTES),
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
        ->assertHeader('Retry-After')
        ->assertSee(ContactController::rateLimitMessage())
        ->assertSee('href="'.route('contact.show', ['locale' => 'en']).'"', false);
    Mail::assertSentCount(5);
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

it('does not apply submission rate limits to the GET contact page', function (): void {
    Mail::fake();

    foreach (range(1, 5) as $attempt) {
        $this->post(route('contact.store', ['locale' => 'en']), validContactPayload([
            'subject' => 'GET isolation attempt '.$attempt,
        ]))->assertStatus(303);
    }

    $this->post(route('contact.store', ['locale' => 'en']), validContactPayload([
        'subject' => 'GET isolation limited attempt',
    ]))->assertStatus(429);

    $this->get(route('contact.show', ['locale' => 'en']))->assertOk();
});

it('keeps the saved submission and reports success when mail delivery fails', function (): void {
    $events = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$events): void {
        if ($event->message === 'contact.mail_delivery_failed') {
            $events[] = $event;
        }
    });

    Mail::shouldReceive('to')
        ->once()
        ->with(config('contact.to_email'))
        ->andThrow(new \RuntimeException('Transport rejected jane@example.com and the full private message.'));

    $response = $this->post(route('contact.store', ['locale' => 'en']), validContactPayload());

    $response
        ->assertStatus(303)
        ->assertRedirect(route('contact.show', ['locale' => 'en']))
        ->assertSessionHas('contact_success', 'Thank you. Your message has been received by the TheraLink team.')
        ->assertSessionMissing('contact_error');

    $submission = ContactSubmission::query()->sole();

    expect($submission->email)->toBe('jane@example.com')
        ->and($events)->toHaveCount(1)
        ->and($events[0]->context)->toHaveKeys(['submission_id', 'exception_type', 'mailer'])
        ->and($events[0]->context['submission_id'])->toBe($submission->getKey())
        ->and(json_encode($events[0]->context))->not->toContain('jane@example.com')
        ->and(json_encode($events[0]->context))->not->toContain('private message');
});

it('shows no false success, preserves safe input, and logs no enquiry data on persistence failure', function (): void {
    $events = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$events): void {
        if ($event->message === 'contact.submission_persistence_failed') {
            $events[] = $event;
        }
    });

    $mock = \Mockery::mock(ContactSubmissionService::class);
    $mock->shouldReceive('submit')->once()->andThrow(
        new \RuntimeException('Transport rejected jane@example.com and the full private message.'),
    );
    $this->app->instance(ContactSubmissionService::class, $mock);

    $response = $this->from(route('contact.show', ['locale' => 'en']))->post(route('contact.store', ['locale' => 'en']), validContactPayload());

    $response
        ->assertStatus(303)
        ->assertRedirect(route('contact.show', ['locale' => 'en']))
        ->assertSessionHas('contact_error', ContactController::sendFailureMessage())
        ->assertSessionMissing('contact_success')
        ->assertSessionHasInput('subject', 'Question about clinic onboarding')
        ->assertSessionHasInput('message', 'I run a therapy practice and would like to learn more about TheraLink plans.');

    expect($events)->toHaveCount(1)
        ->and($events[0]->context)->toHaveKey('exception_type')
        ->and(json_encode($events[0]->context))->not->toContain('jane@example.com')
        ->and(json_encode($events[0]->context))->not->toContain('private message');
});

it('keeps CSRF protection enabled on the contact POST endpoint', function (): void {
    $this->withMiddleware([ValidateCsrfToken::class, VerifyCsrfToken::class]);
    $this->app->singleton(
        ValidateCsrfToken::class,
        fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        },
    );

    $this->post(route('contact.store', ['locale' => 'en']), [
        'name' => 'Jane Therapist',
        'email' => 'jane@example.com',
    ])->assertStatus(419);
});

it('renders accessible validation errors and preserves old safe input', function (): void {
    Mail::fake();

    $this->from(route('contact.show', ['locale' => 'en']))->post(route('contact.store', ['locale' => 'en']), validContactPayload([
        'name' => 'J',
        'message' => 'short',
    ]))->assertSessionHasErrors(['name', 'message']);

    $response = $this->get(route('contact.show', ['locale' => 'en']))
        ->assertOk()
        ->assertSee('data-validation-summary', false)
        ->assertSee('role="alert"', false)
        ->assertSee('aria-invalid="true"', false)
        ->assertSee('aria-describedby="contact-name-error"', false)
        ->assertSee('value="J"', false)
        ->assertSee('>short</textarea>', false);

    expect($response->getContent())->toContain('tabindex="-1"');
});
