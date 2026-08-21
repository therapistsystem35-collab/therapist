<?php

declare(strict_types=1);

use App\Console\Commands\CheckSubscriptionExpiryCommand;
use App\Console\Commands\SendSubscriptionExpiryWhatsAppCommand;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Settings\Interface\Services\IAdminSettingService;
use App\Domains\Subscriptions\Models\SubscriptionExpiryWhatsAppDelivery;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

final class RecordingSubscriptionExpiryWhatsAppChannel implements IMessageChannel
{
    /** @var list<MessageData> */
    public array $attempts = [];

    /** @var list<MessageData> */
    public array $sent = [];

    public ?string $failurePhone = null;

    public function send(MessageData $data): void
    {
        $this->attempts[] = $data;

        if ($data->to === $this->failurePhone) {
            throw new MessageDeliveryException('WhatsApp delivery failed: simulated provider failure');
        }

        $this->sent[] = $data;
    }
}

beforeEach(function (): void {
    Carbon::setTestNow('2026-07-22 10:15:00');
    config()->set(
        'services.twilio.whatsapp_subscription_expiry_template',
        'HX3714384b3731ffa26888e4694293d62a',
    );

    $this->channel = new RecordingSubscriptionExpiryWhatsAppChannel;
    $this->app->instance(IMessageChannel::class, $this->channel);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('sends the template with the therapist name inside the true under-24-hour window', function (): void {
    $user = User::factory()->therapist()->create([
        'first_name' => 'Maya',
        'last_name' => 'Haddad',
        'phone' => '+96170123456',
    ]);
    assignTherapistBasicAutomationPlan($user);
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addHours(23)->addMinutes(30),
    ]);

    $this->artisan(SendSubscriptionExpiryWhatsAppCommand::class)->assertSuccessful();

    expect($this->channel->sent)->toHaveCount(1)
        ->and($this->channel->sent[0]->to)->toBe('+96170123456')
        ->and($this->channel->sent[0]->variables)->toBe(['1' => 'Maya Haddad'])
        ->and($this->channel->sent[0]->contentSid)->toBe('HX3714384b3731ffa26888e4694293d62a');

    $delivery = SubscriptionExpiryWhatsAppDelivery::query()->first();

    expect($delivery)->not->toBeNull()
        ->and((int) $delivery->therapist_profile_id)->toBe((int) $profile->id)
        ->and($delivery->status)->toBe(SubscriptionExpiryWhatsAppDelivery::STATUS_SENT)
        ->and($delivery->sent_at)->not->toBeNull()
        ->and(AuditLog::query()
            ->where('action', 'therapist.subscription_expiry_whatsapp_sent')
            ->where('entity_id', $user->id)
            ->exists())->toBeTrue();
});

it('does not send at exactly 24 hours, in the 7-day window, or when past due', function (): void {
    $exactlyTwentyFourHours = User::factory()->therapist()->create();
    assignTherapistBasicAutomationPlan($exactlyTwentyFourHours);
    TherapistProfile::factory()->physicalTherapist()->for($exactlyTwentyFourHours)->create([
        'subscription_ends_at' => now()->addHours(24),
    ]);

    $sevenDayUser = User::factory()->therapist()->create();
    assignTherapistBasicAutomationPlan($sevenDayUser);
    TherapistProfile::factory()->physicalTherapist()->for($sevenDayUser)->create([
        'subscription_ends_at' => now()->addDays(7),
    ]);

    $pastDueUser = User::factory()->therapist()->create();
    assignTherapistBasicAutomationPlan($pastDueUser);
    TherapistProfile::factory()->physicalTherapist()->for($pastDueUser)->create([
        'subscription_ends_at' => now()->subMinute(),
    ]);

    $this->artisan(SendSubscriptionExpiryWhatsAppCommand::class)->assertSuccessful();

    expect($this->channel->attempts)->toBeEmpty()
        ->and(SubscriptionExpiryWhatsAppDelivery::query()->count())->toBe(0);
});

