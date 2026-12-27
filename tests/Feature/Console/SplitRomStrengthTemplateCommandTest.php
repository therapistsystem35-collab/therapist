<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\FormEntrySplit;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use Database\Seeders\PhysicalExamTemplateSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * @return array{old: Template, romField: TemplateField, strengthField: TemplateField, injury: Injury, therapistId: int, patientUserId: int}
 */
function splitFixture(): array
{
    test()->seed(PhysicalExamTemplateSeeder::class);

    // The legacy template the way the old seeder created it: system, case level, two grid fields.
    $old = Template::query()->create([
        'user_id' => null,
        'name' => PhysicalExamSystemTemplates::LEGACY_ROM_STRENGTH_NAME,
        'desc' => 'Legacy',
        'type' => TemplateType::System->value,
        'is_default' => true,
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_active' => true,
    ]);
    $romField = TemplateField::query()->create([
        'template_id' => $old->id, 'label' => 'Range of Motion', 'field_key' => 'range_of_motion',
        'type' => TemplateFieldType::Grid->value, 'required' => false, 'order_indx' => 1,
        'option_json' => ['input' => ['type' => 'number', 'min' => 0, 'max' => 360, 'suffix' => '°']],
    ]);
    $strengthField = TemplateField::query()->create([
        'template_id' => $old->id, 'label' => 'Muscle Strength', 'field_key' => 'muscle_strength',
        'type' => TemplateFieldType::Grid->value, 'required' => false, 'order_indx' => 2,
        'option_json' => ['input' => ['type' => 'number', 'min' => 0, 'max' => 5, 'suffix' => '/5']],
    ]);

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $injury = Injury::factory()->create(['user_id' => $patient->user_id, 'therapist_id' => $therapist->user_id]);

    return [
        'old' => $old, 'romField' => $romField, 'strengthField' => $strengthField, 'injury' => $injury,
        'therapistId' => (int) $therapist->user_id, 'patientUserId' => (int) $patient->user_id,
    ];
}

/**
 * @param  array<string, mixed>  $fx
 * @param  array<string, string>  $answers  field_key => raw stored string
 */
function oldEntry(array $fx, array $answers, ?Carbon $filledAt, ?int $sessionId = null): FormEntry
{
    $entry = FormEntry::query()->create([
        'template_id' => $fx['old']->id,
        'patient_user_id' => $fx['patientUserId'],
        'injury_id' => $sessionId === null ? $fx['injury']->id : null,
        'session_id' => $sessionId,
        'therapist_id' => $fx['therapistId'],
        'assigned_at' => Carbon::parse('2026-05-14 09:00:00'),
        'filled_at' => $filledAt,
        'is_active' => true,
    ]);

    foreach ($answers as $key => $value) {
        FormAnswer::query()->create([
            'form_entry_id' => $entry->id,
            'template_field_id' => ($key === 'range_of_motion' ? $fx['romField'] : $fx['strengthField'])->id,
            'value' => $value,
        ]);
    }

    return $entry;
}

function newCopies(FormEntry $old, string $name): Collection
{
    $templateId = Template::query()->where('name', $name)->where('type', 'system')->value('id');

    return FormEntry::query()->with('answers')
        ->where('template_id', $templateId)->where('injury_id', $old->injury_id)->where('session_id', $old->session_id)->get();
}

function runSplit(string ...$flags): int
{
    $options = [];

    foreach ($flags as $flag) {
        $options[$flag] = true;
    }

    return Artisan::call('templates:split-rom-strength', $options);
}

function splitSnapshot(): array
{
    return [
        'entries' => DB::table('form_entries')->orderBy('id')->get(['id', 'template_id', 'is_active', 'updated_at'])->toJson(),
        'answers' => DB::table('form_answers')->count(),
        'ledger' => DB::table('form_entry_splits')->count(),
        'templates' => DB::table('templates')->orderBy('id')->get(['id', 'is_active', 'updated_at'])->toJson(),
    ];
}

