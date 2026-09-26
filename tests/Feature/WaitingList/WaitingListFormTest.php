<?php

declare(strict_types=1);

use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionData;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;
use App\Http\Controllers\PublicSite\WaitingListController;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * @return array<string, mixed>
 */
function validWaitingListPayload(array $overrides = []): array
{
    return array_merge([
        'full_name' => 'Sara Therapist',
        'phone' => '+961 70 123 456',
        'email' => 'sara@example.com',
    ], $overrides);
}

/**
 * @return array<string, string>
 */
function waitingListJsonHeaders(): array
{
    return [
        'Accept' => 'application/json',
        'X-Requested-With' => 'XMLHttpRequest',
    ];
}

it('shows the waiting list section on the homepage when the admin setting is enabled', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-08-21 12:00:00', config('app.timezone')));

    $this->get(route('public.home', ['locale' => 'en']))
        ->assertOk()
        ->assertSee('Join the TheraLink waiting list')
        ->assertSee('id="waiting-list"', false)
        ->assertSee('data-waiting-list-section', false)
        ->assertSee('maxlength="120"', false)
        ->assertSee('maxlength="30"', false)
        ->assertSee('maxlength="254"', false)
        ->assertSee(route('waiting-list.store'), false);
});

it('keeps the homepage form response out of caches while the waiting list is visible', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-08-21 12:00:00', config('app.timezone')));

    $response = $this->get(route('public.home', ['locale' => 'en']));

    $response
        ->assertOk()
        ->assertSee(route('csrf-token'), false);

    expect($response->headers->get('Cache-Control'))
        ->toContain('no-store')
        ->toContain('no-cache')
        ->toContain('must-revalidate')
        ->toContain('private');
});

it('returns a fresh csrf token for public ajax form submissions', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-08-21 12:00:00', config('app.timezone')));

    $response = $this->getJson(route('csrf-token'), waitingListJsonHeaders());

    $response
        ->assertOk()
        ->assertJsonStructure(['token']);

    expect($response->headers->get('Cache-Control'))
        ->toContain('no-store')
        ->toContain('no-cache')
        ->toContain('must-revalidate')
        ->toContain('private');
});

it('hides the waiting list section when the admin setting is disabled', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-01 00:00:00', config('app.timezone')));
    DB::table('admin_settings')->updateOrInsert(
        ['id' => 1],
        [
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
        ],
    );

    $this->get(route('public.home', ['locale' => 'en']))
        ->assertOk()
        ->assertDontSee('Join the TheraLink waiting list')
        ->assertDontSee('id="waiting-list"', false);
});

it('stores a waiting list entry with optional email omitted via json', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-08-21 12:00:00', config('app.timezone')));

    $this->postJson(
        route('waiting-list.store'),
        validWaitingListPayload(['email' => '']),
        waitingListJsonHeaders(),
    )
        ->assertOk()
        ->assertJson([
            'ok' => true,
            'message' => WaitingListController::SUCCESS_MESSAGE,
        ]);

    $entry = ContactSubmission::query()->first();

    expect($entry)->not->toBeNull()
        ->and($entry->name)->toBe('Sara Therapist')
        ->and($entry->phone)->toBe('+961 70 123 456')
        ->and($entry->phone_digits)->toBe('96170123456')
        ->and($entry->email)->toBe('')
        ->and($entry->enquiry_type)->toBe(ContactEnquiryType::WaitingList)
        ->and($entry->subject)->toBe(ContactSubmissionData::WAITING_LIST_SUBJECT)
        ->and($entry->message)->toBe(ContactSubmissionData::WAITING_LIST_MESSAGE);
});

it('validates required full name and phone on the waiting list form', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-08-21 12:00:00', config('app.timezone')));

    $this->postJson(
        route('waiting-list.store'),
        [
            'full_name' => '',
            'phone' => '',
            'email' => 'not-an-email',
        ],
        waitingListJsonHeaders(),
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['full_name', 'phone', 'email']);

    expect(ContactSubmission::query()->count())->toBe(0);
});

