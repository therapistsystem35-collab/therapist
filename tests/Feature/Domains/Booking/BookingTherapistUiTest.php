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

it('shows each request as labelled rows instead of a dotted line', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    acceptPending($therapist, $location, '71 123 456', 'Rami Khoury');

    $html = Livewire::test(BookingRequestsSheet::class)->call('openSheet')->html();

    foreach (['Date', 'Time', 'Length', 'Location', 'Phone', 'No-shows', 'Time left'] as $label) {
        expect($html)->toContain("<dt>{$label}</dt>");
    }

    expect($html)->toContain('<dd>Wed, Nov 4</dd>')
        ->and($html)->toContain('<dd>10:00 AM</dd>')
        ->and($html)->toContain('<dd>60 min</dd>')
        ->and($html)->toContain('None')
        ->and($html)->not->toContain(' · ');
});

it('sorts by slot start, then by the request that runs out first', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $later = acceptPending($therapist, $location, '71 100 001', 'Later Slot', ['date' => '2026-11-05']);
    $sameA = acceptPending($therapist, $location, '71 100 002', 'Expires Later');
    $sameB = acceptPending($therapist, $location, '71 100 003', 'Expires Sooner');
    $sameB->update(['expires_at' => now()->addHours(2)]);

    $names = array_column(app(BookingRequestSheetService::class)->rows($therapist->id), 'name');

    expect($names)->toBe(['Expires Sooner', 'Expires Later', 'Later Slot']);
});

it('highlights a request with less time left than the configured threshold', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')->assertDontSee('Expires soon')->assertDontSeeHtml('brs__row--soon');

    $request->update(['expires_at' => now()->addMinutes(90)]);
    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->assertSee('Expires soon')->assertSee('1 h 30 min')->assertSeeHtml('brs__row--soon');

    config()->set('booking.sheet_expires_soon_minutes', 60);
    Livewire::test(BookingRequestsSheet::class)->call('openSheet')->assertDontSee('Expires soon');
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

it('shows the empty state component with plain copy', function (): void {
    acceptSetUp();

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->assertSeeHtml('tl-empty-state')
        ->assertSee('No requests are waiting')
        ->assertSee('New patients who ask for a time will show up here.');
});

it('says when the requests could not be loaded and offers Try again', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    acceptPending($therapist, $location);

    $sheet = Livewire::test(BookingRequestsSheet::class)->call('openSheet')->assertSee('Rami Khoury');

    app()->bind(BookingRequestSheetService::class, fn () => throw new RuntimeException('database went away'));

    $sheet->call('retryLoad')
        ->assertSet('loadFailed', true)
        ->assertSee('The requests could not be loaded. Check your connection and try again.')
        ->assertSeeHtml('wire:click="retryLoad"')
        ->assertDontSee('Rami Khoury');

    app()->forgetInstance(BookingRequestSheetService::class);
    app()->offsetUnset(BookingRequestSheetService::class);

    $sheet->call('retryLoad')->assertSet('loadFailed', false)->assertSee('Rami Khoury');
});

it('shows loading states on the row and dialog actions, never on the poll', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    $html = Livewire::test(BookingRequestsSheet::class)->call('openSheet')->html();

    expect($html)->toContain('wire:loading wire:target="startAccept('.$request->id.')"')
        ->and($html)->toContain('Accepting…');

    // A loading state without a target would flash on every poll.
    preg_match_all('/<[^>]*\swire:loading[^>]*>/', $html, $tags);
    expect($tags[0])->not->toBeEmpty();
    foreach ($tags[0] as $tag) {
        expect($tag)->toContain('wire:target=');
    }
});

// ─── Accept dialog and accessibility (C5, C9) ──────────────────────────────

it('names every action and labels the list, the sheet and the dialogs for assistive tech', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    User::factory()->patient()->create(['phone' => '+96171123456']);
    $request = acceptPending($therapist, $location, '71 123 456', 'Karim Fares');

    $sheet = Livewire::test(BookingRequestsSheet::class)->call('openSheet');

    $sheet->assertSeeHtml('role="dialog"')->assertSeeHtml('aria-labelledby="brs-title"')
        ->assertSeeHtml('aria-label="Waiting requests, soonest first"')
        ->assertSeeHtml('aria-label="Accept the request from Karim Fares"')
        ->assertSeeHtml('aria-label="Reject the request from Karim Fares"')
        ->assertSeeHtml('aria-label="Message Karim Fares on WhatsApp"')
        ->assertSeeHtml('aria-label="Call Karim Fares"')
        ->assertSeeHtml('aria-label="Select Karim Fares"')
        ->assertSeeHtml('aria-label="Close"')
        ->assertSeeHtml('x-on:keydown.escape.prevent="$wire.closeSheet()"');

    $sheet->call('startAccept', $request->id)
        ->assertSeeHtml('aria-labelledby="brs-accept-title"')
        ->assertSeeHtml('aria-describedby="brs-accept-lead"')
        ->assertSeeHtml('aria-modal="true"')
        ->assertSeeHtml('x-trap.noreturn="true"')
        ->assertSeeHtml('x-on:keydown.escape.prevent.stop="$wire.closeDialogs()"')
        ->assertSeeHtml('<legend class="brs__sr">How to add this patient</legend>')
        // Each choice has a heading and one plain line, tied to the radio.
        ->assertSeeHtml('aria-describedby="brs-choice-'.$request->id.'-0-hint"')
        ->assertSeeHtml('wire:click="confirmAccept" disabled');

    // A dependent: the name, relationship and note fields each have a label, and the error is linked.
    $sheet->set('acceptChoice', 'create_dependent')
        ->assertSeeHtml('<label class="brs__label" for="brs-accept-name">')
        ->assertSeeHtml('<label class="brs__label" for="brs-accept-rel">')
        ->assertSeeHtml('<label class="brs__label" for="brs-accept-note">')
        ->call('confirmAccept')
        ->assertHasErrors('accept')
        ->assertSeeHtml('id="brs-accept-error"')
        ->assertSeeHtml('aria-describedby="brs-accept-error"');
});

