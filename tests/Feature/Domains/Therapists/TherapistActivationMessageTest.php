<?php

declare(strict_types=1);

use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\Enums\TherapistType;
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

    it('does not audit activation when WhatsApp delivery fails', function (): void {
        $this->mock(IMessageChannel::class)
            ->shouldReceive('send')
            ->once()
            ->andThrow(new MessageDeliveryException('WhatsApp delivery failed: test'));

        app(CreateTherapistAction::class)->execute(makeCreateTherapistDto());

        expect(\App\Domains\System_Loggings\Models\AuditLog::query()
            ->where('action', 'therapist.activation_message_sent')
            ->exists())->toBeFalse();
    });

    it('skips activation messaging when the therapist has no phone', function (): void {
        $this->mock(IMessageChannel::class)->shouldNotReceive('send');

        app(CreateTherapistAction::class)->execute(makeCreateTherapistDto(phone: ''));
    });
});
