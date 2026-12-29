<?php

declare(strict_types=1);

namespace App\Domains\Templates\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\FormEntrySplit;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use App\Domains\Templates\Support\TemplateAnswerValidator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Splits every form of the retired "ROM & Strength Assessment" system template into a "ROM Assessment" form (from its
 * range-of-motion field) and a "Muscle Strength Assessment" form (from its muscle-strength field), at case and session
 * level, then hides the old form (`is_active = false`, never deleted) and finally the old template.
 *
 * - Answers are copied value for value (the stored string, not re-encoded), then read back and compared before the old
 *   form is hidden. A filled form with no value in one field gets no copy for that field, so no new "to fill" item
 *   appears on old cases; an unfilled form gets two unfilled copies.
 * - One transaction per case: a failure rolls back that case only and is reported.
 * - Every copy is written to the `form_entry_splits` ledger with a fingerprint; `rollback()` removes only those copies,
 *   skips (and reports) any group a therapist changed since, and brings the old forms back.
 * - Hiding uses a query-builder update so the old row's `updated_at` stays as it was.
 * - Therapists' custom templates are never read or touched.
 *
 * @phpstan-type Report array{
 *     mode: string,
 *     run_id: string|null,
 *     messages: list<string>,
 *     before: array<string, int>,
 *     created: array{rom: int, strength: int},
 *     hidden: int,
 *     empty: int,
 *     undecodable_values: int,
 *     restored: int,
 *     removed: int,
 *     skipped: list<array{old_entry_id: int, case_id: int|null, reason: string}>,
 *     failures: list<array{case_id: int|null, old_entry_ids: list<int>, reason: string}>,
 *     per_therapist: array<int, array{forms: int, rom: int, strength: int}>,
 *     template_deactivated: bool,
 *     template_reactivated: bool,
 * }
 */
