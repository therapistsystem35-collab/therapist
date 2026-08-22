<?php

declare(strict_types=1);

use App\Domains\Templates\Interface\Repositories\ITemplateRepository;
use App\Domains\Templates\Models\Template;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('does not return custom templates belonging to another therapist', function () {
    $therapist1 = makeTherapistProfile();
    $therapist2 = makeTherapistProfile();

    Template::query()->create([
        'user_id' => $therapist1->user_id,
        'name' => 'Therapist 1 template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
    ]);

    $results = app(ITemplateRepository::class)
        ->getCustomTemplates((int) $therapist2->user_id, 'case');

    expect($results)->toBeEmpty();
});

it('returns custom templates for the correct therapist and context', function () {
    $therapist = makeTherapistProfile();

    $template = Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Owned template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
    ]);

    $results = app(ITemplateRepository::class)
        ->getCustomTemplates((int) $therapist->user_id, 'case');

    expect($results->pluck('id'))->toContain($template->id);
});

it('returns only system templates for a given context', function () {
    Template::query()->create([
        'user_id' => null,
        'name' => 'System case',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
    ]);

    Template::query()->create([
        'user_id' => null,
        'name' => 'System session',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => false,
        'applies_to_session' => true,
        'is_default' => true,
    ]);

    $therapist = makeTherapistProfile();

    $results = app(ITemplateRepository::class)->getSystemTemplates('case', (int) $therapist->user_id);

    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('System case');
});

it('excludes therapist-hidden system templates from picker queries', function () {
    $therapist = makeTherapistProfile();

    $hidden = Template::query()->create([
        'user_id' => null,
        'name' => 'Hidden system',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
        'is_active' => true,
    ]);

    Template::query()->create([
        'user_id' => null,
        'name' => 'Visible system',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
        'is_active' => true,
    ]);

    app(ITemplateRepository::class)->hideSystemTemplateForTherapist((int) $hidden->id, (int) $therapist->user_id);

    $results = app(ITemplateRepository::class)->getSystemTemplates('case', (int) $therapist->user_id);

    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('Visible system');
});

it('excludes inactive system templates from picker queries', function () {
    $therapist = makeTherapistProfile();
    Template::query()->create([
        'user_id' => null,
        'name' => 'Inactive system',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
        'is_active' => false,
    ]);

    Template::query()->create([
        'user_id' => null,
        'name' => 'Active system',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
        'is_active' => true,
    ]);

    $results = app(ITemplateRepository::class)->getSystemTemplates('case', (int) $therapist->user_id);

    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('Active system');
});

it('loads template fields ordered by order_indx', function () {
    $template = Template::query()->create([
        'user_id' => null,
        'name' => 'With fields',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => false,
        'applies_to_session' => true,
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

it('lists only default templates for admin library', function () {
    $admin = User::factory()->admin()->create();
    $therapist = makeTherapistProfile();

    Template::query()->create([
        'user_id' => $admin->id,
        'name' => 'Admin default',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
    ]);

    Template::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Physio custom',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
    ]);

    $results = app(ITemplateRepository::class)->listAllForAdmin();

    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('Admin default');
});
