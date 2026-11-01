<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\TemplatesList;
use App\Filament\Physio\Templates\EditTemplate;
use Tests\Browser\Support\AuthBrowser;
use Tests\Browser\Support\BrowserPath;
use Tests\Browser\Support\DomClick;

/**
 * Phase 6 — Physio template designer chrome (Alpine draft island).
 *
 * Covers the create/edit builder shell that broke when templateBuilderDraft
 * failed to boot on SPA navigate: labeled save/cancel, section FAB, dirty badge.
 */
function e2eTemplateBuilderTherapist(string $suffix): User
{
    $user = User::factory()->therapist()->create([
        'email' => 'e2e-tpl-builder-'.$suffix.'-'.uniqid('', false).'@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
    ]);

    return $user;
}

test('physio template create builder shows save labels and section controls', function (): void {
    $therapist = e2eTemplateBuilderTherapist('create');

    $page = AuthBrowser::openAs(
        $therapist,
        BrowserPath::fromUrl(EditTemplate::getUrl(panel: 'physio')),
    );

    $page->assertPresent('#template-name')
        ->assertPresent('.template-builder-page')
        ->assertPresent('aside.tpl-forms-fab')
        ->assertPresent('button.tpl-forms-fab__btn[title="Add question"]')
        ->assertPresent('button.tpl-forms-fab__btn[title="Add section"]')
        ->assertSee('No questions yet')
        ->assertSee('Save draft')
        ->assertSee('Publish')
        ->assertSee('Cancel')
        ->assertSee('Back to templates');
})->group('e2e', 'e2e-phase-6');

test('physio template builder adds a section without reload and marks unsaved', function (): void {
    $therapist = e2eTemplateBuilderTherapist('section');

    $page = AuthBrowser::openAs(
        $therapist,
        BrowserPath::fromUrl(EditTemplate::getUrl(panel: 'physio')),
    );

    $page->assertPresent('aside.tpl-forms-fab')
        ->assertSee('No questions yet');

    DomClick::selector($page, 'button.tpl-forms-fab__btn[title="Add section"]');

    $page->assertDontSee('No questions yet')
        ->assertPresent('.tpl-forms-q')
        ->assertSee('Unsaved changes')
        ->assertSee('Section divider — patients see this as a heading.');
})->group('e2e', 'e2e-phase-6');

test('physio template builder survives SPA navigate from list with labeled save chrome', function (): void {
    $therapist = e2eTemplateBuilderTherapist('spa');

    $template = Template::query()->create([
        'user_id' => $therapist->id,
        'name' => 'E2e Spa Builder Template',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);
    TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Baseline pain',
        'field_key' => 'baseline_pain',
        'type' => TemplateFieldType::Text->value,
        'required' => false,
        'order_indx' => 1,
        'option_json' => null,
    ]);

    $page = AuthBrowser::openAs(
        $therapist,
        BrowserPath::fromUrl(TemplatesList::getUrl(panel: 'physio')),
    );
    $page->assertSee('E2e Spa Builder Template');

    $page->navigate(BrowserPath::fromUrl(EditTemplate::getUrl([
        'template_id' => EncryptedId::encode((int) $template->id),
    ], panel: 'physio')));

    $page->assertValue('#template-name', 'E2e Spa Builder Template')
        ->assertPresent('aside.tpl-forms-fab')
        ->assertPresent('button.tpl-forms-fab__btn[title="Add section"]')
        ->assertSee('Return to draft')
        ->assertSee('Save changes')
        ->assertDontSee('Save draft')
        ->assertSee('Cancel')
        ->assertValue('#field-label-0', 'Baseline pain')
        ->assertSee('Questions');
})->group('e2e', 'e2e-phase-6');

test('deactivated pane docks the action bar and responses opens on overview controls', function (): void {
    $therapist = e2eTemplateBuilderTherapist('dock');

    $template = Template::query()->create([
        'user_id' => $therapist->id,
        'name' => 'E2e Docked Bar Template',
        'desc' => null,
        'type' => 'custom',
        'status' => 'published',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);
    TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Baseline pain',
        'field_key' => 'baseline_pain',
        'type' => TemplateFieldType::Text->value,
        'required' => false,
        'order_indx' => 1,
        'option_json' => null,
    ]);

    $page = AuthBrowser::openAs(
        $therapist,
        BrowserPath::fromUrl(EditTemplate::getUrl([
            'template_id' => EncryptedId::encode((int) $template->id),
        ], panel: 'physio')),
    );

    $page->assertSee('Questions');

    $dockedOnQuestions = $page->script(<<<'JS'
        (() => {
            const root = document.querySelector('.template-builder-page');
            const footer = document.querySelector('.builder-footer');
            const rect = footer.getBoundingClientRect();
            return {
                pane: root.classList.contains('is-docked-footer'),
                radius: window.getComputedStyle(footer).borderTopLeftRadius,
                bottomGap: Math.round(window.innerHeight - rect.bottom),
            };
        })()
    JS);

    expect($dockedOnQuestions['pane'])->toBeTrue()
        ->and($dockedOnQuestions['radius'])->toBe('0px')
        ->and($dockedOnQuestions['bottomGap'])->toBeLessThan(8);

    DomClick::text($page, 'Deactivated');

    $docked = $page->script(<<<'JS'
        (() => {
            const root = document.querySelector('.template-builder-page');
            const footer = document.querySelector('.builder-footer');
            const rect = footer.getBoundingClientRect();
            return {
                pane: root.classList.contains('is-docked-footer'),
                radius: window.getComputedStyle(footer).borderTopLeftRadius,
                bottomGap: Math.round(window.innerHeight - rect.bottom),
            };
        })()
    JS);

    expect($docked['pane'])->toBeTrue()
        ->and($docked['radius'])->toBe('0px')
        ->and($docked['bottomGap'])->toBeLessThan(8);

    DomClick::text($page, 'Responses');
    $page->assertSee('View scope')
        ->assertSee('Overview')
        ->assertDontSee('All questions')
        ->assertDontSee('Submissions')
        ->assertPresent('.tpl-responses-scope')
        ->assertPresent('.tpl-responses-controls');
})->group('e2e', 'e2e-phase-6');
