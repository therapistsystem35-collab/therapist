<?php

declare(strict_types=1);

use App\Domains\Therapists\Interface\Support\IClinicLocationLinkResolver;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Support\ClinicLocationLinkResolver;

function clinicLinkResolver(): IClinicLocationLinkResolver
{
    return app(IClinicLocationLinkResolver::class);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function unsavedLocation(array $attributes): TherapistLocation
{
    return (new TherapistLocation)->forceFill([
        'name' => 'Hamra clinic',
        'address' => null,
        'maps_url' => null,
        'latitude' => null,
        'longitude' => null,
        ...$attributes,
    ]);
}

it('is bound to the concrete resolver in the container', function (): void {
    expect(clinicLinkResolver())->toBeInstanceOf(ClinicLocationLinkResolver::class);
});

it('sends the pasted link when both a link and coordinates are stored', function (): void {
    $location = unsavedLocation([
        'maps_url' => 'https://maps.app.goo.gl/HamraListing',
        'latitude' => '33.8959203',
        'longitude' => '35.4784300',
    ]);

    expect(clinicLinkResolver()->patientFacingUrl($location))->toBe('https://maps.app.goo.gl/HamraListing');
});

it('generates the api=1 search URL when only coordinates are stored', function (): void {
    $location = unsavedLocation([
        'latitude' => '33.8959203',
        'longitude' => '35.4784300',
    ]);

    expect(clinicLinkResolver()->patientFacingUrl($location))
        ->toBe('https://www.google.com/maps/search/?api=1&query=33.8959203,35.47843');
});

it('returns no URL when neither a link nor coordinates are stored', function (): void {
    expect(clinicLinkResolver()->patientFacingUrl(unsavedLocation([])))->toBeNull()
        ->and(clinicLinkResolver()->patientFacingUrl(null))->toBeNull();
});

it('returns no URL when only one coordinate is stored', function (): void {
    expect(clinicLinkResolver()->patientFacingUrl(unsavedLocation(['latitude' => '33.8959203'])))->toBeNull();
});

it('builds the reminder line from address and resolved URL', function (): void {
    $resolver = clinicLinkResolver();

    expect($resolver->reminderLocationLine(unsavedLocation([
        'address' => '123 Hamra Street',
        'latitude' => '33.8959203',
        'longitude' => '35.4784300',
    ])))->toBe('123 Hamra Street — https://www.google.com/maps/search/?api=1&query=33.8959203,35.47843')
        ->and($resolver->reminderLocationLine(unsavedLocation(['address' => '123 Hamra Street'])))
        ->toBe('123 Hamra Street')
        ->and($resolver->reminderLocationLine(unsavedLocation([])))->toBe('Clinic location')
        ->and($resolver->reminderLocationLine(null))->toBe('Clinic location');
});
