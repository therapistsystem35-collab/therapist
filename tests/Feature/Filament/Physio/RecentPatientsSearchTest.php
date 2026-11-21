<?php

declare(strict_types=1);

use App\Core\Filament\DTO\PanelSearchPageData;
use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Services\DailyBriefingSeenStore;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Dashboard;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Patients\Pages\PatientCaseDocuments;
use App\Filament\Physio\Patients\Pages\PatientMedicalHistory;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use App\Filament\Physio\Patients\Pages\PatientSubjectiveInfo;
use Livewire\Livewire;

function rpsPhysio(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function rpsKeyFor(User $therapist): string
{
    return 'physio.recent_patients.'.$therapist->id;
}

/** @return array<string, string> */
function rpsQueryFor(string $page, Patient $patient): array
{
    $query = ['patient_id' => EncryptedId::encode((int) $patient->id)];

    if (in_array($page, [PatientCaseDetail::class, PatientCaseDocuments::class], true)) {
        $case = Injury::factory()->forPatient($patient)->create(['status' => 'active']);
        $query['case_id'] = EncryptedId::encode((int) $case->id);
    }

    return $query;
}

dataset('recent patient pages', [
    'profile' => PatientProfile::class,
    'subjective info' => PatientSubjectiveInfo::class,
    'medical history' => PatientMedicalHistory::class,
    'case detail' => PatientCaseDetail::class,
    'case documents' => PatientCaseDocuments::class,
]);

it('records the patient when a patient page mounts', function (string $page): void {
    $therapist = rpsPhysio();
    $patient = makePatient((int) $therapist->id);
    $this->actingAs($therapist);

    Livewire::withQueryParams(rpsQueryFor($page, $patient))
        ->test($page)
        ->assertSuccessful();

    expect(session(rpsKeyFor($therapist)))->toBe([(int) $patient->id]);
})->with('recent patient pages');

it('does not re-record on Livewire updates of the same page', function (string $page): void {
    $therapist = rpsPhysio();
    $patient = makePatient((int) $therapist->id);
    $later = makePatient((int) $therapist->id);
    $this->actingAs($therapist);

    $component = Livewire::withQueryParams(rpsQueryFor($page, $patient))->test($page);

    // Another patient opened since: a re-record would move this one back to the front.
    session([rpsKeyFor($therapist) => [(int) $later->id, (int) $patient->id]]);

    $component->call('$refresh')->assertSuccessful();

    expect(session(rpsKeyFor($therapist)))->toBe([(int) $later->id, (int) $patient->id]);
})->with('recent patient pages');

it('does not re-record on a save', function (): void {
    $therapist = rpsPhysio();
    $patient = makePatient((int) $therapist->id);
    $later = makePatient((int) $therapist->id);
    $this->actingAs($therapist);

    $component = Livewire::withQueryParams(rpsQueryFor(PatientMedicalHistory::class, $patient))
        ->test(PatientMedicalHistory::class);

    session([rpsKeyFor($therapist) => [(int) $later->id, (int) $patient->id]]);

    $component
        ->call('editSleepPattern')
        ->set('sleepPatternForm', 'Wakes twice a night')
        ->call('saveSleepPattern')
        ->assertHasNoErrors();

    expect($patient->fresh()->sleep_pattern)->toBe('Wakes twice a night')
        ->and(session(rpsKeyFor($therapist)))->toBe([(int) $later->id, (int) $patient->id]);
});

it('records nothing when access to the patient is refused', function (): void {
    $therapist = rpsPhysio();
    $foreign = makePatient((int) rpsPhysio()->id);

    $this->actingAs($therapist)
        ->get(PatientProfile::getUrl(['patient_id' => EncryptedId::encode((int) $foreign->id)], panel: 'physio'))
        ->assertForbidden();

    expect(session()->has(rpsKeyFor($therapist)))->toBeFalse();
});

it('returns the recent patients as JSON, newest first', function (): void {
    $therapist = rpsPhysio();
    $first = makePatient((int) $therapist->id);
    $second = makePatient((int) $therapist->id);
    $second->user->forceFill(['first_name' => 'Omar', 'middle_name' => null, 'last_name' => 'Khalil'])->save();
    $second->forceFill(['file_no' => 'F-7'])->save();

    $this->actingAs($therapist);
    foreach ([$first, $second] as $patient) {
        $this->get(PatientProfile::getUrl(['patient_id' => EncryptedId::encode((int) $patient->id)], panel: 'physio'))
            ->assertOk();
    }

    $response = $this->getJson(route('physio.api.recent-patients'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', (int) $second->id)
        ->assertJsonPath('data.0.name', 'Omar Khalil')
        ->assertJsonPath('data.0.initials', 'OK')
        ->assertJsonPath('data.0.file_no', 'F-7')
        ->assertJsonPath('data.1.id', (int) $first->id);

    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->json('data.0.url'))->toContain('/physio-dashboard/patients/profile?patient_id=');
});

it('keeps the recent patients endpoint Physio only', function (): void {
    $this->getJson(route('physio.api.recent-patients'))->assertUnauthorized();

    $this->actingAs(User::factory()->admin()->create())
        ->getJson(route('physio.api.recent-patients'))
        ->assertForbidden();

    $this->actingAs(User::factory()->patient()->create())
        ->getJson(route('physio.api.recent-patients'))
        ->assertForbidden();
});

it('starts empty after logout and login as a different therapist', function (): void {
    $first = rpsPhysio();
    $second = rpsPhysio();
    $patient = makePatient((int) $first->id);

    $this->actingAs($first)
        ->get(PatientProfile::getUrl(['patient_id' => EncryptedId::encode((int) $patient->id)], panel: 'physio'))
        ->assertOk();
    expect(session(rpsKeyFor($first)))->toBe([(int) $patient->id]);

    $this->post(route('filament.physio.auth.logout'))->assertRedirect();
    $this->assertGuest();
    expect(session()->has(rpsKeyFor($first)))->toBeFalse();

    $this->post(route('login.store'), withTurnstile([
        'email' => $second->email,
        'password' => 'password',
    ]))->assertRedirect('/physio-dashboard');
    $this->assertAuthenticatedAs($second);

    $this->getJson(route('physio.api.recent-patients'))
        ->assertOk()
        ->assertExactJson(['data' => []]);
});

it('adds the recent patients hook to the Physio search only', function (): void {
    $physioHtml = $this->actingAs(rpsPhysio())
        ->get('/physio-dashboard')
        ->assertOk()
        ->getContent();

    expect($physioHtml)
        ->toContain('recentPatientsUrl: ')
        ->toContain(str_replace('/', '\\/', route('physio.api.recent-patients')))
        ->toContain('panel-page-search__recent')
        ->toContain('Recent patients');
});

// Separate test: within one test Filament keeps the first panel's render hooks.
it('leaves the Admin search without the recent patients hook', function (): void {
    $adminHtml = $this->actingAs(User::factory()->admin()->create())
        ->get('/admin-dashboard')
        ->assertOk()
        ->getContent();

    // The shared Alpine script mentions recentPatientsUrl on every panel; the Admin x-data must not pass it.
    preg_match('/x-data="panelPageSearch\((.*?)\)"/s', $adminHtml, $adminSearch);

    expect($adminHtml)->toContain('admin-laralcn-shell')
        ->and($adminSearch[1] ?? null)->toStartWith('{ pages: ')
        ->and($adminSearch[1])->not->toContain('recentPatientsUrl')
        ->and($adminHtml)->not->toContain('panel-page-search__recent')
        ->and($adminHtml)->not->toContain('physio-api\/recent-patients')
        ->and($adminHtml)->not->toContain('physio-api/recent-patients');
});

it('renders the shared search markup byte for byte as before when no recent url is passed', function (): void {
    $pages = [
        new PanelSearchPageData('Dashboard', 'https://example.test/admin', null, 'heroicon-o-home'),
        new PanelSearchPageData('Patients', 'https://example.test/admin/patients', 'Clinical', null),
    ];

    $html = view('filament.shared.panel-page-search', ['pages' => $pages, 'panelId' => 'admin'])->render();

    // Fixture captured from the partial before the recent patients change.
    expect($html)->toBe(file_get_contents(base_path('tests/Fixtures/panel-page-search/admin-search.html')));
});

it('loads modal-draft.js in the head of every physio page, including ones that never used it', function (): void {
    $therapist = rpsPhysio();
    $this->actingAs($therapist);
    app(DailyBriefingSeenStore::class)->markSeenToday((int) $therapist->id);

    $html = $this->get(Dashboard::getUrl(panel: 'physio'))
        ->assertOk()
        ->getContent();

    $head = (string) strstr($html, '</head>', true);

    expect($head)->toContain('js/filament/filament/modal-draft.js')
        ->and(substr_count($html, 'js/filament/filament/modal-draft.js'))->toBe(1);
});