it('links the reject errors to their fields and labels the reasons as a group', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->call('startReject', $request->id)
        ->assertSeeHtml('aria-labelledby="brs-reject-title"')
        ->assertSeeHtml('<legend class="brs__label">Reason</legend>')
        ->set('rejectReason', 'other')
        ->call('confirmReject')
        ->assertHasErrors('reason_text')
        ->assertSeeHtml('aria-invalid="true" aria-describedby="brs-reject-text-error"')
        ->assertSeeHtml('id="brs-reject-text-error"');
});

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

it('leaves no English on the sheet, its dialogs and the Booking tab in Arabic', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $location->update(['name' => 'عيادة الحمرا', 'address' => 'شارع الحمرا، بيروت']);
    User::factory()->patient()->create(['first_name' => 'ندى', 'last_name' => 'فارس', 'phone' => '+96171123456']);
    $owner = acceptPending($therapist, $location, '71 123 456', 'كريم فارس');
    $plain = acceptPending($therapist, $location, '71 100 002', 'سامي حداد', ['startTime' => '10:30']);
    $plain->update(['expires_at' => now()->addMinutes(45)]);
    $appointment = availabilityAppointment($therapist, $location, '2026-10-01', '10:00');
    App\Domains\Booking\Models\BookingStrike::query()->create(['therapist_id' => $therapist->id, 'phone_hash' => $plain->phone_hash, 'appointment_schedule_id' => $appointment->id]);

    app()->setLocale('ar');

    $sheet = Livewire::test(BookingRequestsSheet::class);
    $screens = ['trigger' => $sheet->html()];
    $sheet->call('openSheet');
    $screens['sheet'] = $sheet->html();
    $sheet->call('startAccept', $owner->id)->set('acceptChoice', 'create_dependent');
    $screens['accept'] = $sheet->html();
    $sheet->call('closeDialogs')->call('startReject', $plain->id)->set('rejectReason', 'other')->call('confirmReject');
    $screens['reject'] = $sheet->html();

    $tab = Livewire::test(PhysioSettingsBookingTab::class);
    $screens['tab'] = $tab->html();
    $tab->set('blockForm.kind', 'partial')
        ->set('blockForm.start_date', '2026-11-04')
        ->set('blockForm.start_time', '09:00')
        ->set('blockForm.end_time', '12:00')
        ->call('submitBlock');
    $screens['block preview'] = $tab->html();
    $tab->set("hours.{$location->id}.1.0.end", '08:00');
    $screens['tab with problems'] = $tab->html();

    // The arabic words are really there, Levantine dates included.
    expect($screens['sheet'])->toContain('طلبات الحجز')
        ->and($screens['sheet'])->toContain('الأربعاء 4 تشرين الثاني')
        ->and($screens['sheet'])->toContain('10:00 صباحاً')
        ->and($screens['sheet'])->toContain('تنتهي مهلته قريباً')
        ->and($screens['accept'])->toContain('إنشاء تابع')
        ->and($screens['tab'])->toContain('هذا الشهر:');

    // Names people chose stay as written (the shared modal component's own Close button is not part of this screen).
    $allowed = ['TheraLink', 'WhatsApp', 'QR', 'PNG', 'SVG', 'Asia/Beirut', 'Close', 'About this form', 'Form guidance'];

    foreach ($screens as $screen => $html) {
        $readable = str_replace($allowed, '', therapistUiReadable($html));

        foreach (therapistUiEnglishPhrases() as $phrase) {
            expect(str_contains($readable, $phrase))->toBeFalse("English \"{$phrase}\" on the Arabic {$screen}");
        }
    }
});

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

it('keeps English dates, the Latin title and the visits line wording in English', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    acceptPending($therapist, $location);

    $tab = Livewire::test(PhysioSettingsBookingTab::class)->html();

    expect($tab)->toContain('This month: 0 visits to your link, 1 booking or request from it.');
    expect(BookingRequest::query()->sole()->locale)->toBe('en');
});