final class RomStrengthSplitService
{
    public function __construct(
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @return Report
     */
    public function split(bool $execute): array
    {
        $report = $this->emptyReport($execute ? 'execute' : 'dry-run');
        $old = $this->legacyTemplate();

        if ($old === null) {
            $report['messages'][] = 'The "'.PhysicalExamSystemTemplates::LEGACY_ROM_STRENGTH_NAME.'" system template does not exist. Nothing to do.';

            return $report;
        }

        [$oldRom, $oldStrength] = $this->fieldsByKey($old);
        $rom = $this->systemTemplate(PhysicalExamSystemTemplates::ROM_NAME);
        $strength = $this->systemTemplate(PhysicalExamSystemTemplates::STRENGTH_NAME);

        if ($rom === null || $strength === null) {
            $report['messages'][] = 'Seed the new templates first (PhysicalExamTemplateSeeder): "'.PhysicalExamSystemTemplates::ROM_NAME.'" and "'.PhysicalExamSystemTemplates::STRENGTH_NAME.'" must exist.';
            $report['failures'][] = ['case_id' => null, 'old_entry_ids' => [], 'reason' => 'New system templates are missing.'];

            return $report;
        }

        $newRomField = $this->fieldsByKey($rom)[0];
        $newStrengthField = $this->fieldsByKey($strength)[1];
        $entries = $this->activeLegacyEntries($old);
        $report['before'] = $this->countsBefore($old, $entries);
        $report['run_id'] = $execute ? (string) Str::uuid() : null;

        foreach ($entries->groupBy(fn (FormEntry $entry): int => $this->caseIdOf($entry)) as $caseId => $caseEntries) {
            $plan = [];

            foreach ($caseEntries as $entry) {
                $plan[] = $this->planFor($entry, $oldRom, $oldStrength, $report);
            }

            if (! $execute) {
                $blocked = array_values(array_filter($plan, static fn (array $item): bool => $item['extra_answers'] > 0));

                if ($blocked !== []) {
                    $report['failures'][] = [
                        'case_id' => $caseId > 0 ? (int) $caseId : null,
                        'old_entry_ids' => array_map(static fn (array $item): int => (int) $item['entry']->id, $plan),
                        'reason' => 'Would fail: an old form has answers outside the two grid fields.',
                    ];

                    continue;
                }

                foreach ($plan as $item) {
                    $this->tally($report, $item);
                }

                continue;
            }

            try {
                DB::transaction(function () use ($plan, $rom, $strength, $newRomField, $newStrengthField, &$report): void {
                    foreach ($plan as $item) {
                        $this->convert($item, $rom, $strength, $newRomField, $newStrengthField, (string) $report['run_id']);
                    }
                });

                foreach ($plan as $item) {
                    $this->tally($report, $item);
                }
            } catch (Throwable $throwable) {
                $report['failures'][] = [
                    'case_id' => $caseId > 0 ? (int) $caseId : null,
                    'old_entry_ids' => array_map(static fn (array $item): int => (int) $item['entry']->id, $plan),
                    'reason' => $throwable->getMessage(),
                ];
            }
        }

        if (! $execute) {
            // Predicted: the old template goes once every active form converts.
            $report['template_deactivated'] = $old->is_active && $report['failures'] === [];

            return $report;
        }

        $stillActive = FormEntry::query()->where('template_id', (int) $old->id)->where('is_active', true)->count();

        if ($old->is_active && $stillActive === 0) {
            $report['template_deactivated'] = true;
            // Query-builder update: the template row's updated_at stays, so rollback can put it back exactly.
            DB::table('templates')->where('id', (int) $old->id)->update(['is_active' => false]);
            $this->audit->log(AuditAction::TemplateDeactivated, $old->fresh(), null, ['is_active' => true], ['is_active' => false], actorType: AuditActorType::System);
        } elseif ($stillActive > 0) {
            $report['messages'][] = sprintf('%d old form(s) are still active, so the old template stays active. Fix the failures and run --execute again.', $stillActive);
        }

        return $report;
    }

    /**
     * @return Report
     */
    public function rollback(): array
    {
        $report = $this->emptyReport('rollback');
        $old = $this->legacyTemplate();
        $rows = FormEntrySplit::query()->with(['oldEntry.session', 'newEntry.answers.templateField'])->get();

        if ($rows->isEmpty()) {
            $report['messages'][] = 'The split ledger is empty. Nothing to roll back.';
        }

        $groups = $rows->groupBy('old_form_entry_id');

        foreach ($groups->groupBy(fn (Collection $group): int => $group->first()?->oldEntry !== null ? $this->caseIdOf($group->first()->oldEntry) : 0, preserveKeys: true) as $caseId => $caseGroups) {
            try {
                DB::transaction(function () use ($caseGroups, $caseId, &$report): void {
                    foreach ($caseGroups as $oldId => $group) {
                        $reason = $this->editedReason($group);

                        if ($reason !== null) {
                            $report['skipped'][] = ['old_entry_id' => (int) $oldId, 'case_id' => $caseId > 0 ? (int) $caseId : null, 'reason' => $reason];

                            continue;
                        }

                        $newIds = $group->pluck('new_form_entry_id')->filter()->map(static fn ($id): int => (int) $id)->values()->all();
                        $report['removed'] += count($newIds);
                        FormEntry::query()->whereKey($newIds)->delete();
                        FormEntrySplit::query()->where('old_form_entry_id', (int) $oldId)->delete();
                        DB::table('form_entries')->where('id', (int) $oldId)->update(['is_active' => true]);
                        $report['restored']++;

                        $oldEntry = $group->first()->oldEntry;
                        $this->audit->log(AuditAction::TemplateSplitRolledBack, $oldEntry, null, ['new_form_entry_ids' => $newIds], ['is_active' => true], actorType: AuditActorType::System);
                    }
                });
            } catch (Throwable $throwable) {
                $report['failures'][] = [
                    'case_id' => $caseId > 0 ? (int) $caseId : null,
                    'old_entry_ids' => $caseGroups->keys()->map(static fn ($id): int => (int) $id)->values()->all(),
                    'reason' => $throwable->getMessage(),
                ];
            }
        }

        if ($old !== null && ! $old->is_active && $report['restored'] > 0) {
            DB::table('templates')->where('id', (int) $old->id)->update(['is_active' => true]);
            $this->audit->log(AuditAction::TemplateActivated, $old->fresh(), null, ['is_active' => false], ['is_active' => true], actorType: AuditActorType::System);
            $report['template_reactivated'] = true;
        }

        return $report;
    }

    /**
     * What one old entry becomes. `rom` / `strength` are the raw stored strings to copy, or null for no copy.
     *
     * @param  Report  $report
     * @return array{entry: FormEntry, rom: string|null, strength: string|null, rom_copy: bool, strength_copy: bool, empty: bool, extra_answers: int}
     */
    private function planFor(FormEntry $entry, TemplateField $oldRom, TemplateField $oldStrength, array &$report): array
    {
        $byField = $entry->answers->keyBy('template_field_id');
        $romValue = $byField->has((int) $oldRom->id) ? (string) $byField->get((int) $oldRom->id)->value : null;
        $strengthValue = $byField->has((int) $oldStrength->id) ? (string) $byField->get((int) $oldStrength->id)->value : null;
        $extra = $entry->answers->reject(static fn (FormAnswer $answer): bool => in_array((int) $answer->template_field_id, [(int) $oldRom->id, (int) $oldStrength->id], true))->count();

        foreach ([$romValue, $strengthValue] as $value) {
            if ($this->hasValue($value) && TemplateAnswerValidator::decodeGridValue((string) $value) === []) {
                $report['undecodable_values']++;
            }
        }

        $filled = $entry->filled_at !== null;
        // An unfilled form gives two unfilled copies; a filled one only the parts that hold a value.
        $romCopy = ! $filled || $this->hasValue($romValue);
        $strengthCopy = ! $filled || $this->hasValue($strengthValue);

        return [
            'entry' => $entry,
            'rom' => $this->hasValue($romValue) ? $romValue : null,
            'strength' => $this->hasValue($strengthValue) ? $strengthValue : null,
            'rom_copy' => $romCopy,
            'strength_copy' => $strengthCopy,
            'empty' => ! $romCopy && ! $strengthCopy,
            'extra_answers' => $extra,
        ];
    }

    /**
     * @param  array{entry: FormEntry, rom: string|null, strength: string|null, rom_copy: bool, strength_copy: bool, empty: bool, extra_answers: int}  $item
     */
    private function convert(array $item, Template $rom, Template $strength, TemplateField $romField, TemplateField $strengthField, string $runId): void
    {
        $old = $item['entry'];

        if ($item['extra_answers'] > 0) {
            throw new RuntimeException(sprintf('Old form %d has %d answer(s) outside the two grid fields; left untouched.', (int) $old->id, $item['extra_answers']));
        }

        $newIds = [];

        foreach ([
            FormEntrySplit::PART_ROM => [$item['rom_copy'], $rom, $romField, $item['rom']],
            FormEntrySplit::PART_STRENGTH => [$item['strength_copy'], $strength, $strengthField, $item['strength']],
        ] as $part => [$wanted, $template, $field, $value]) {
            if (! $wanted) {
                continue;
            }

            $copy = FormEntry::query()->create([
                'template_id' => (int) $template->id,
                'patient_user_id' => $old->patient_user_id,
                'injury_id' => $old->injury_id,
                'session_id' => $old->session_id,
                'therapist_id' => $old->therapist_id,
                'assigned_at' => $old->assigned_at,
                'filled_at' => $old->filled_at,
                'is_active' => true,
            ]);

            if ($value !== null) {
                FormAnswer::query()->create([
                    'form_entry_id' => (int) $copy->id,
                    'template_field_id' => (int) $field->id,
                    'value' => $value,
                ]);
            }

            $this->verifyCopy($old, $copy, $field, $value);
            $newIds[$part] = (int) $copy->id;

            FormEntrySplit::query()->create([
                'run_id' => $runId,
                'old_form_entry_id' => (int) $old->id,
                'new_form_entry_id' => (int) $copy->id,
                'part' => $part,
                'fingerprint' => $this->fingerprint($copy->fresh(['answers.templateField'])),
            ]);
        }

        if ($item['empty']) {
            FormEntrySplit::query()->create([
                'run_id' => $runId,
                'old_form_entry_id' => (int) $old->id,
                'new_form_entry_id' => null,
                'part' => FormEntrySplit::PART_EMPTY,
                'fingerprint' => '',
            ]);
        }

        // Only after every copy checked out: hide the old form, keeping its updated_at.
        DB::table('form_entries')->where('id', (int) $old->id)->update(['is_active' => false]);

        $this->audit->log(AuditAction::TemplateSplit, $old, null, ['is_active' => true], [
            'is_active' => false,
            'rom_form_entry_id' => $newIds[FormEntrySplit::PART_ROM] ?? null,
            'strength_form_entry_id' => $newIds[FormEntrySplit::PART_STRENGTH] ?? null,
        ], actorType: AuditActorType::System);
    }

    /**
     * Reads the copy back: same scope, dates and owner, and its single answer equal to the old one, key for key and
     * value for value (the decrypted strings are compared, so a value that is not valid grid JSON is checked too).
     */
    private function verifyCopy(FormEntry $old, FormEntry $copy, TemplateField $field, ?string $expected): void
    {
        $fresh = FormEntry::query()->with('answers')->findOrFail((int) $copy->id);
        $sameStamp = static fn ($a, $b): bool => ($a?->toIso8601String()) === ($b?->toIso8601String());

        $checks = [
            'case' => $fresh->injury_id === $old->injury_id,
            'session' => $fresh->session_id === $old->session_id,
            'patient' => $fresh->patient_user_id === $old->patient_user_id,
            'therapist' => $fresh->therapist_id === $old->therapist_id,
            'assigned_at' => $sameStamp($fresh->assigned_at, $old->assigned_at),
            'filled_at' => $sameStamp($fresh->filled_at, $old->filled_at),
        ];

        $answers = $fresh->answers;
        $checks['answer count'] = $answers->count() === ($expected === null ? 0 : 1);

        if ($expected !== null) {
            $answer = $answers->first();
            $checks['answer field'] = (int) $answer?->template_field_id === (int) $field->id;
            $checks['answer value'] = (string) $answer?->value === $expected;
            $checks['grid keys'] = TemplateAnswerValidator::decodeGridValue((string) $answer?->value) === TemplateAnswerValidator::decodeGridValue($expected);
        }

        $failed = array_keys(array_filter($checks, static fn (bool $ok): bool => ! $ok));

        if ($failed !== []) {
            throw new RuntimeException(sprintf('Copy of old form %d failed its check (%s); old form left visible.', (int) $old->id, implode(', ', $failed)));
        }
    }

    /**
     * Why a ledger group must not be rolled back, or null when every copy is still exactly as the command wrote it.
     *
     * @param  Collection<int, FormEntrySplit>  $group
     */
    private function editedReason(Collection $group): ?string
    {
        foreach ($group as $row) {
            if ($row->part === FormEntrySplit::PART_EMPTY) {
                continue;
            }

            if ($row->newEntry === null) {
                return sprintf('The %s copy was deleted after the split.', $row->part);
            }

            if (! $row->newEntry->is_active || $this->fingerprint($row->newEntry) !== $row->fingerprint) {
                return sprintf('The %s copy (form %d) was changed after the split.', $row->part, (int) $row->newEntry->id);
            }
        }

        return null;
    }

    private function fingerprint(FormEntry $entry): string
    {
        $answers = $entry->answers
            ->mapWithKeys(static fn (FormAnswer $answer): array => [(string) ($answer->templateField?->field_key ?? $answer->template_field_id) => (string) $answer->value])
            ->sortKeys()
            ->all();

        return hash('sha256', json_encode([
            'template_id' => (int) $entry->template_id,
            'filled_at' => $entry->filled_at?->toIso8601String(),
            'answers' => $answers,
        ], JSON_THROW_ON_ERROR));
    }

    private function hasValue(?string $value): bool
    {
        if ($value === null) {
            return false;
        }

        $trimmed = trim($value);

        return $trimmed !== '' && $trimmed !== '{}' && $trimmed !== '[]';
    }

    /**
     * @param  Report  $report
     * @param  array{entry: FormEntry, rom: string|null, strength: string|null, rom_copy: bool, strength_copy: bool, empty: bool, extra_answers: int}  $item
     */
    private function tally(array &$report, array $item): void
    {
        $therapist = (int) $item['entry']->therapist_id;
        $report['per_therapist'][$therapist] ??= ['forms' => 0, 'rom' => 0, 'strength' => 0];
        $report['per_therapist'][$therapist]['forms']++;
        $report['hidden']++;

        if ($item['rom_copy']) {
            $report['created']['rom']++;
            $report['per_therapist'][$therapist]['rom']++;
        }

        if ($item['strength_copy']) {
            $report['created']['strength']++;
            $report['per_therapist'][$therapist]['strength']++;
        }

        if ($item['empty']) {
            $report['empty']++;
        }
    }

    /**
     * @param  Collection<int, FormEntry>  $active
     * @return array<string, int>
     */
    private function countsBefore(Template $old, Collection $active): array
    {
        $all = FormEntry::query()->where('template_id', (int) $old->id);

        return [
            'active_forms' => $active->count(),
            'case_level' => $active->whereNull('session_id')->count(),
            'session_level' => $active->whereNotNull('session_id')->count(),
            'filled' => $active->whereNotNull('filled_at')->count(),
            'unfilled' => $active->whereNull('filled_at')->count(),
            'already_hidden' => (clone $all)->where('is_active', false)->count(),
            'therapists' => $active->pluck('therapist_id')->unique()->count(),
            'patients' => $active->pluck('patient_user_id')->unique()->count(),
            'cases' => $active->map(fn (FormEntry $entry): int => $this->caseIdOf($entry))->unique()->count(),
        ];
    }

    /**
     * @return Collection<int, FormEntry>
     */
    private function activeLegacyEntries(Template $old): Collection
    {
        return FormEntry::query()
            ->with(['answers', 'session:id,injury_id'])
            ->where('template_id', (int) $old->id)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();
    }

    private function caseIdOf(FormEntry $entry): int
    {
        return (int) ($entry->injury_id ?? $entry->session?->injury_id ?? 0);
    }

    private function legacyTemplate(): ?Template
    {
        return $this->systemTemplate(PhysicalExamSystemTemplates::LEGACY_ROM_STRENGTH_NAME);
    }

    private function systemTemplate(string $name): ?Template
    {
        return Template::query()
            ->with('fields')
            ->where('type', TemplateType::System->value)
            ->whereNull('user_id')
            ->where('name', $name)
            ->first();
    }

    /**
     * @return array{0: TemplateField, 1: TemplateField}|array{0: TemplateField|null, 1: TemplateField|null}
     */
    private function fieldsByKey(Template $template): array
    {
        $rom = $template->fields->firstWhere('field_key', PhysicalExamSystemTemplates::ROM_FIELD_KEY);
        $strength = $template->fields->firstWhere('field_key', PhysicalExamSystemTemplates::STRENGTH_FIELD_KEY);

        if ($template->name === PhysicalExamSystemTemplates::LEGACY_ROM_STRENGTH_NAME && ($rom === null || $strength === null)) {
            throw new RuntimeException('The old template is missing its range_of_motion or muscle_strength field.');
        }

        if ($template->name === PhysicalExamSystemTemplates::ROM_NAME && $rom === null) {
            throw new RuntimeException('"'.PhysicalExamSystemTemplates::ROM_NAME.'" has no range_of_motion field. Re-run the seeder.');
        }

        if ($template->name === PhysicalExamSystemTemplates::STRENGTH_NAME && $strength === null) {
            throw new RuntimeException('"'.PhysicalExamSystemTemplates::STRENGTH_NAME.'" has no muscle_strength field. Re-run the seeder.');
        }

        return [$rom, $strength];
    }

    /**
     * @return Report
     */
    private function emptyReport(string $mode): array
    {
        return [
            'mode' => $mode,
            'run_id' => null,
            'messages' => [],
            'before' => [],
            'created' => ['rom' => 0, 'strength' => 0],
            'hidden' => 0,
            'empty' => 0,
            'undecodable_values' => 0,
            'restored' => 0,
            'removed' => 0,
            'skipped' => [],
            'failures' => [],
            'per_therapist' => [],
            'template_deactivated' => false,
            'template_reactivated' => false,
        ];
    }
}
