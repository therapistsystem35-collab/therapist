<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\PatientsList;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

it('allows a physio therapist to mount the patients list page', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->assertSuccessful()
        ->assertSet('search', '');
});

it('lists only patients linked to the authenticated therapist', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);

    $owned = makePatient((int) $user->id);
    makePatient((int) $other->id);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->assertSet('patients', function ($patients) use ($owned): bool {
            // The computed `patients` property now returns a
            // CursorPaginator. getCollection() returns the underlying
            // Illuminate\Support\Collection (->items() would return an
            // array, breaking the pluck chain).
            $ids = $patients->getCollection()->pluck('id')->all();

            return in_array($owned->id, $ids, true) && count($ids) === 1;
        });
});

it('forbids admins from opening the physio patients list page', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin);

    Livewire::test(PatientsList::class)->assertForbidden();
});

it('forbids guests from opening the physio patients list page', function (): void {
    $this->get(PatientsList::getUrl(panel: 'physio'))->assertRedirect();
});

it('paginates by advancing $cursor in component state instead of navigating to a new URL', function (): void {
    // Regression coverage for the /physio-dashboard/physio-dashboard/...
    // double-path 404 bug. The fix moved pagination from
    // <a href="$patients->nextPageUrl()"> wire:navigate to a
    // wire:click="nextPage(...)" handler that updates the $cursor
    // component property. This test asserts the handler chain end-to-end:
    //   1. First render exposes a non-null nextCursor; currentPage = 1;
    //      offset = 0; totalCount equals the seeded row count.
    //   2. Calling nextPage() advances $cursor AND increments
    //      currentPage so the NB column and "Showing N-M" footer stay
    //      in sync. The next page returns the second batch of patients.
    //   3. The first page's patients do NOT appear on the second page.
    //   4. previousPage() returns the original first-page rows and
    //      decrements currentPage (floor-clamped at 1).
    //   5. resetCursor() rewinds both $cursor AND $currentPage.
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    Patient::factory()->count(25)->create(['therapist_id' => $therapistProfile->user_id]);

    $this->actingAs($user);

    $component = Livewire::test(PatientsList::class)
        ->assertSet('cursor', null)
        ->assertSet('currentPage', 1);

    expect($component->get('totalCount'))->toBe(25)
        ->and($component->get('offset'))->toBe(0);

    $firstPagePaginator = $component->get('patients');
    $firstPageIds = $firstPagePaginator->getCollection()->pluck('id')->all();
    $nextCursor = $firstPagePaginator->nextCursor();

    expect(count($firstPageIds))->toBe(20)
        ->and($nextCursor)->not->toBeNull();

    $encodedNext = $nextCursor->encode();

    $component->call('nextPage', $encodedNext)
        ->assertSet('cursor', $encodedNext)
        ->assertSet('currentPage', 2);

    expect($component->get('offset'))->toBe(20)
        ->and($component->get('totalCount'))->toBe(25);

    $secondPagePaginator = $component->get('patients');
    $secondPageIds = $secondPagePaginator->getCollection()->pluck('id')->all();

    expect(count($secondPageIds))->toBe(5)
        ->and(array_intersect($firstPageIds, $secondPageIds))->toBe([]);

    $previousCursor = $secondPagePaginator->previousCursor();
    expect($previousCursor)->not->toBeNull();

    $component->call('previousPage', $previousCursor->encode())
        ->assertSet('currentPage', 1);

    $backIds = $component->get('patients')->getCollection()->pluck('id')->all();
    expect($backIds[0])->toBe($firstPageIds[0])
        ->and($component->get('offset'))->toBe(0);

    $component->call('previousPage', $previousCursor->encode())
        ->assertSet('currentPage', 1);
    expect($component->get('offset'))->toBe(0);

    $component->call('nextPage', $encodedNext)
        ->assertSet('currentPage', 2)
        ->call('resetCursor')
        ->assertSet('cursor', null)
        ->assertSet('currentPage', 1);
});

