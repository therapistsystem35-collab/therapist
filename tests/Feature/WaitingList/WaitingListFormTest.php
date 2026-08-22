<?php

declare(strict_types=1);

use App\Domains\WaitingList\Models\WaitingListEntry;
use App\Domains\WaitingList\Support\WaitingListVisibility;
use App\Http\Controllers\PublicSite\WaitingListController;
use Carbon\CarbonImmutable;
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

it('shows the waiting list section on the homepage before the cutoff', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-08-21 12:00:00', config('app.timezone')));

    $this->get(route('public.home'))
        ->assertOk()
        ->assertSee('Join the TheraLink waiting list')
        ->assertSee('id="waiting-list"', false)
        ->assertSee('data-waiting-list-section', false)
        ->assertSee('maxlength="120"', false)
        ->assertSee('maxlength="30"', false)
        ->assertSee('maxlength="254"', false)
        ->assertSee(route('waiting-list.store'), false);
});

it('hides the waiting list section on and after 1 September', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-01 00:00:00', config('app.timezone')));

    expect(WaitingListVisibility::isOpen())->toBeFalse();

    $this->get(route('public.home'))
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

    $entry = WaitingListEntry::query()->first();

    expect($entry)->not->toBeNull()
        ->and($entry->full_name)->toBe('Sara Therapist')
        ->and($entry->phone)->toBe('+961 70 123 456')
        ->and($entry->phone_digits)->toBe('96170123456')
        ->and($entry->email)->toBeNull();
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

    expect(WaitingListEntry::query()->count())->toBe(0);
});

it('rejects waiting list posts on and after the cutoff date', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-01 00:00:00', config('app.timezone')));

    $this->postJson(route('waiting-list.store'), validWaitingListPayload(), waitingListJsonHeaders())
        ->assertForbidden();

    expect(WaitingListEntry::query()->count())->toBe(0);
});

it('allows only one successful waiting list submission per IP', function (): void {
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
        ->assertUnprocessable()
        ->assertJsonValidationErrors('full_name');

    expect(WaitingListEntry::query()->count())->toBe(1);
});

it('rejects duplicate phone numbers even with different formatting', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-08-21 12:00:00', config('app.timezone')));
    RateLimiter::clear('waiting-list-attempts:'.hash('sha256', '127.0.0.1'));

    WaitingListEntry::query()->create([
        'full_name' => 'Existing',
        'phone' => '+961 70 123 456',
        'phone_digits' => '96170123456',
        'email' => 'existing@example.com',
        'ip_address' => '10.0.0.9',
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

    expect(WaitingListEntry::query()->count())->toBe(1);
});

it('rejects duplicate emails', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-08-21 12:00:00', config('app.timezone')));
    RateLimiter::clear('waiting-list-attempts:'.hash('sha256', '127.0.0.1'));

    WaitingListEntry::query()->create([
        'full_name' => 'Existing',
        'phone' => '+961 70 999 888',
        'phone_digits' => '96170999888',
        'email' => 'taken@example.com',
        'ip_address' => '10.0.0.8',
    ]);

    $this->postJson(
        route('waiting-list.store'),
        validWaitingListPayload([
            'phone' => '+961 71 000 111',
            'email' => 'taken@example.com',
        ]),
        waitingListJsonHeaders(),
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    expect(WaitingListEntry::query()->count())->toBe(1);
});
