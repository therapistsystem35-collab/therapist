<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// Scenarios G01, G02, G05 and B08: after the grace the account is read only.
function readOnlyTherapist(array $overrides = []): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->subDays(4),
        ...$overrides,
    ]);

    return $user->fresh();
}

/** @return list<array{0: string, 1: string}> */
function therapistWriteRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (LaravelRoute $route): bool => str_starts_with($route->uri(), 'api/physio/') || str_starts_with($route->uri(), 'physio-dashboard'))
        ->flatMap(fn (LaravelRoute $route) => collect($route->methods())
            ->intersect(['POST', 'PUT', 'PATCH', 'DELETE'])
            ->map(fn (string $method): array => [$method, $route->uri()]))
        ->values()
        ->all();
}

function stillAllowedWhenReadOnly(string $uri): bool
{
    return (bool) preg_match('#^(api/physio/(subscription(/cancel)?|settings/password|popups/[^/]+/dismiss|patients/search|exercises/active/(filter|preview)|calendar/view|ui-prefs/period|notifications/[^/]+/export-download)|physio-dashboard/(logout|exports/.+))$#', $uri);
}

function tableCounts(): array
{
    return collect(['users', 'patient_profiles', 'appointments', 'exercises', 'therapist_patients', 'patient_cases', 'treatment_sessions', 'therapist_locations'])
        ->filter(fn (string $table): bool => Schema::hasTable($table))
        ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()])
        ->all();
}

it('refuses every therapist write route while read only and changes nothing', function (): void {
    $user = readOnlyTherapist();
    $before = tableCounts();
    $routes = array_values(array_filter(therapistWriteRoutes(), fn (array $r): bool => ! stillAllowedWhenReadOnly($r[1])));

    expect(count($routes))->toBeGreaterThan(100);

    $wrong = [];
    foreach ($routes as [$method, $uri]) {
        $response = $this->actingAs($user)
            ->withHeader('Referer', config('app.url'))
            ->json($method, '/'.preg_replace('/\{[^}]+\}/', '1', $uri), []);

        if ($response->status() !== 403 || $response->json('message') !== TherapistSubscriptionGuard::blockedMessage()) {
            $wrong[] = "$method $uri -> {$response->status()}";
        }
    }

    expect($wrong)->toBe([])->and(tableCounts())->toBe($before);
});

it('lets a read only therapist view and search their data', function (string $method, string $path): void {
    $response = $this->actingAs(readOnlyTherapist())
        ->withHeader('Referer', config('app.url'))
        ->json($method, $path, []);

    expect($response->json('message'))->not->toBe(TherapistSubscriptionGuard::blockedMessage())
        ->and($response->status())->toBeLessThan(500)
        ->and($response->status())->not->toBe(403);
})->with([
    ['GET', '/api/physio/exercises'],
    ['GET', '/api/physio/subscription'],
    ['GET', '/api/physio/subscription/history'],
    ['POST', '/api/physio/patients/search'],
]);

it('serves the therapist pages to a read only therapist instead of redirecting', function (string $path): void {
    $this->actingAs(readOnlyTherapist())->get($path)->assertOk();
})->with(['/physio-dashboard', '/physio-dashboard/patients', '/physio-dashboard/settings']);

it('says the plan has ended in the therapist language', function (): void {
    expect(__('subscription.read_only', [], 'en'))->toBe('Your plan has ended. Renew to add or change records.')
        ->and(__('subscription.read_only', [], 'ar'))->not->toBe('subscription.read_only');
});

it('keeps full access through the grace and returns it at once after days are added', function (): void {
    $user = readOnlyTherapist(['subscription_ends_at' => now()->subDays(2)]);
    expect(TherapistSubscriptionGuard::isLockedOut($user))->toBeFalse();

    $user->therapistProfile->forceFill(['subscription_ends_at' => now()->subDays(4)])->save();
    $this->actingAs($user)->postJson('/api/physio/exercises', [])->assertForbidden();

    $user->therapistProfile->forceFill(['subscription_ends_at' => now()->addDays(30)])->save();
    $this->actingAs($user->fresh())->postJson('/api/physio/exercises', [])->assertStatus(422);
});

it('does not let a read only therapist delete notifications, but still lets them mark them read', function (): void {
    $user = readOnlyTherapist();
    $this->actingAs($user)->withHeader('Referer', config('app.url'));

    $this->deleteJson('/api/me/notifications', ['ids' => [(string) Str::uuid()]])->assertForbidden();
    $this->postJson('/api/me/notifications/read-all')->assertSuccessful();
});