const SPLIT_ROM = '{"neck":{"left":"90","right":"85"}}';
const SPLIT_STRENGTH = 'Demo answer';

it('dry run writes nothing', function (): void {
    $fx = splitFixture();
    oldEntry($fx, ['range_of_motion' => SPLIT_ROM, 'muscle_strength' => SPLIT_STRENGTH], now());
    $before = splitSnapshot();

    expect(runSplit())->toBe(0)
        ->and(Artisan::output())->toContain('DRY RUN')
        ->and(splitSnapshot())->toBe($before);
});

it('converts a filled case-level form with identical values and dates and hides the old one', function (): void {
    $fx = splitFixture();
    $filled = Carbon::parse('2026-05-14 10:30:00');
    $old = oldEntry($fx, ['range_of_motion' => SPLIT_ROM, 'muscle_strength' => SPLIT_STRENGTH], $filled);

    expect(runSplit('--execute'))->toBe(0);

    $rom = newCopies($old, PhysicalExamSystemTemplates::ROM_NAME);
    $strength = newCopies($old, PhysicalExamSystemTemplates::STRENGTH_NAME);

    expect($rom)->toHaveCount(1)->and($strength)->toHaveCount(1)
        ->and((string) $rom[0]->answers[0]->value)->toBe(SPLIT_ROM)
        ->and((string) $strength[0]->answers[0]->value)->toBe(SPLIT_STRENGTH)
        ->and($rom[0]->filled_at->toIso8601String())->toBe($filled->toIso8601String())
        ->and($rom[0]->assigned_at->toIso8601String())->toBe($old->assigned_at->toIso8601String())
        ->and($strength[0]->filled_at->toIso8601String())->toBe($filled->toIso8601String())
        ->and($old->fresh()->is_active)->toBeFalse()
        ->and(FormEntrySplit::query()->where('old_form_entry_id', $old->id)->pluck('part')->sort()->values()->all())->toBe(['rom', 'strength'])
        ->and(Template::query()->where('name', PhysicalExamSystemTemplates::LEGACY_ROM_STRENGTH_NAME)->value('is_active'))->toBeFalse();
});

it('turns an unfilled form into two unfilled copies', function (): void {
    $fx = splitFixture();
    $old = oldEntry($fx, [], null);

    runSplit('--execute');

    $rom = newCopies($old, PhysicalExamSystemTemplates::ROM_NAME);
    $strength = newCopies($old, PhysicalExamSystemTemplates::STRENGTH_NAME);

    expect($rom)->toHaveCount(1)->and($strength)->toHaveCount(1)
        ->and($rom[0]->filled_at)->toBeNull()->and($strength[0]->filled_at)->toBeNull()
        ->and($rom[0]->answers)->toHaveCount(0)
        ->and($old->fresh()->is_active)->toBeFalse();
});

it('copies only the part that has values for a half-filled form', function (): void {
    $fx = splitFixture();
    $old = oldEntry($fx, ['range_of_motion' => SPLIT_ROM], now());

    runSplit('--execute');

    expect(newCopies($old, PhysicalExamSystemTemplates::ROM_NAME))->toHaveCount(1)
        ->and(newCopies($old, PhysicalExamSystemTemplates::STRENGTH_NAME))->toHaveCount(0)
        ->and($old->fresh()->is_active)->toBeFalse();
});

it('converts a session-level form', function (): void {
    $fx = splitFixture();
    $session = WorkoutSession::factory()->create(['injury_id' => $fx['injury']->id, 'therapist_id' => $fx['therapistId']]);
    $old = oldEntry($fx, ['range_of_motion' => SPLIT_ROM, 'muscle_strength' => SPLIT_STRENGTH], now(), (int) $session->id);

    runSplit('--execute');

    $rom = newCopies($old, PhysicalExamSystemTemplates::ROM_NAME);

    expect($rom)->toHaveCount(1)
        ->and($rom[0]->session_id)->toBe((int) $session->id)
        ->and(newCopies($old, PhysicalExamSystemTemplates::STRENGTH_NAME))->toHaveCount(1);
});

