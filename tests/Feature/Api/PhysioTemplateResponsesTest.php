<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Users\Models\User;

/**
 * @return array{0: User, 1: Template, 2: FormEntry}
 */
function responseFixture(string $status = 'published'): array
{
    $profile = makeTherapistProfile();
    $patient = makePatient((int) $profile->user_id);
    $template = Template::query()->create([
        'user_id' => $profile->user_id,
        'name' => 'Intake',
        'desc' => null,
        'type' => 'custom',
        'status' => $status,
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);
    $field = TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Affected side',
        'field_key' => 'affected_side',
        'type' => 'select',
        'required' => false,
        'option_json' => ['Left', 'Right'],
        'order_indx' => 1,
    ]);
    $entry = FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $patient->user_id,
        'therapist_id' => $profile->user_id,
        'assigned_at' => now(),
        'filled_at' => now(),
    ]);
    FormAnswer::query()->create(['form_entry_id' => $entry->id, 'template_field_id' => $field->id, 'value' => 'Left']);

    return [User::query()->findOrFail($profile->user_id), $template, $entry];
}

it('summarizes a published template by question', function (): void {
    [$owner, $template, $entry] = responseFixture();
    $url = '/api/physio/templates/'.rawurlencode(EncryptedId::encode((int) $template->id)).'/responses';

    $this->getJson($url)->assertUnauthorized();

    $first = $this->actingAs($owner)->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.collecting', true)
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.filled', 1)
        ->assertJsonPath('data.questions.0.label', 'Affected side')
        ->assertJsonPath('data.questions.0.buckets.0.count', 1)
        ->assertJsonMissingPath('data.questions.0.field_id')
        ->json('data.first_entry_id');

    expect(EncryptedId::decode((string) $first))->toBe((int) $entry->id);
});

it('shows one submission with its answers', function (): void {
    [$owner, $template, $entry] = responseFixture();

    $this->actingAs($owner)
        ->getJson('/api/physio/templates/'.rawurlencode(EncryptedId::encode((int) $template->id)).'/responses/'.rawurlencode(EncryptedId::encode((int) $entry->id)))
        ->assertOk()
        ->assertJsonPath('data.index', 1)
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.lines.0.label', 'Affected side')
        ->assertJsonPath('data.lines.0.value', 'Left');
});

it('hides responses from another therapist', function (): void {
    [, $template, $entry] = responseFixture();
    $other = User::query()->findOrFail(makeTherapistProfile()->user_id);
    $base = '/api/physio/templates/'.rawurlencode(EncryptedId::encode((int) $template->id)).'/responses';

    $this->actingAs($other)->getJson($base)->assertNotFound();
    $this->getJson($base.'/'.rawurlencode(EncryptedId::encode((int) $entry->id)))->assertNotFound();
});

it('collects nothing while the template is a draft', function (): void {
    [$owner, $template] = responseFixture('draft');

    $this->actingAs($owner)->getJson('/api/physio/templates/'.rawurlencode(EncryptedId::encode((int) $template->id)).'/responses')
        ->assertOk()
        ->assertJsonPath('data.collecting', false);
});
