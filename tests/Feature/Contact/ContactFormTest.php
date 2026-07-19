<?php

declare(strict_types=1);

use App\Domains\Contact\Mail\ContactFormReceived;
use App\Domains\Contact\Models\ContactSubmission;
use Illuminate\Support\Facades\Mail;

it('renders the contact page', function (): void {
    $this->get(route('contact.show'))
        ->assertOk()
        ->assertSee('Contact us', false);
});

it('persists a submission and queues the notification email', function (): void {
    Mail::fake();
    config()->set('theralink.contact.inbox_address', 'inbox@theralink.test');

    $response = $this->post(route('contact.store'), withTurnstile([
        'name' => 'Jane Physio',
        'email' => 'jane@example.com',
        'phone' => '+96170123456',
        'subject' => 'Requesting access',
        'message' => 'I run a small clinic and would like a demo.',
    ]));

    $response->assertRedirect(route('contact.show'));
    $response->assertSessionHas('contact_success', true);

    expect(ContactSubmission::query()->count())->toBe(1);

    $submission = ContactSubmission::query()->firstOrFail();
    expect($submission->email)->toBe('jane@example.com')
        ->and($submission->subject)->toBe('Requesting access')
        ->and($submission->ip_address)->not->toBeNull();

    Mail::assertQueued(ContactFormReceived::class, function (ContactFormReceived $mail): bool {
        return $mail->hasTo('inbox@theralink.test');
    });
});

it('rejects a submission with an invalid turnstile token', function (): void {
    Mail::fake();

    $response = $this->from(route('contact.show'))->post(route('contact.store'), [
        'name' => 'Jane Physio',
        'email' => 'jane@example.com',
        'subject' => 'Hello',
        'message' => 'A message.',
        'cf-turnstile-response' => '',
    ]);

    $response->assertRedirect(route('contact.show'));
    $response->assertSessionHas('contact_error');

    expect(ContactSubmission::query()->count())->toBe(0);
    Mail::assertNothingQueued();
});

it('validates required fields', function (): void {
    $response = $this->from(route('contact.show'))->post(route('contact.store'), withTurnstile([
        'name' => '',
        'email' => 'not-an-email',
        'subject' => '',
        'message' => '',
    ]));

    $response->assertSessionHasErrors(['name', 'email', 'subject', 'message']);
    expect(ContactSubmission::query()->count())->toBe(0);
});