it('applies an immediate search override even when draftSearch is still stale', function (): void {
    // Regression: Apply/Enter used to race wire:model.live.debounce so the
    // next filter operation could run against the previous draftSearch.
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $matchUser = User::factory()->patient()->create(['first_name' => 'OverrideMatch']);
    Patient::factory()->create(['user_id' => $matchUser->id, 'therapist_id' => $therapistProfile->user_id]);
    $otherUser = User::factory()->patient()->create(['first_name' => 'OtherPerson']);
    Patient::factory()->create(['user_id' => $otherUser->id, 'therapist_id' => $therapistProfile->user_id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->assertSet('draftSearch', '')
        ->call('applyFilters', 'OverrideMatch')
        ->assertSet('search', 'OverrideMatch')
        ->assertSet('draftSearch', 'OverrideMatch')
        ->assertSet('cursor', null)
        ->assertSet('currentPage', 1);

    expect(Livewire::test(PatientsList::class)
        ->call('applyFilters', 'OverrideMatch')
        ->get('totalCount'))->toBe(1);
});

it('keeps filtered results when advancing to the next cursor page', function (): void {
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    for ($i = 0; $i < 25; $i++) {
        $patientUser = User::factory()->patient()->create(['first_name' => 'PagedFilter'.$i]);
        Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $therapistProfile->user_id,
        ]);
    }

    $this->actingAs($user);

    $component = Livewire::test(PatientsList::class)
        ->call('applyFilters', 'PagedFilter');

    expect($component->get('totalCount'))->toBe(25);

    $next = $component->get('patients')->nextCursor()?->encode();
    expect($next)->not->toBeNull();

    $component->call('nextPage', $next)
        ->assertSet('currentPage', 2);

    expect($component->get('patients')->count())->toBe(5)
        ->and($component->get('totalCount'))->toBe(25)
        ->and($component->get('search'))->toBe('PagedFilter');
});

it('clears the cursor and resets currentPage when filters are applied', function (): void {
    // Cursors are keysets; the previous keyset is meaningless against a
    // new WHERE clause. applyFilters must rewind $cursor to null AND
    // $currentPage to 1 - otherwise the user stays mid-list.
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    Patient::factory()->count(25)->create(['therapist_id' => $therapistProfile->user_id]);

    $this->actingAs($user);

    $component = Livewire::test(PatientsList::class);

    $encodedNext = $component->get('patients')->nextCursor()->encode();
    $component->call('nextPage', $encodedNext)
        ->assertSet('cursor', $encodedNext)
        ->assertSet('currentPage', 2);

    $component->set('draftSearch', 'definitely-no-such-name')
        ->call('applyFilters')
        ->assertSet('cursor', null)
        ->assertSet('currentPage', 1);

    $component->set('draftSearch', '')->call('applyFilters');
    $encodedNext2 = $component->get('patients')->nextCursor()->encode();
    $component->call('nextPage', $encodedNext2)
        ->assertSet('cursor', $encodedNext2)
        ->assertSet('currentPage', 2);

    $component->call('applyFilters', null, 'closed')
        ->assertSet('cursor', null)
        ->assertSet('currentPage', 1)
        ->assertSet('caseStatusFilter', 'closed');
});

it('exposes a totalCount that respects the same filters as the row query', function (): void {
    // Drift between the rows query and the count query would print
    // wrong "of N" totals. The repository centralises the filter
    // builder so both queries see identical WHEREs; this test fences
    // that invariant against future copy-paste regressions.
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $activePatients = Patient::factory()->count(7)->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);
    foreach ($activePatients as $patient) {
        Injury::factory()->forPatient($patient)->create(['status' => 'active']);
    }

    Patient::factory()->count(3)->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);

    $otherTherapistUser = User::factory()->therapist()->create();
    $otherTherapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $otherTherapistUser->id]);
    Patient::factory()->count(4)->create(['therapist_id' => $otherTherapistProfile->user_id]);

    $this->actingAs($user);

    $component = Livewire::test(PatientsList::class);

    expect($component->get('totalCount'))->toBe(10);

    $component->set('caseStatusFilter', 'open');
    expect($component->get('totalCount'))->toBe(7);

    $component->set('caseStatusFilter', 'closed');
    expect($component->get('totalCount'))->toBe(3);

    $component->set('caseStatusFilter', 'all');
    expect($component->get('totalCount'))->toBe(10);
});

it('keeps caseloadCount stable while totalCount follows table filters', function (): void {
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $activePatients = Patient::factory()->count(4)->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);
    foreach ($activePatients as $patient) {
        Injury::factory()->forPatient($patient)->create(['status' => 'active']);
    }

    Patient::factory()->count(2)->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);

    $this->actingAs($user);

    $component = Livewire::test(PatientsList::class);

    expect($component->get('caseloadCount'))->toBe(6)
        ->and($component->get('totalCount'))->toBe(6);

    $component->call('applyFilters', null, 'open');

    expect($component->get('caseloadCount'))->toBe(6)
        ->and($component->get('totalCount'))->toBe(4);
});

it('serves filtered patient counts from cache on subsequent renders', function (): void {
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    Patient::factory()->count(10)->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class);

    DB::flushQueryLog();
    DB::enableQueryLog();

    Livewire::test(PatientsList::class);

    $filteredCountQueries = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(function (string $sql): bool {
            $normalized = strtolower($sql);

            return str_contains($normalized, 'count(')
                && str_contains($normalized, 'patients')
                && str_contains($normalized, 'users');
        })
        ->count();

    expect($filteredCountQueries)->toBe(0);
});

it('normalizes empty filter sentinels to all on apply', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->set('draftCaseStatusFilter', '')
        ->call('applyFilters')
        ->assertSet('caseStatusFilter', 'all');
});

