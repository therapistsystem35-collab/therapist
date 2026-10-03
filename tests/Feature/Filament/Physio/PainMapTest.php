<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\PainPoint;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use Livewire\Livewire;

function painMapTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function painMapFixture(array $caseOverrides = []): array
{
    $user = painMapTherapist();
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create($caseOverrides);

    return compact('user', 'patient', 'case');
}

function painMapQueryParams(array $fixture): array
{
    return [
        'patient_id' => EncryptedId::encode((int) $fixture['patient']->id),
        'case_id' => EncryptedId::encode((int) $fixture['case']->id),
    ];
}

describe('Pain map thumbnail', function (): void {
    it('shows the empty state when no points have been saved', function (): void {
        $fixture = painMapFixture();
        $this->actingAs($fixture['user']);

        Livewire::withQueryParams(painMapQueryParams($fixture))
            ->test(PatientCaseDetail::class)
            ->assertSuccessful()
            ->assertSee('Not yet assessed')
            ->assertDontSee('Images/pain_image.png', false)
            ->assertSeeHtml('Images/pain_image-thumb.avif')
            ->assertSeeHtml('Images/pain_image-thumb.webp')
            ->assertSeeHtml('type="image/avif"')
            ->assertSeeHtml('type="image/webp"')
            ->assertSeeHtml('loading="lazy"')
            ->assertSeeHtml('pcd-pain-map-thumb__image');
    });

    it('shows the populated label and renders saved dots', function (): void {
        $fixture = painMapFixture();
        PainPoint::query()->create([
            'injury_id' => $fixture['case']->id,
            'x' => 0.4,
            'y' => 0.3,
            'severity' => 'severe',
        ]);
        $this->actingAs($fixture['user']);

        Livewire::withQueryParams(painMapQueryParams($fixture))
            ->test(PatientCaseDetail::class)
            ->assertSuccessful()
            ->assertSee('Pain map')
            ->assertDontSee('Not yet assessed')
            ->assertSeeHtml('pcd-pain-map-marker--severe')
            ->assertSeeHtml('--pm-left: 40%')
            ->assertSeeHtml('--pm-top: 30%');
    });
});

describe('Pain map artwork consistency', function (): void {
    it('renders thumbnail and editor markers at identical relative positions', function (): void {
        $fixture = painMapFixture();
        PainPoint::query()->create([
            'injury_id' => $fixture['case']->id,
            'x' => 0.25,
            'y' => 0.35,
            'severity' => 'mild',
        ]);
        $this->actingAs($fixture['user']);

        $html = Livewire::withQueryParams(painMapQueryParams($fixture))
            ->test(PatientCaseDetail::class)
            ->call('openPainMapModal')
            ->html();

        expect($html)
            ->toContain('pcd-pain-map-thumb__image')
            ->toContain('pcd-pain-map-editor__image')
            ->toContain('Images/pain_image.png')
            ->toContain('Images/pain_image.avif')
            ->toContain('Images/pain_image.webp')
            ->toContain('id="pain-map-image"')
            ->toContain('--pm-left: 25%')
            ->toContain('--pm-top: 35%');
    });
});

describe('Pain map click handler wiring', function (): void {
    it('renders production overlay markup inside an x-on:click.stop dialog', function (): void {
        $fixture = painMapFixture();
        $this->actingAs($fixture['user']);

        Livewire::withQueryParams(painMapQueryParams($fixture))
            ->test(PatientCaseDetail::class)
            ->call('openPainMapModal')
            ->assertSeeHtml('x-on:click.stop')
            ->assertSeeHtml('id="pain-map-overlay"')
            ->assertSeeHtml('id="pain-map-image"')
            ->assertSeeHtml('class="pcd-pain-map-editor__markers"')
            ->assertSeeHtml('Images/pain_image.avif')
            ->assertSeeHtml('Images/pain_image.webp')
            ->assertSeeHtml('Images/pain_image.png');
    });

    it('increments the marked-point count when addPoint is invoked after opening the modal', function (): void {
        $fixture = painMapFixture();
        $this->actingAs($fixture['user']);

        Livewire::withQueryParams(painMapQueryParams($fixture))
            ->test(PatientCaseDetail::class)
            ->call('openPainMapModal')
            ->assertSee('0 points marked')
            ->call('addPoint', 0.42, 0.58, 'moderate')
            ->assertSet('painMapPoints', [
                ['x' => 0.42, 'y' => 0.58, 'severity' => 'moderate'],
            ])
            ->call('savePainMap')
            ->assertNotified();

        expect(PainPoint::query()->where('injury_id', $fixture['case']->id)->count())->toBe(1);

        Livewire::withQueryParams(painMapQueryParams($fixture))
            ->test(PatientCaseDetail::class)
            ->assertSeeHtml('--pm-left: 42%')
            ->assertSeeHtml('--pm-top: 58%')
            ->call('openPainMapModal')
            ->assertSee('1 point marked')
            ->assertSet('painMapPoints', [
                ['x' => 0.42, 'y' => 0.58, 'severity' => 'moderate'],
            ]);
    });
});

