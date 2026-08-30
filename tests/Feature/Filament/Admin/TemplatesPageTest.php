<?php

declare(strict_types=1);

use App\Domains\Templates\Actions\UpdateAdminTemplateAction;
use App\Domains\Templates\DTO\UpdateAdminTemplateData;
use App\Domains\Templates\Models\Template;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Templates;
use Livewire\Livewire;

it('renders the admin templates page with create button', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Templates::class)
        ->assertSuccessful()
        ->assertSee('Create template')
        ->assertSee('template-survey-designer-canvas', false)
        ->assertDontSee('Manage system-wide assessment and intake form templates');
});

it('returns templates page over HTTP at admin-dashboard/templates', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get('/admin-dashboard/templates');

    $response->assertOk();
    $response->assertSee('admin-page-header', false);
    $response->assertSee('Create template', false);
});

it('forbids non-admin users from the templates page', function () {
    $therapist = User::factory()->therapist()->create();
    $this->actingAs($therapist);

    Livewire::test(Templates::class)->assertForbidden();
});

it('lists template cards and creates an admin-owned template', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Template::query()->create([
        'user_id' => $admin->id,
        'name' => 'Existing intake',
        'desc' => 'Already in library.',
        'is_default' => true,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
    ]);

    Livewire::test(Templates::class)
        ->assertSee('Existing intake')
        ->set('createData.owner_type', 'admin')
        ->set('createData.name', 'new case form')
        ->set('createData.desc', 'Used at case open.')
        ->set('createData.type', 'system')
        ->set('createData.applies_to_case', true)
        ->set('createData.applies_to_session', false)
        ->call('createTemplate')
        ->assertNotified();

    $created = Template::query()->where('name', 'New Case Form')->first();

    expect($created)->not->toBeNull()
        ->and($created->user_id)->toBe($admin->id)
        ->and($created->is_default)->toBeTrue()
        ->and($created->type->value)->toBe('system')
        ->and($created->applies_to_case)->toBeTrue()
        ->and($created->applies_to_session)->toBeFalse();
});

it('does not list physio custom templates on the admin templates page', function () {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    $this->actingAs($admin);

    Template::query()->create([
        'user_id' => $admin->id,
        'name' => 'Admin default form',
        'desc' => null,
        'is_default' => true,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
    ]);

    Template::query()->create([
        'user_id' => $therapist->id,
        'name' => 'Physio private form',
        'desc' => null,
        'is_default' => false,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
    ]);

    Livewire::test(Templates::class)
        ->assertSee('Admin default form')
        ->assertDontSee('Physio private form');
});

it('creates a therapist-owned template with is_default false', function () {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    $this->actingAs($admin);

    Livewire::test(Templates::class)
        ->set('createData.owner_type', 'therapist')
        ->set('createData.therapist_user_id', (string) $therapist->id)
        ->set('createData.name', 'therapist custom')
        ->set('createData.desc', 'Private to therapist.')
        ->set('createData.type', 'custom')
        ->set('createData.applies_to_case', false)
        ->set('createData.applies_to_session', true)
        ->call('createTemplate')
        ->assertNotified();

    $created = Template::query()->where('name', 'Therapist Custom')->first();

    expect($created)->not->toBeNull()
        ->and($created->user_id)->toBe($therapist->id)
        ->and($created->is_default)->toBeFalse();
});

it('shows edit control on template cards', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $template = Template::query()->create([
        'user_id' => $admin->id,
        'name' => 'Editable intake',
        'desc' => 'Can be changed from the card.',
        'is_default' => true,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
    ]);

    Livewire::test(Templates::class)
        ->assertSee('Editable intake')
        ->assertSee('Edit template')
        ->assertSeeHtml('openEditTemplateModalById('.$template->id.')');
});

it('updates a template through submitEditTemplateFromClient', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $template = Template::query()->create([
        'user_id' => $admin->id,
        'name' => 'Before edit',
        'desc' => 'Original description.',
        'is_default' => true,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
    ]);

    Livewire::test(Templates::class)
        ->call('submitEditTemplateFromClient', $template->id, [
            'owner_type' => 'admin',
            'therapist_user_id' => '',
            'name' => 'after edit',
            'desc' => 'Updated description.',
            'type' => 'system',
            'applies_to_case' => true,
            'applies_to_session' => false,
            'is_default' => '1',
        ])
        ->assertNotified();

    $template->refresh();

    expect($template->name)->toBe('After Edit')
        ->and($template->desc)->toBe('Updated description.');
});

it('updates a template through the domain action', function () {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    $this->actingAs($admin);

    $template = Template::query()->create([
        'user_id' => $admin->id,
        'name' => 'Old name',
        'desc' => 'Old description.',
        'is_default' => true,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
    ]);

    app(UpdateAdminTemplateAction::class)->execute(new UpdateAdminTemplateData(
        templateId: (int) $template->id,
        userId: (int) $therapist->id,
        name: 'reassigned template',
        description: 'Now therapist-owned.',
        type: 'custom',
        appliesToCase: false,
        appliesToSession: true,
        isDefault: false,
    ));

    $template->refresh();

    expect($template->name)->toBe('Reassigned Template')
        ->and($template->desc)->toBe('Now therapist-owned.')
        ->and($template->user_id)->toBe($therapist->id)
        ->and($template->is_default)->toBeFalse()
        ->and($template->type->value)->toBe('custom')
        ->and($template->applies_to_case)->toBeFalse()
        ->and($template->applies_to_session)->toBeTrue();
});
