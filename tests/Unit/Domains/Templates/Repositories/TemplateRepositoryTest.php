<?php

declare(strict_types=1);

use App\Domains\Templates\Interface\Repositories\ITemplateRepository;
use App\Domains\Templates\Models\Template;
use App\Domains\Therapists\Models\TherapistProfile;

it('does not return custom templates belonging to another therapist', function () {
    $therapist1 = makeTherapistProfile();
    $therapist2 = makeTherapistProfile();

    Template::query()->create([
        'therapist_id' => $therapist1->user_id,
        'name' => 'Therapist 1 template',
        'desc' => null,
        'type' => 'custom',
        'level' => 'case',
        'is_default' => false,
    ]);

    $results = app(ITemplateRepository::class)
        ->getCustomTemplates((int) $therapist2->user_id, 'case');

    expect($results)->toBeEmpty();
});

it('returns custom templates for the correct therapist and level', function () {
    $therapist = makeTherapistProfile();

    $template = Template::query()->create([
        'therapist_id' => $therapist->user_id,
        'name' => 'Owned template',
        'desc' => null,
        'type' => 'custom',
        'level' => 'patient',
        'is_default' => false,
    ]);

    $results = app(ITemplateRepository::class)
        ->getCustomTemplates((int) $therapist->user_id, 'patient');

    expect($results->pluck('id'))->toContain($template->id);
});

it('returns only system templates for a given level', function () {
    Template::query()->create([
        'therapist_id' => null,
        'name' => 'System case',
        'desc' => null,
        'type' => 'system',
        'level' => 'case',
        'is_default' => true,
    ]);

    Template::query()->create([
        'therapist_id' => null,
        'name' => 'System patient',
        'desc' => null,
        'type' => 'system',
        'level' => 'patient',
        'is_default' => true,
    ]);

    $results = app(ITemplateRepository::class)->getSystemTemplates('case');

    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('System case');
});

it('loads template fields ordered by order_indx', function () {
    $template = Template::query()->create([
        'therapist_id' => null,
        'name' => 'With fields',
        'desc' => null,
        'type' => 'system',
        'level' => 'session',
        'is_default' => true,
    ]);

    $template->fields()->createMany([
        [
            'label' => 'Second',
            'field_key' => 'second',
            'type' => 'text',
            'required' => false,
            'order_indx' => 2,
        ],
        [
            'label' => 'First',
            'field_key' => 'first',
            'type' => 'text',
            'required' => false,
            'order_indx' => 1,
        ],
    ]);

    $loaded = app(ITemplateRepository::class)->findWithFields((int) $template->id);

    expect($loaded)->not->toBeNull()
        ->and($loaded->fields->first()->label)->toBe('First');
});