describe('Pain map editor round trip', function (): void {
    it('opens with existing points, saves a new set, and reloads with the same points', function (): void {
        $fixture = painMapFixture();
        $this->actingAs($fixture['user']);

        $component = Livewire::withQueryParams(painMapQueryParams($fixture))
            ->test(PatientCaseDetail::class)
            ->call('openPainMapModal')
            ->assertSet('showPainMapModal', true)
            ->assertSet('painMapPoints', [])
            ->call('addPoint', 0.25, 0.35, 'mild')
            ->call('addPoint', 0.6, 0.7, 'severe')
            ->assertSet('painMapPoints', [
                ['x' => 0.25, 'y' => 0.35, 'severity' => 'mild'],
                ['x' => 0.6, 'y' => 0.7, 'severity' => 'severe'],
            ])
            ->call('savePainMap')
            ->assertSet('showPainMapModal', false)
            ->assertNotified();

        expect(PainPoint::query()->where('injury_id', $fixture['case']->id)->count())->toBe(2);

        // Reload — a fresh component mount must render the same saved points.
        Livewire::withQueryParams(painMapQueryParams($fixture))
            ->test(PatientCaseDetail::class)
            ->call('openPainMapModal')
            ->assertSet('painMapPoints', [
                ['x' => 0.25, 'y' => 0.35, 'severity' => 'mild'],
                ['x' => 0.6, 'y' => 0.7, 'severity' => 'severe'],
            ]);
    });

    it('clears all points without persisting until save is called', function (): void {
        $fixture = painMapFixture();
        PainPoint::query()->create([
            'injury_id' => $fixture['case']->id,
            'x' => 0.5,
            'y' => 0.5,
            'severity' => 'mild',
        ]);
        $this->actingAs($fixture['user']);

        Livewire::withQueryParams(painMapQueryParams($fixture))
            ->test(PatientCaseDetail::class)
            ->call('openPainMapModal')
            ->assertSet('painMapPoints', [
                ['x' => 0.5, 'y' => 0.5, 'severity' => 'mild'],
            ])
            ->call('clearPainMapPoints')
            ->assertSet('painMapPoints', []);

        // clearPainMapPoints only touches component state — nothing is
        // persisted until savePainMap runs.
        expect(PainPoint::query()->where('injury_id', $fixture['case']->id)->count())->toBe(1);

        Livewire::withQueryParams(painMapQueryParams($fixture))
            ->test(PatientCaseDetail::class)
            ->call('openPainMapModal')
            ->call('clearPainMapPoints')
            ->call('savePainMap');

        expect(PainPoint::query()->where('injury_id', $fixture['case']->id)->count())->toBe(0);
    });

    it('rejects an out-of-range point via the correct error path, not a silent no-op', function (): void {
        $fixture = painMapFixture();
        $this->actingAs($fixture['user']);

        Livewire::withQueryParams(painMapQueryParams($fixture))
            ->test(PatientCaseDetail::class)
            ->call('openPainMapModal')
            ->call('addPoint', 1.5, 0.5, 'mild')
            ->call('savePainMap')
            ->assertNotified();

        expect(PainPoint::query()->where('injury_id', $fixture['case']->id)->count())->toBe(0);
    });
});