it('sends only once for the same therapist and captured expiry timestamp', function (): void {
    $user = User::factory()->therapist()->create();
    assignTherapistBasicAutomationPlan($user);
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addHours(23),
    ]);

    $this->artisan(SendSubscriptionExpiryWhatsAppCommand::class)->assertSuccessful();
    $this->artisan(SendSubscriptionExpiryWhatsAppCommand::class)->assertSuccessful();

    expect($this->channel->sent)->toHaveCount(1)
        ->and(SubscriptionExpiryWhatsAppDelivery::query()->count())->toBe(1)
        ->and(SubscriptionExpiryWhatsAppDelivery::query()->value('status'))
        ->toBe(SubscriptionExpiryWhatsAppDelivery::STATUS_SENT);
});

it('marks the delivery skipped and does not send when whatsapp reminders are disabled', function (): void {
    $user = User::factory()->therapist()->create([
        'first_name' => 'Maya',
        'last_name' => 'Haddad',
        'phone' => '+96170123456',
    ]);
    assignTherapistBasicAutomationPlan($user);
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addHours(23)->addMinutes(30),
    ]);

    app(IAdminSettingService::class)->getOrCreate()->forceFill([
        'whatsapp_reminders_enabled' => false,
    ])->save();

    $this->artisan(SendSubscriptionExpiryWhatsAppCommand::class)->assertSuccessful();

    $delivery = SubscriptionExpiryWhatsAppDelivery::query()->first();

    expect($this->channel->attempts)->toBeEmpty()
        ->and($this->channel->sent)->toBeEmpty()
        ->and($delivery)->not->toBeNull()
        ->and((int) $delivery->therapist_profile_id)->toBe((int) $profile->id)
        ->and($delivery->status)->toBe(SubscriptionExpiryWhatsAppDelivery::STATUS_SKIPPED)
        ->and($delivery->sent_at)->toBeNull()
        ->and(AuditLog::query()
            ->where('action', 'therapist.subscription_expiry_whatsapp_skipped_reminders_disabled')
            ->where('entity_id', $user->id)
            ->exists())->toBeTrue();
});

it('logs and isolates a delivery failure while other therapists and in-app alerts continue', function (): void {
    $logs = listenForLogBullEntries();
    User::factory()->admin()->create();

    $failingUser = User::factory()->therapist()->create([
        'first_name' => 'Failing',
        'last_name' => 'Therapist',
        'phone' => '+96170111111',
    ]);
    assignTherapistBasicAutomationPlan($failingUser);
    $failingProfile = TherapistProfile::factory()->physicalTherapist()->for($failingUser)->create([
        'subscription_ends_at' => now()->addHours(23),
    ]);

    $successfulUser = User::factory()->therapist()->create([
        'first_name' => 'Working',
        'last_name' => 'Therapist',
        'phone' => '+96170222222',
    ]);
    assignTherapistBasicAutomationPlan($successfulUser);
    $successfulProfile = TherapistProfile::factory()->physicalTherapist()->for($successfulUser)->create([
        'subscription_ends_at' => now()->addHours(23)->addMinutes(15),
    ]);

    $this->channel->failurePhone = '+96170111111';

    $this->artisan(SendSubscriptionExpiryWhatsAppCommand::class)->assertSuccessful();

    expect($this->channel->attempts)->toHaveCount(2)
        ->and($this->channel->sent)->toHaveCount(1)
        ->and($this->channel->sent[0]->to)->toBe('+96170222222')
        ->and(SubscriptionExpiryWhatsAppDelivery::query()
            ->where('therapist_profile_id', $failingProfile->id)
            ->value('status'))->toBe(SubscriptionExpiryWhatsAppDelivery::STATUS_FAILED)
        ->and(SubscriptionExpiryWhatsAppDelivery::query()
            ->where('therapist_profile_id', $successfulProfile->id)
            ->value('status'))->toBe(SubscriptionExpiryWhatsAppDelivery::STATUS_SENT);

    assertLogBullLogged($logs, 'therapist.subscription_expiry_whatsapp_failed');

    $this->artisan(CheckSubscriptionExpiryCommand::class)->assertSuccessful();

    expect(Notification::query()
        ->where('to_user_id', $failingUser->id)
        ->where('type', 'subscription_expiry_1d')
        ->exists())->toBeTrue()
        ->and(Notification::query()
            ->where('to_user_id', $successfulUser->id)
            ->where('type', 'subscription_expiry_1d')
            ->exists())->toBeTrue();
});
