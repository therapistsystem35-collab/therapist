<?php

declare(strict_types=1);

use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\System_Loggings\Models\SystemError;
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

    it('records SystemError when WhatsApp delivery fails', function (): void {
        $profile = null;

        $this->mock(IMessageChannel::class)
            ->shouldReceive('send')
            ->once()
            ->andThrow(new MessageDeliveryException('WhatsApp delivery failed: test'));

        $profile = app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());

        $error = SystemError::query()->sole();

        expect($profile)->toBeInstanceOf(TherapistProfile::class)
            ->and($error->message_stack_trace)->toContain('therapist_activation_message')
            ->and($error->message_stack_trace)->toContain('"user_id":'.(int) $profile->user_id)
            ->and($error->message_stack_trace)->toContain('WhatsApp delivery failed: test')
            ->and($error->message_stack_trace)->not->toContain('/activate/');
    });

    it('creates distinct SystemError rows for consecutive delivery failures', function (): void {
        $this->mock(IMessageChannel::class)
            ->shouldReceive('send')
            ->twice()
            ->andThrow(new MessageDeliveryException('WhatsApp delivery failed: test'));

        app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());
        app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());

        expect(SystemError::query()->count())->toBe(2);
    });

    it('does not persist plaintext activation token in SystemError on delivery failure', function (): void {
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

        $message = (string) SystemError::query()->value('message_stack_trace');

        expect($message)->not->toContain($capturedToken)
            ->and($message)->not->toContain('/activate/'.$capturedToken);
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