describe('Pain map undo', function (): void {
    it('removes only the most recently added point', function (): void {
        $fixture = painMapFixture();
        $this->actingAs($fixture['user']);

        Livewire::withQueryParams(painMapQueryParams($fixture))
            ->test(PatientCaseDetail::class)
            ->call('openPainMapModal')
            ->call('addPoint', 0.1, 0.1, 'mild')
            ->call('addPoint', 0.2, 0.2, 'moderate')
            ->call('addPoint', 0.3, 0.3, 'severe')
            ->call('undoLastPoint')
            ->assertSet('painMapPoints', [
                ['x' => 0.1, 'y' => 0.1, 'severity' => 'mild'],
                ['x' => 0.2, 'y' => 0.2, 'severity' => 'moderate'],
            ]);
    });

    it('is a no-op when there are no points to undo', function (): void {
        $fixture = painMapFixture();
        $this->actingAs($fixture['user']);

        Livewire::withQueryParams(painMapQueryParams($fixture))
            ->test(PatientCaseDetail::class)
            ->call('openPainMapModal')
            ->assertSet('painMapPoints', [])
            ->call('undoLastPoint')
            ->assertSet('painMapPoints', []);
    });

    it('blocks undo on a closed case via the correct error path', function (): void {
        $fixture = painMapFixture(['status' => 'closed', 'end_date' => now()]);
        PainPoint::query()->create([
            'injury_id' => $fixture['case']->id,
            'x' => 0.5,
            'y' => 0.5,
            'severity' => 'mild',
        ]);
        $this->actingAs($fixture['user']);

        Livewire::withQueryParams(painMapQueryParams($fixture))
            ->test(PatientCaseDetail::class)
            ->call('openPainMapModal')
            ->assertSet('painMapPoints', [
                ['x' => 0.5, 'y' => 0.5, 'severity' => 'mild'],
            ])
            ->call('undoLastPoint')
            ->assertSet('painMapPoints', [
                ['x' => 0.5, 'y' => 0.5, 'severity' => 'mild'],
            ])
            ->assertNotified();

        expect(PainPoint::query()->where('injury_id', $fixture['case']->id)->count())->toBe(1);
    });
});

describe('Pain map closed-case guard', function (): void {
    it('still opens the modal in read-only mode on a closed case', function (): void {
        $fixture = painMapFixture(['status' => 'closed', 'end_date' => now()]);
        PainPoint::query()->create([
            'injury_id' => $fixture['case']->id,
            'x' => 0.5,
            'y' => 0.5,
            'severity' => 'mild',
        ]);
        $this->actingAs($fixture['user']);

        Livewire::withQueryParams(painMapQueryParams($fixture))
            ->test(PatientCaseDetail::class)
            ->call('openPainMapModal')
            ->assertSet('showPainMapModal', true)
            ->assertSee('the pain map is read-only')
            ->assertSeeHtml('pcd-pain-map-editor__canvas is-readonly');
    });

    it('blocks addPoint on a closed case via the correct error path', function (): void {
        $fixture = painMapFixture(['status' => 'closed', 'end_date' => now()]);
        $this->actingAs($fixture['user']);

        Livewire::withQueryParams(painMapQueryParams($fixture))
            ->test(PatientCaseDetail::class)
            ->call('openPainMapModal')
            ->call('addPoint', 0.5, 0.5, 'mild')
            ->assertSet('painMapPoints', [])
            ->assertNotified();
    });

    it('blocks clearPainMapPoints on a closed case', function (): void {
        $fixture = painMapFixture(['status' => 'closed', 'end_date' => now()]);
        PainPoint::query()->create([
            'injury_id' => $fixture['case']->id,
            'x' => 0.5,
            'y' => 0.5,
            'severity' => 'mild',
        ]);
        $this->actingAs($fixture['user']);

        Livewire::withQueryParams(painMapQueryParams($fixture))
            ->test(PatientCaseDetail::class)
            ->call('openPainMapModal')
            ->call('clearPainMapPoints')
            ->assertNotified();

        expect(PainPoint::query()->where('injury_id', $fixture['case']->id)->count())->toBe(1);
    });

    it('blocks savePainMap on a closed case and does not persist anything', function (): void {
        $fixture = painMapFixture(['status' => 'closed', 'end_date' => now()]);
        $this->actingAs($fixture['user']);

        Livewire::withQueryParams(painMapQueryParams($fixture))
            ->test(PatientCaseDetail::class)
            ->call('openPainMapModal')
            ->call('savePainMap')
            ->assertNotified();

        expect(PainPoint::query()->where('injury_id', $fixture['case']->id)->count())->toBe(0);
    });
});
