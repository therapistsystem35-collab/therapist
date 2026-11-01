<?php

declare(strict_types=1);

use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Users\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'services.whatsapp_provider' => 'meta',
        'services.meta_whatsapp.access_token' => 'test-system-user-token',
        'services.meta_whatsapp.phone_number_id' => '1448175831706017',
        'services.meta_whatsapp.base_url' => 'https://graph.facebook.com',
        'services.meta_whatsapp.api_version' => 'v26.0',
    ]);
    User::factory()->admin()->create();
});

function qualityGraph(string $rating): void
{
    Http::fake(['graph.facebook.com/*' => Http::response(['quality_rating' => $rating, 'id' => '1448175831706017'])]);
}

function qualityAlerts(): int
{
    return Notification::query()->where('type', SystemNotificationType::WHATSAPP_QUALITY_DROPPED->value)->count();
}

it('reads the quality rating with a read-only GET and stores it', function (): void {
    qualityGraph('GREEN');

    $this->artisan('whatsapp:check-quality')->expectsOutputToContain('Quality rating: GREEN')->assertSuccessful();

    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && $request->url() === 'https://graph.facebook.com/v26.0/1448175831706017?fields=quality_rating');
    expect(app(AdminSettingService::class)->whatsAppQualityRating())->toBe('GREEN')
        ->and(qualityAlerts())->toBe(0);
});

it('alerts the admin when quality drops', function (string $from, string $to): void {
    app(AdminSettingService::class)->recordWhatsAppQualityRating($from);
    qualityGraph($to);

    $this->artisan('whatsapp:check-quality')->assertSuccessful();

    $alert = Notification::query()->where('type', SystemNotificationType::WHATSAPP_QUALITY_DROPPED->value)->sole();
    expect($alert->message)->toContain($to)->toContain($from);
})->with([
    'GREEN to YELLOW' => ['GREEN', 'YELLOW'],
    'GREEN to RED' => ['GREEN', 'RED'],
    'YELLOW to RED' => ['YELLOW', 'RED'],
]);

it('does not alert when quality holds or recovers', function (string $from, string $to): void {
    app(AdminSettingService::class)->recordWhatsAppQualityRating($from);
    qualityGraph($to);

    $this->artisan('whatsapp:check-quality')->assertSuccessful();

    expect(qualityAlerts())->toBe(0)
        ->and(app(AdminSettingService::class)->whatsAppQualityRating())->toBe($to);
})->with([
    'RED to GREEN' => ['RED', 'GREEN'],
    'YELLOW to GREEN' => ['YELLOW', 'GREEN'],
    'GREEN to GREEN' => ['GREEN', 'GREEN'],
    'GREEN to UNKNOWN' => ['GREEN', 'UNKNOWN'],
]);

it('does nothing unless the provider is meta', function (): void {
    config(['services.whatsapp_provider' => 'twilio']);
    Http::fake();

    $this->artisan('whatsapp:check-quality')->assertSuccessful();

    Http::assertNothingSent();
    expect(app(AdminSettingService::class)->whatsAppQualityRating())->toBeNull();
});

it('is scheduled hourly', function (): void {
    $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'whatsapp:check-quality'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 * * * *');
});