it('changes nothing on a second execute', function (): void {
    $fx = splitFixture();
    oldEntry($fx, ['range_of_motion' => SPLIT_ROM, 'muscle_strength' => SPLIT_STRENGTH], now());
    runSplit('--execute');
    $after = splitSnapshot();

    expect(runSplit('--execute'))->toBe(0)
        ->and(splitSnapshot())->toBe($after);
});

it('rolls back to the exact before state', function (): void {
    $fx = splitFixture();
    oldEntry($fx, ['range_of_motion' => SPLIT_ROM, 'muscle_strength' => SPLIT_STRENGTH], now());
    oldEntry($fx, [], null);
    oldEntry($fx, ['range_of_motion' => SPLIT_ROM], now());
    $before = splitSnapshot();

    runSplit('--execute');
    expect(splitSnapshot())->not->toBe($before);

    expect(runSplit('--rollback'))->toBe(0)
        ->and(splitSnapshot())->toBe($before)
        ->and(Template::query()->where('name', PhysicalExamSystemTemplates::LEGACY_ROM_STRENGTH_NAME)->value('is_active'))->toBeTrue();
});

it('skips and reports a group whose copy was edited', function (): void {
    $fx = splitFixture();
    $old = oldEntry($fx, ['range_of_motion' => SPLIT_ROM, 'muscle_strength' => SPLIT_STRENGTH], now());
    runSplit('--execute');

    $romCopy = newCopies($old, PhysicalExamSystemTemplates::ROM_NAME)[0];
    $romCopy->answers[0]->update(['value' => '{"neck":{"left":"10","right":"10"}}']);

    expect(runSplit('--rollback'))->toBe(0)
        ->and(Artisan::output())->toContain('Skipped old form '.$old->id)
        ->and($old->fresh()->is_active)->toBeFalse()
        ->and(FormEntry::query()->whereKey($romCopy->id)->exists())->toBeTrue()
        ->and(FormEntrySplit::query()->where('old_form_entry_id', $old->id)->count())->toBe(2);
});

it('records a filled form with no values as empty and restores it on rollback', function (): void {
    $fx = splitFixture();
    $old = oldEntry($fx, [], now());

    runSplit('--execute');

    expect(newCopies($old, PhysicalExamSystemTemplates::ROM_NAME))->toHaveCount(0)
        ->and(newCopies($old, PhysicalExamSystemTemplates::STRENGTH_NAME))->toHaveCount(0)
        ->and(FormEntrySplit::query()->where('old_form_entry_id', $old->id)->pluck('part')->all())->toBe(['empty'])
        ->and($old->fresh()->is_active)->toBeFalse();

    runSplit('--rollback');

    expect($old->fresh()->is_active)->toBeTrue()
        ->and(FormEntrySplit::query()->count())->toBe(0);
});

it('never touches a therapist custom template', function (): void {
    $fx = splitFixture();
    oldEntry($fx, ['range_of_motion' => SPLIT_ROM], now());

    $custom = Template::query()->create([
        'user_id' => $fx['therapistId'], 'name' => 'ROM & Strength Assessment', 'desc' => 'mine',
        'type' => TemplateType::Custom->value, 'is_default' => false,
        'applies_to_case' => true, 'applies_to_session' => false, 'is_active' => true,
    ]);
    $customEntry = FormEntry::query()->create([
        'template_id' => $custom->id, 'patient_user_id' => $fx['patientUserId'], 'injury_id' => $fx['injury']->id,
        'therapist_id' => $fx['therapistId'], 'assigned_at' => now(), 'is_active' => true,
    ]);

    runSplit('--execute');

    expect($customEntry->fresh()->is_active)->toBeTrue()
        ->and($custom->fresh()->is_active)->toBeTrue();
});
