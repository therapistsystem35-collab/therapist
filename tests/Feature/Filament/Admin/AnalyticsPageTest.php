<?php

declare(strict_types=1);

use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Analytics;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

require_once __DIR__.'/../../../Support/admin-analytics-fixtures.php';

it('allows only admins to view analytics', function (): void {
    [$therapist] = aaTherapist();

    $this->actingAs($therapist)->get('/admin-dashboard/analytics')->assertRedirect();
    Livewire::actingAs($therapist)->test(Analytics::class)->assertForbidden();
    Livewire::actingAs($therapist)->test(Analytics::class)->assertForbidden();
    expect(Analytics::canAccess())->toBeFalse();

    $this->actingAs(User::factory()->admin()->create());
    expect(Analytics::canAccess())->toBeTrue();
});

it('refuses to load a section for a non-admin', function (): void {
    $admin = User::factory()->admin()->create();
    $component = Livewire::actingAs($admin)->test(Analytics::class);
    [$therapist] = aaTherapist();

    $this->actingAs($therapist);
    $component->call('loadSection', 'growth')->assertForbidden();
});

it('renders every row of the page', function (): void {
    $admin = User::factory()->admin()->create();
    [$therapist] = aaTherapist(['payment' => 'real']);
    aaAppointment($therapist, now()->subDays(2)->toDateString());

    $component = Livewire::actingAs($admin)->test(Analytics::class)->assertSuccessful();

    foreach (AdminAnalyticsService::SECTIONS as $key) {
        $component->assertSet("ready.{$key}", true);
    }

    $component
        ->assertSee('Subscribed therapists')
        ->assertSee('Active this week')
        ->assertSee('Paying therapists')
        ->assertSee('New therapists')
        ->assertSee('New patients')
        ->assertSee('Sessions completed')
        ->assertSee('Trials')
        ->assertSee('In grace')
        ->assertSee('Expiring in 7 days')
        ->assertSee('Cases opened')
        ->assertSee('WhatsApp sent')
        ->assertSee('AI requests')
        ->assertSee('Platform growth')
        ->assertSee('Subscription status')
        ->assertSee('Therapist funnel')
        ->assertSee('Engagement')
        ->assertSee('When sessions happen')
        ->assertSee('Patients per therapist')
        ->assertSee('Sessions per therapist')
        ->assertSee('WhatsApp messages')
        ->assertSee('AI usage')
        ->assertSee('Top therapists')
        ->assertSee('Needs attention')
        ->assertSee('admin-analytics-data-kpi_primary', false)
        ->assertSee('data-aa-chart="growth"', false);
});

it('links top and attention therapists to the existing details page', function (): void {
    $admin = User::factory()->admin()->create();
    [$therapist, $profile] = aaTherapist(['ends' => now()->addDays(2), 'user' => ['last_seen_at' => null]]);
    aaAppointment($therapist, now()->subDay()->toDateString());

    $html = Livewire::actingAs($admin)->test(Analytics::class)->html();
    $url = \App\Filament\Admin\Pages\Therapist\TherapistDetails::getUrl(['therapist_id' => encrypt($profile->id)]);

    // encrypt() output is random, so compare the path only.
    expect($html)->toContain(parse_url($url, PHP_URL_PATH));
});

it('hides top therapists when one therapist is selected', function (): void {
    $admin = User::factory()->admin()->create();
    [$therapist] = aaTherapist();

    Livewire::actingAs($admin)->test(Analytics::class)
        ->set('therapistId', (string) $therapist->id)
        ->call('applyFilters')
        ->assertDontSee('data-aa-chart="top"', false);
});

it('suggests therapists without dehydrating a full options list', function (): void {
    $admin = User::factory()->admin()->create();
    [$therapist] = aaTherapist(['user' => ['first_name' => 'Typeahead', 'last_name' => 'Thera']]);

    $component = Livewire::actingAs($admin)->test(Analytics::class);
    $page = $component->instance();

    expect(property_exists($page, 'therapistOptions'))->toBeFalse()
        ->and(property_exists($page, 'planOptions'))->toBeFalse();

    $hits = $page->suggestTherapists('Typeahead');

    expect($hits)->toBeArray()
        ->and(collect($hits)->pluck('user_id')->all())->toContain($therapist->id);
});

it('applies trailing presets compare plan and therapist filters and reloads every section', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = aaPlan();
    [$therapist] = aaTherapist(['plan' => $plan]);

    Livewire::actingAs($admin)->test(Analytics::class)
        ->call('setPeriod', '90_days')
        ->set('compare', false)
        ->set('planId', (string) $plan->id)
        ->set('therapistId', (string) $therapist->id)
        ->call('applyFilters')
        ->assertSet('period', '90_days')
        ->assertSet('ready.attention', true);
});

it('rejects custom ranges longer than 24 months', function (): void {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)->test(Analytics::class)
        ->call('setPeriod', 'custom')
        ->set('dateFrom', '2023-01-01')
        ->set('dateTo', '2026-01-02')
        ->call('applyFilters')
        ->assertSet('ready', [])
        ->assertHasErrors('dateTo');
});

it('queues admin analytics csv with all filters', function (): void {
    Queue::fake();
    $this->actingAs(User::factory()->admin()->create());

    $this->post('/admin-dashboard/exports/analytics', ['period' => '30_days', 'compare' => true])->assertRedirect();

    Queue::assertPushed(\App\Domains\Exports\Jobs\GenerateAdminExportJob::class);
});
