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

it('blocks the physio template library and editor', function (): void {
    $therapist = templateHoldTherapist();

    $this->actingAs($therapist)
        ->get(TemplatesList::getUrl(panel: 'physio'))
        ->assertForbidden();

    $this->actingAs($therapist)
        ->get(EditTemplate::getUrl(panel: 'physio'))
        ->assertForbidden();
});

it('renders templates in the physio sidebar as a ghost item with an upgrading badge', function (): void {
    $therapist = templateHoldTherapist();

    $html = $this->actingAs($therapist)
        ->get('/physio-dashboard/notifications')
        ->assertOk()
        ->getContent();

    $templatesUrl = TemplatesList::getUrl(panel: 'physio');

    expect($html)
        ->toContain('data-nav-ghost="upgrading"')
        ->toContain('aria-disabled="true"')
        ->toContain('tl-nav-upgrading-badge')
        ->toContain('Upgrading')
        ->toContain('>Templates</span>')
        ->not->toContain('href="'.$templatesUrl.'"');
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