it('rejects waiting list posts when the admin setting is disabled', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-01 00:00:00', config('app.timezone')));
    DB::table('admin_settings')->updateOrInsert(
        ['id' => 1],
        [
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
        ],
    );

    $this->postJson(route('waiting-list.store'), validWaitingListPayload(), waitingListJsonHeaders())
        ->assertForbidden();

    expect(ContactSubmission::query()->count())->toBe(0);
});

it('allows multiple waiting list submissions from one IP when phone numbers differ', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-08-21 12:00:00', config('app.timezone')));
    RateLimiter::clear('waiting-list-attempts:'.hash('sha256', '127.0.0.1'));

    $this->postJson(
        route('waiting-list.store'),
        validWaitingListPayload([
            'phone' => '+961 70 111 111',
            'email' => 'one@example.com',
        ]),
        waitingListJsonHeaders(),
    )->assertOk();

    $this->postJson(
        route('waiting-list.store'),
        validWaitingListPayload([
            'phone' => '+961 70 222 222',
            'email' => 'two@example.com',
            'full_name' => 'Second User',
        ]),
        waitingListJsonHeaders(),
    )
        ->assertOk();

    expect(ContactSubmission::query()->count())->toBe(2);
});

it('rejects duplicate phone numbers even with different formatting', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-08-21 12:00:00', config('app.timezone')));
    RateLimiter::clear('waiting-list-attempts:'.hash('sha256', '127.0.0.1'));

    ContactSubmission::query()->create([
        'name' => 'Existing',
        'phone' => '+961 70 123 456',
        'phone_digits' => '96170123456',
        'email' => 'existing@example.com',
        'enquiry_type' => ContactEnquiryType::WaitingList,
        'subject' => ContactSubmissionData::WAITING_LIST_SUBJECT,
        'message' => ContactSubmissionData::WAITING_LIST_MESSAGE,
        'ip_address' => '10.0.0.9',
        'submitted_at' => now(),
    ]);

    $this->postJson(
        route('waiting-list.store'),
        validWaitingListPayload([
            'phone' => '96170123456',
            'email' => 'new@example.com',
        ]),
        waitingListJsonHeaders(),
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('phone');

    expect(ContactSubmission::query()->count())->toBe(1);
});

it('rejects duplicate Lebanon phone numbers with and without the country code', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-08-21 12:00:00', config('app.timezone')));
    RateLimiter::clear('waiting-list-attempts:'.hash('sha256', '127.0.0.1'));

    ContactSubmission::query()->create([
        'name' => 'Existing',
        'phone' => '+961 45 645 756',
        'phone_digits' => '96145645756',
        'email' => 'existing-local@example.com',
        'enquiry_type' => ContactEnquiryType::WaitingList,
        'subject' => ContactSubmissionData::WAITING_LIST_SUBJECT,
        'message' => ContactSubmissionData::WAITING_LIST_MESSAGE,
        'ip_address' => '10.0.0.7',
        'submitted_at' => now(),
    ]);

    $this->postJson(
        route('waiting-list.store'),
        validWaitingListPayload([
            'phone' => '45645756',
            'email' => 'new-local@example.com',
        ]),
        waitingListJsonHeaders(),
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('phone');

    expect(ContactSubmission::query()->count())->toBe(1);
});

it('allows duplicate emails when phone numbers differ', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-08-21 12:00:00', config('app.timezone')));
    RateLimiter::clear('waiting-list-attempts:'.hash('sha256', '127.0.0.1'));

    ContactSubmission::query()->create([
        'name' => 'Existing',
        'phone' => '+961 70 999 888',
        'phone_digits' => '96170999888',
        'email' => 'taken@example.com',
        'enquiry_type' => ContactEnquiryType::WaitingList,
        'subject' => ContactSubmissionData::WAITING_LIST_SUBJECT,
        'message' => ContactSubmissionData::WAITING_LIST_MESSAGE,
        'ip_address' => '10.0.0.8',
        'submitted_at' => now(),
    ]);

    $this->postJson(
        route('waiting-list.store'),
        validWaitingListPayload([
            'phone' => '+961 71 000 111',
            'email' => 'taken@example.com',
        ]),
        waitingListJsonHeaders(),
    )->assertOk();

    expect(ContactSubmission::query()->count())->toBe(2);
});
