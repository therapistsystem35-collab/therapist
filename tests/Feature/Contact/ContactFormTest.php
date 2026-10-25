<?php

declare(strict_types=1);

use App\Domains\PublicIntake\Submissions\Jobs\SendContactFormMailJob;
use App\Domains\PublicIntake\Submissions\Mail\ContactFormReceived;
use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;
use App\Domains\PublicIntake\Submissions\Support\ContactFormProtection;
use App\Http\Controllers\PublicSite\ContactController;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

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

it('queues exactly one contact mail job with correct recipients and headers', function (): void {
    Queue::fake();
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

    Queue::assertPushed(SendContactFormMailJob::class, function (SendContactFormMailJob $job) use ($submission): bool {
        return $job->submissionId === (int) $submission->getKey();
    });

    Mail::fake();
    (new SendContactFormMailJob((int) $submission->getKey()))->handle();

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
    Queue::fake();
    $payload = validContactPayload();

    $this->post(route('contact.store', ['locale' => 'en']), $payload)->assertStatus(303);
    $this->post(route('contact.store', ['locale' => 'en']), $payload)->assertStatus(303);

    Queue::assertPushed(SendContactFormMailJob::class, 1);
});

it('limits normalized email addresses to five submissions per hour', function (): void {
    Queue::fake();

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
    Queue::assertPushed(SendContactFormMailJob::class, 5);
});

it('limits a trusted client IP to twenty submissions per day', function (): void {
    Queue::fake();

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
    Queue::assertPushed(SendContactFormMailJob::class, 20);
});
