<?php

declare(strict_types=1);

use App\Domains\Contact\Mail\ContactSubmissionMail;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    config()->set([
        'theralink.contact_inbox' => 'theralink2026@gmail.com',
        'mail.from.address' => 'noreply@theralink.site',
        'mail.from.name' => 'TheraLink',
    ]);

    Mail::fake();
});

it('sends a valid contact submission to the configured inbox', function (): void {
    $response = $this->post(route('contact.store'), [
        'name' => 'Maya Haddad',
        'email' => 'maya.haddad@example.com',
        'message' => 'I would like to request access for our physiotherapy practice.',
        'website' => '',
    ]);

    $response
        ->assertRedirect(route('contact.show'))
        ->assertSessionHas('contact_success');

    Mail::assertSent(ContactSubmissionMail::class, 1);

    $sent = Mail::sent(ContactSubmissionMail::class);

    expect($sent)->toHaveCount(1);

    /** @var ContactSubmissionMail $mail */
    $mail = $sent->first();
    $envelope = $mail->envelope();

    expect($mail->to)->toHaveCount(1)
        ->and($mail->hasTo('theralink2026@gmail.com'))->toBeTrue()
        ->and($envelope->from)->toBeInstanceOf(Address::class)
        ->and($envelope->from?->address)->toBe('noreply@theralink.site')
        ->and($envelope->from?->name)->toBe('TheraLink')
        ->and($envelope->replyTo)->toHaveCount(1)
        ->and($envelope->replyTo[0]->address)->toBe('maya.haddad@example.com')
        ->and($envelope->replyTo[0]->name)->toBe('Maya Haddad');
});

it('blocks an empty contact submission', function (): void {
    $response = $this->from(route('contact.show'))->post(route('contact.store'), [
        'name' => '',
        'email' => '',
        'message' => '',
        'website' => '',
    ]);

    $response
        ->assertRedirect(route('contact.show'))
        ->assertSessionHasErrors(['name', 'email', 'message']);

    Mail::assertNothingSent();
});

it('blocks a contact submission with an invalid email', function (): void {
    $response = $this->from(route('contact.show'))->post(route('contact.store'), [
        'name' => 'Maya Haddad',
        'email' => 'not-an-email',
        'message' => 'I would like to request access for our physiotherapy practice.',
        'website' => '',
    ]);

    $response
        ->assertRedirect(route('contact.show'))
        ->assertSessionHasErrors(['email']);

    Mail::assertNothingSent();
});

it('returns apparent success for a honeypot submission without sending mail', function (): void {
    $response = $this->post(route('contact.store'), [
        'name' => 'Maya Haddad',
        'email' => 'maya.haddad@example.com',
        'message' => 'I would like to request access for our physiotherapy practice.',
        'website' => 'https://spam.example',
    ]);

    $response
        ->assertRedirect(route('contact.show'))
        ->assertSessionHas('contact_success', 'Thanks for reaching out. We’ll be in touch soon.');

    Mail::assertNothingSent();
});
