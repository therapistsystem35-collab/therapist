<?php

declare(strict_types=1);

use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingRequestSheetService;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\BookingRequestsSheet;
use App\Filament\Physio\Livewire\PhysioSettingsBookingTab;
use Livewire\Livewire;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

/*
| Part C, therapist side: the pending sheet rows (C6), the accept dialog (C5), accessibility (C9), and the
| sheet and Booking tab with no English left in Arabic (Q1).
*/

// ─── Rows (C6) ─────────────────────────────────────────────────────────────



it('sorts by slot start, then by the request that runs out first', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $later = acceptPending($therapist, $location, '71 100 001', 'Later Slot', ['date' => '2026-11-05']);
    $sameA = acceptPending($therapist, $location, '71 100 002', 'Expires Later');
    $sameB = acceptPending($therapist, $location, '71 100 003', 'Expires Sooner');
    $sameB->update(['expires_at' => now()->addHours(2)]);

    $names = array_column(app(BookingRequestSheetService::class)->rows($therapist->id), 'name');

    expect($names)->toBe(['Expires Sooner', 'Expires Later', 'Later Slot']);
});



it('notes a partial overlap at the same location as Same time, and never a request at another location', function (): void {
    [$therapist, [$hamra, $verdun]] = acceptSetUp(capacities: [3, 3]);
    $first = acceptPending($therapist, $hamra, '71 100 001', 'First Person');
    $overlap = acceptPending($therapist, $hamra, '71 100 002', 'Overlap Person', ['startTime' => '10:30']);
    $after = acceptPending($therapist, $hamra, '71 100 003', 'After Person', ['startTime' => '11:00']);
    $elsewhere = acceptPending($therapist, $verdun, '71 100 004', 'Elsewhere Person', ['startTime' => '10:30']);

    $rows = collect(app(BookingRequestSheetService::class)->rows($therapist->id))->keyBy('id');

    // 10:00 to 11:00 and 10:30 to 11:30 overlap; 11:00 to 12:00 only touches the first one.
    expect($rows[$first->id]['sameTime'])->toBe(1)
        ->and($rows[$overlap->id]['sameTime'])->toBe(2)
        ->and($rows[$after->id]['sameTime'])->toBe(1)
        ->and($rows[$elsewhere->id]['sameTime'])->toBe(0)
        ->and($rows[$first->id]['sameTimeText'])->toBe('Same time: 1 other request at this location. Accepting one may fill the time for the others.')
        ->and($rows[$overlap->id]['sameTimeText'])->toStartWith('Same time: 2 other requests')
        ->and($rows[$elsewhere->id]['sameTimeText'])->toBeNull();
});







// ─── Accept dialog and accessibility (C5, C9) ──────────────────────────────





it('keeps the sheet touch friendly and readable: 44 px targets, visible focus and AA badge colours', function (): void {
    $css = (string) file_get_contents(public_path('css/filament/Physio/Pages/booking-requests.css'));

    expect($css)->toContain('.brs__btn { min-block-size: 44px;')
        ->and($css)->toContain(':focus-visible')
        ->and($css)->toContain('max-block-size: calc(100dvh - 32px)')
        ->and($css)->toContain('background: #b93c0b; color: #fff;')
        ->and($css)->not->toContain('#d9480f');
});

// ─── Arabic (Q1, C10) ──────────────────────────────────────────────────────

/**
 * The visible text and the names people hear (aria-label, title, placeholder) of a rendered component.
 */
function therapistUiReadable(string $html): string
{
    preg_match_all('/\s(?:aria-label|title|placeholder)="([^"]*)"/', $html, $attributes);
    $text = preg_replace('/<(script|style)\b.*?<\/\1>/s', ' ', $html) ?? $html;

    return html_entity_decode(strip_tags($text).' '.implode(' ', $attributes[1]), ENT_QUOTES);
}

/**
 * English that used to be hard coded on these screens, plus every English text of the therapist groups.
 * A text with placeholders is checked by its longest fixed part.
 *
 * @return list<string>
 */
function therapistUiEnglishPhrases(): array
{
    $phrases = [
        'Booking requests', 'Select all', 'Accept', 'Reject', 'Accepting', 'missed booking', ' left',
        'Copy link', 'Share on WhatsApp', 'Where and when', 'Quick fill', 'Offered online', 'Session length',
        'Time off', 'Add time off', 'More options', 'Booking window', 'Emails', 'Patients at the same time',
        'This month', 'visits', 'bookings or requests', 'More info about', 'minutes', 'Custom', 'Closed',
        'Reset your booking link', 'Remove this time off', 'Keep my link', 'All locations', 'Sunday', 'Monday',
        'Weekdays 9 to 5', 'Not done yet', 'Your booking page', 'Not available', 'Location removed',
    ];

    foreach (['sheet', 'settings', 'accept', 'capacity', 'physio_calendar'] as $group) {
        foreach (Illuminate\Support\Arr::dot(trans('booking.'.$group, [], 'en')) as $value) {
            foreach (explode('|', (string) $value) as $part) {
                $part = (string) preg_replace('/^(\{\d+\}|\[[\d,*]+\])\s*/', '', $part);
                $fixed = preg_split('/:[a-z_]+/', $part) ?: [];
                usort($fixed, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
                $longest = trim((string) ($fixed[0] ?? ''), ' .,:()');

                if (mb_strlen($longest) >= 6) {
                    $phrases[] = $longest;
                }
            }
        }
    }

    return array_values(array_unique($phrases));
}



it('writes the WhatsApp text with the Arabic title and cleans every value like a template variable (C10)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $therapist->update(['first_name' => 'Rana', 'middle_name' => null, 'last_name' => 'Haddad']);
    $location->update(['name' => "Hamra\tClinic\nFloor 2"]);
    createRequestPhone($therapist, '71 123 456');
    createRequestSubmit($therapist, $location, ['fullName' => 'Rami Khoury', 'locale' => 'ar']);

    $row = app(BookingRequestSheetService::class)->rows($therapist->id)[0];
    $text = rawurldecode(substr((string) $row['whatsAppUrl'], strlen('https://wa.me/96171123456?text=')));

    expect($text)->toContain('عيادة د. Rana Haddad')
        ->and($text)->not->toContain('Dr.')
        ->and($text)->toContain('Hamra Clinic Floor 2')
        ->and($text)->not->toContain("\t")
        ->and($text)->not->toContain("\n");
});


