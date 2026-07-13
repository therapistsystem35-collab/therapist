<?php

declare(strict_types=1);

use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Exceptions\InvalidTherapistDataException;
use App\Domains\Therapists\Models\TherapistProfile;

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
    it('sends exactly one activation message when a therapist is created', function (): void {
        $this->mock(IMessageChannel::class)->shouldReceive('send')->once();

        app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());

        expect(AccountActivationToken::query()->count())->toBe(1);
    });

    it('does not send again when WhatsApp delivery fails', function (): void {
        $this->mock(IMessageChannel::class)
            ->shouldReceive('send')
            ->once()
            ->andThrow(new MessageDeliveryException('WhatsApp delivery failed: test'));

        $profile = app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());

        expect($profile)->toBeInstanceOf(TherapistProfile::class)
            ->and(AccountActivationToken::query()->count())->toBe(1);
    });

    it('logs to LogBull when WhatsApp delivery fails', function (): void {
        $logs = listenForLogBullEntries();

        $profile = null;

        $this->mock(IMessageChannel::class)
            ->shouldReceive('send')
            ->once()
            ->andThrow(new MessageDeliveryException('WhatsApp delivery failed: test'));

        $profile = app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());

        expect($profile)->toBeInstanceOf(TherapistProfile::class);

        assertLogBullLogged($logs, 'therapist.activation_message_failed', 'error', function (array $context) use ($profile): bool {
            return ($context['user_id'] ?? null) === (int) $profile->user_id
                && ($context['error'] ?? null) === 'WhatsApp delivery failed: test'
                && str_contains(json_encode($context), '/activate/') === false;
        });
    });

    it('creates distinct LogBull entries for consecutive delivery failures', function (): void {
        $logs = listenForLogBullEntries();

        $this->mock(IMessageChannel::class)
            ->shouldReceive('send')
            ->twice()
            ->andThrow(new MessageDeliveryException('WhatsApp delivery failed: test'));

        app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());
        app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());

        $logbullCount = count(array_filter(
            $logs->entries,
            static fn ($event) => $event->message === 'therapist.activation_message_failed',
        ));

        expect($logbullCount)->toBe(2);
    });

    it('does not persist plaintext activation token in LogBull on delivery failure', function (): void {
        $logs = listenForLogBullEntries();

        $capturedToken = null;

        $this->mock(IMessageChannel::class)
            ->shouldReceive('send')
            ->once()
            ->andReturnUsing(function (MessageData $data) use (&$capturedToken): void {
                $capturedToken = (string) ($data->variables['1'] ?? '');

                throw new MessageDeliveryException('WhatsApp delivery failed: test');
            });

        app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());

        expect($capturedToken)->not->toBe('');

        $logPayload = json_encode(logBullContexts($logs));
        expect($logPayload)->not->toContain($capturedToken)
            ->and($logPayload)->not->toContain('/activate/'.$capturedToken);
    });

    it('does not audit activation when WhatsApp delivery fails', function (): void {
        $this->mock(IMessageChannel::class)
            ->shouldReceive('send')
            ->once()
            ->andThrow(new MessageDeliveryException('WhatsApp delivery failed: test'));

        app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());

        expect(AuditLog::query()
            ->where('action', 'therapist.activation_message_sent')
            ->exists())->toBeFalse();
    });

    it('rejects therapist create when phone is missing', function (): void {
        $this->mock(IMessageChannel::class)->shouldNotReceive('send');

        expect(fn () => app(CreateTherapistAction::class)->execute(makeCreateTherapistDto(phone: '')))
            ->toThrow(InvalidTherapistDataException::class, 'E.164');
    });
});
