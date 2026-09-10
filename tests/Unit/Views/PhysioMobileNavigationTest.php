<?php

declare(strict_types=1);

use App\Filament\Physio\Pages\Dashboard;
use App\Filament\Physio\Pages\PatientsList;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Illuminate\Http\Request;

uses(Tests\TestCase::class);

it('keeps unavailable destinations out of both mobile navigation surfaces', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('physio'));
    $dashboardUrl = Dashboard::getUrl(panel: 'physio');
    $html = view('filament.physio.laralcn.mobile-nav', [
        'dashboardUrl' => $dashboardUrl,
        'logoutUrl' => '/logout',
        'navGroups' => [NavigationGroup::make()->items([
            NavigationItem::make('Dashboard')->url($dashboardUrl),
            NavigationItem::make('Patients')->url(PatientsList::getUrl(panel: 'physio'))->hidden(),
            NavigationItem::make('Income')->url('/restricted-income')->hidden(),
            NavigationItem::make('Subscription')->url('/subscription'),
        ])],
    ])->render();

    expect($html)->toContain('Home', 'Subscription')
        ->not->toContain('>Patients<', '/restricted-income');
});

it('keeps Patients active when viewing a nested patient record', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('physio'));
    $patientsUrl = PatientsList::getUrl(panel: 'physio');
    $this->app->instance('request', Request::create($patientsUrl.'/42'));
    $html = view('filament.physio.laralcn.mobile-nav', [
        'dashboardUrl' => Dashboard::getUrl(panel: 'physio'),
        'logoutUrl' => '/logout',
        'navGroups' => [NavigationGroup::make()->items([
            NavigationItem::make('Patients')->url($patientsUrl),
        ])],
    ])->render();

    $document = new DOMDocument;
    @$document->loadHTML($html);
    $xpath = new DOMXPath($document);
    expect($xpath->query('//nav[@aria-label="Mobile navigation"]/a[@aria-current="page"]')->length)->toBe(1)
        ->and(trim($xpath->query('//a[@aria-current="page"]/span')->item(0)->textContent))->toBe('Patients');
});
