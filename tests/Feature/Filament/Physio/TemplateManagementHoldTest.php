<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\TemplatesList;
use App\Filament\Physio\Templates\EditTemplate;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;

function templateHoldTherapist(): User
{
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(14),
    ]);

    return $therapist;
}

it('allows the physio template library and editor', function (): void {
    $this->withoutVite();

    $therapist = templateHoldTherapist();

    $this->actingAs($therapist)
        ->get(TemplatesList::getUrl(panel: 'physio'))
        ->assertOk();

    $this->actingAs($therapist)
        ->get(EditTemplate::getUrl(panel: 'physio'))
        ->assertOk();
});

it('renders templates in the physio sidebar as a working link', function (): void {
    $this->withoutVite();

    config(['theralink.react_preview' => false]);
    $therapist = templateHoldTherapist();

    $html = $this->actingAs($therapist)
        ->get('/physio-dashboard/notifications')
        ->assertOk()
        ->getContent();

    $templatesUrl = TemplatesList::getUrl(panel: 'physio');

    expect($html)
        ->toContain('href="'.$templatesUrl.'"')
        ->toContain('>Templates</span>')
        ->not->toContain('data-nav-ghost="upgrading"')
        ->not->toContain('tl-nav-upgrading-badge');
});

it('renders a ghost templates item from the shared sidebar when the nav item has no url', function (): void {
    $html = view('filament.shared.laralcn.sidebar-nav-groups', [
        'panelId' => 'physio',
        'navGroups' => [
            NavigationGroup::make('Clinical')->items([
                NavigationItem::make('Templates')
                    ->badge('Upgrading')
                    ->extraAttributes(['data-nav-ghost' => 'upgrading']),
                NavigationItem::make('Patients')->url('/physio-dashboard/patients'),
            ]),
        ],
    ])->render();

    $templatesPosition = strpos($html, 'data-nav-ghost="upgrading"');
    $badgePosition = strpos($html, 'tl-nav-upgrading-badge');
    $patientsPosition = strpos($html, 'href="/physio-dashboard/patients"');

    expect($templatesPosition)->not->toBeFalse()
        ->and($badgePosition)->not->toBeFalse()
        ->and($patientsPosition)->not->toBeFalse()
        ->and($html)->toContain('>Templates</span>')
        ->and($html)->toContain('Upgrading')
        ->and($html)->not->toContain('href=""')
        ->and($templatesPosition)->toBeLessThan($patientsPosition);
});