it('round-trips URL query params q and case into filter props', function (): void {
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $match = Patient::factory()->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);
    $match->user->update([
        'first_name' => 'UrlRound',
        'last_name' => 'Trip',
    ]);
    Injury::factory()->forPatient($match)->create(['status' => 'active']);

    Patient::factory()->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);

    $this->actingAs($user);

    $component = Livewire::withQueryParams([
        'q' => 'UrlRound',
        'case' => 'open',
    ])->test(PatientsList::class);

    expect($component->get('search'))->toBe('UrlRound')
        ->and($component->get('caseStatusFilter'))->toBe('open')
        ->and($component->get('totalCount'))->toBe(1)
        ->and($component->get('caseloadCount'))->toBe(2);
});

it('does not narrow rows for a single-character search and shows the helper', function (): void {
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    Patient::factory()->count(3)->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->set('draftSearch', 'Z')
        ->call('applyFilters')
        ->assertSee('Type at least 2 characters to filter');

    $component = Livewire::test(PatientsList::class)
        ->set('draftSearch', 'Z')
        ->call('applyFilters');

    expect($component->get('totalCount'))->toBe(3);
});

it('re-queries the full list when search is cleared and applied', function (): void {
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $match = Patient::factory()->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);
    $match->user->update([
        'first_name' => 'PhysioEmpty',
        'last_name' => 'Match',
    ]);

    Patient::factory()->count(2)->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);

    $this->actingAs($user);

    $component = Livewire::test(PatientsList::class)
        ->set('draftSearch', 'PhysioEmpty')
        ->call('applyFilters');

    expect($component->get('totalCount'))->toBe(1);

    $component
        ->set('draftSearch', '')
        ->call('applyFilters');

    expect($component->get('totalCount'))->toBe(3)
        ->and($component->get('cursor'))->toBeNull()
        ->and($component->get('currentPage'))->toBe(1);
});

it('treats all case/account defaults as unrestricted and ANDs search with case status', function (): void {
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $activeMatch = Patient::factory()->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);
    $activeMatch->user->update([
        'first_name' => 'PhysioAnd',
        'last_name' => 'Active',
    ]);
    Injury::factory()->forPatient($activeMatch)->create(['status' => 'active']);

    $inactiveMatch = Patient::factory()->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);
    $inactiveMatch->user->update([
        'first_name' => 'PhysioAnd',
        'last_name' => 'Inactive',
    ]);

    $activeOther = Patient::factory()->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);
    $activeOther->user->update([
        'first_name' => 'OtherName',
        'last_name' => 'Active',
    ]);
    Injury::factory()->forPatient($activeOther)->create(['status' => 'active']);

    $this->actingAs($user);

    // Defaults / * -> all three.
    $defaults = Livewire::test(PatientsList::class)
        ->set('draftSearch', '*')
        ->call('applyFilters');

    expect($defaults->get('totalCount'))->toBe(3)
        ->and($defaults->get('caseStatusFilter'))->toBe('all');

    $openOnly = Livewire::test(PatientsList::class)
        ->set('draftSearch', '')
        ->call('applyFilters', null, 'open');

    expect($openOnly->get('totalCount'))->toBe(2);

    $anded = Livewire::test(PatientsList::class)
        ->set('draftSearch', 'PhysioAnd')
        ->call('applyFilters', null, 'open');

    expect($anded->get('totalCount'))->toBe(1);
    expect(collect($anded->get('patients')->items())->pluck('id')->all())
        ->toBe([$activeMatch->id]);
});

it('computes totalPages as ceil(totalCount / PER_PAGE) and stays in sync with currentPage', function (): void {
    // The "Page X of Y" footer indicator relies on totalPages rounding
    // up so a partial last page (e.g. 25 patients -> 2 pages, not 1.25)
    // is still counted. This test pins that arithmetic against a
    // realistic spread: 25 rows across PER_PAGE=20 -> 2 pages, with the
    // currentPage tracker stepping from 1 to 2 on nextPage. An empty
    // result set must yield totalPages = 0 so the footer (gated on
    // totalCount > 0) never renders "Page 1 of 0".
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    Patient::factory()->count(25)->create(['therapist_id' => $therapistProfile->user_id]);

    $this->actingAs($user);

    $component = Livewire::test(PatientsList::class);

    expect($component->get('totalCount'))->toBe(25)
        ->and($component->get('totalPages'))->toBe(2)
        ->and($component->get('currentPage'))->toBe(1);

    $encodedNext = $component->get('patients')->nextCursor()->encode();
    $component->call('nextPage', $encodedNext);

    expect($component->get('currentPage'))->toBe(2)
        ->and($component->get('totalPages'))->toBe(2);

    $component->set('draftSearch', 'definitely-no-such-name')
        ->call('applyFilters');

    expect($component->get('totalCount'))->toBe(0)
        ->and($component->get('totalPages'))->toBe(0)
        ->and($component->get('currentPage'))->toBe(1);
});
