<?php

declare(strict_types=1);

use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification as InAppNotification;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Events\TherapistAccountCreated;
use App\Domains\Therapists\Exceptions\InvalidTherapistDataException;
use App\Domains\Therapists\Listeners\SendTherapistActivationMessageListener;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

function makeCreateTherapistDto(?string $phone = null): CreateTherapistDTO
{
    $plan = SubscriptionPlan::factory()->create();

    return new CreateTherapistDTO(
        firstName: 'Rick',
        middleName: null,
        lastName: 'Davis',
        email: fake()->unique()->safeEmail(),
        type: TherapistType::PhysicalTherapist,
        licenseNb: 'LIC-001',
        phone: $phone ?? fake()->unique()->e164PhoneNumber(),
        dateOfBirth: '1990-01-01',
        clinicAddress: 'Beirut',
        planId: (int) $plan->id,
        durationMonths: 1,
    );
}

describe('Therapist creation — activation WhatsApp', function (): void {
    it('implements ShouldQueue on the activation listener', function (): void {
        $reflection = new ReflectionClass(SendTherapistActivationMessageListener::class);

        expect($reflection->implementsInterface(ShouldQueue::class))->toBeTrue();
    });

    it('queues activation delivery instead of running it inline during create', function (): void {
        Queue::fake();

        $profile = app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());

        expect($profile)->toBeInstanceOf(TherapistProfile::class);

        Queue::assertPushed(CallQueuedListener::class, function (CallQueuedListener $job): bool {
            return $job->class === SendTherapistActivationMessageListener::class;
        });
    });

    it('does not invoke the WhatsApp channel during create when the listener is queued', function (): void {
        Queue::fake();

        $this->mock(IMessageChannel::class)->shouldNotReceive('send');

        app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());
    });

    it('sends exactly one activation message when the queued listener runs', function (): void {
        Event::fake([TherapistAccountCreated::class]);

        $profile = app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());

        Event::assertDispatched(TherapistAccountCreated::class);

        $this->mock(IMessageChannel::class)->shouldReceive('send')->once();

        $listener = app(SendTherapistActivationMessageListener::class);
        $listener->handle(new TherapistAccountCreated($profile->user));
    });

    it('catches non-delivery exceptions, logs to LogBull, and notifies admin without blocking create', function (): void {
        Queue::fake();

        User::factory()->admin()->create();

        $logs = listenForLogBullEntries();

        $this->mock(IMessageChannel::class)->shouldNotReceive('send');

        $profile = app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());

        expect($profile)->toBeInstanceOf(TherapistProfile::class);

        $this->mock(IMessageChannel::class)
            ->shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('token generation failed'));

        app(SendTherapistActivationMessageListener::class)
            ->handle(new TherapistAccountCreated($profile->user));

        assertLogBullLogged($logs, 'therapist.activation_message_failed', 'error', function (array $context) use ($profile): bool {
            return ($context['user_id'] ?? null) === (int) $profile->user_id
                && ($context['error'] ?? null) === 'token generation failed';
        });

        expect(AuditLog::query()
            ->where('action', 'therapist.activation_message_sent')
            ->exists())->toBeFalse();

        expect(InAppNotification::query()
            ->where('type', SystemNotificationType::THERAPIST_ACTIVATION_MESSAGE_FAILED->value)
            ->exists())->toBeTrue();
    });

    it('does not send again when WhatsApp delivery fails', function (): void {
        Queue::fake();
        User::factory()->admin()->create();

        $this->mock(IMessageChannel::class)
            ->shouldReceive('send')
            ->once()
            ->andThrow(new MessageDeliveryException('WhatsApp delivery failed: test'));

        $profile = app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());

        Queue::assertPushed(CallQueuedListener::class, function (CallQueuedListener $job): bool {
            return $job->class === SendTherapistActivationMessageListener::class;
        });

        app(SendTherapistActivationMessageListener::class)
            ->handle(new TherapistAccountCreated($profile->user));

        expect($profile)->toBeInstanceOf(TherapistProfile::class);
    });

    it('logs to LogBull when WhatsApp delivery fails', function (): void {
        Queue::fake();
        User::factory()->admin()->create();
        $logs = listenForLogBullEntries();

        $profile = null;

        $this->mock(IMessageChannel::class)
            ->shouldReceive('send')
            ->once()
            ->andThrow(new MessageDeliveryException('WhatsApp delivery failed: test'));

        $profile = app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());

        app(SendTherapistActivationMessageListener::class)
            ->handle(new TherapistAccountCreated($profile->user));

        expect($profile)->toBeInstanceOf(TherapistProfile::class);

        assertLogBullLogged($logs, 'therapist.activation_message_failed', 'error', function (array $context) use ($profile): bool {
            return ($context['user_id'] ?? null) === (int) $profile->user_id
                && ($context['error'] ?? null) === 'WhatsApp delivery failed: test'
                && str_contains(json_encode($context), '/activate/') === false;
        });
    });

    it('creates distinct LogBull entries for consecutive delivery failures', function (): void {
        Queue::fake();
        User::factory()->admin()->create();
        $logs = listenForLogBullEntries();

        $this->mock(IMessageChannel::class)
            ->shouldReceive('send')
            ->twice()
            ->andThrow(new MessageDeliveryException('WhatsApp delivery failed: test'));

        $first = app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());
        $second = app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());

        app(SendTherapistActivationMessageListener::class)
            ->handle(new TherapistAccountCreated($first->user));
        app(SendTherapistActivationMessageListener::class)
            ->handle(new TherapistAccountCreated($second->user));

        $logbullCount = count(array_filter(
            $logs->entries,
            static fn ($event) => $event->message === 'therapist.activation_message_failed',
        ));

        expect($logbullCount)->toBe(2);
    });

    it('does not persist plaintext activation token in LogBull on delivery failure', function (): void {
        Queue::fake();
        User::factory()->admin()->create();
        $logs = listenForLogBullEntries();

        $capturedToken = null;

        $this->mock(IMessageChannel::class)
            ->shouldReceive('send')
            ->once()
            ->andReturnUsing(function ($data) use (&$capturedToken): void {
                $capturedToken = (string) ($data->variables['1'] ?? '');

                throw new MessageDeliveryException('WhatsApp delivery failed: test');
            });

        $profile = app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());

        app(SendTherapistActivationMessageListener::class)
            ->handle(new TherapistAccountCreated($profile->user));

        expect($capturedToken)->not->toBe('');

        $logPayload = json_encode(logBullContexts($logs));
        expect($logPayload)->not->toContain($capturedToken)
            ->and($logPayload)->not->toContain('/activate/'.$capturedToken);
    });

    it('does not audit activation when WhatsApp delivery fails', function (): void {
        Queue::fake();
        User::factory()->admin()->create();

        $this->mock(IMessageChannel::class)
            ->shouldReceive('send')
            ->once()
            ->andThrow(new MessageDeliveryException('WhatsApp delivery failed: test'));

        $profile = app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());

        app(SendTherapistActivationMessageListener::class)
            ->handle(new TherapistAccountCreated($profile->user));

        expect(AuditLog::query()
            ->where('action', 'therapist.activation_message_sent')
            ->exists())->toBeFalse();
    });

    it('rejects therapist create when phone is missing', function (): void {
        Queue::fake();

        $this->mock(IMessageChannel::class)->shouldNotReceive('send');

        expect(fn () => app(CreateTherapistAction::class)->execute(makeCreateTherapistDto(phone: '')))
            ->toThrow(InvalidTherapistDataException::class, 'E.164');
    });
});
