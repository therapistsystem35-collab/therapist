<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

/**
 * Body area / target muscle filter options for the session "Add exercise"
 * picker, built from the therapist's own exercises rather than the JSON
 * catalogs: legacy and custom values ("thoracic", "Shoulder") must stay
 * reachable.
 *
 * Values are keyed by lower(trim()), matching the repository filter, so case
 * variants collapse into one option. NULL / blank becomes UNSPECIFIED and is
 * offered only when such rows exist.
 */
final class ExercisePickerFilterOptions
{
    public const string UNSPECIFIED = '__none__';

    public const string UNSPECIFIED_LABEL = 'Not specified';

    /**
     * @param  array<string, string>  $bodyAreas  key => label
     * @param  array<string, string>  $muscles  key => label
     * @param  array<string, array<string, string>>  $musclesByBodyArea  body key => [muscle key => label]
     */
    private function __construct(
        private readonly array $bodyAreas,
        private readonly array $muscles,
        private readonly array $musclesByBodyArea,
    ) {}

    /**
     * @param  list<array{body_area: ?string, target_munscle: ?string}>  $pairs
     */
    public static function fromPairs(array $pairs): self
    {
        $bodyAreas = [];
        $muscles = [];
        $musclesByBodyArea = [];

        foreach ($pairs as $pair) {
            $bodyKey = self::key($pair['body_area']);
            $muscleKey = self::key($pair['target_munscle']);

            $bodyAreas[$bodyKey] = self::bodyAreaLabel($bodyKey);
            $muscles[$muscleKey] = self::muscleLabel($muscleKey);
            $musclesByBodyArea[$bodyKey][$muscleKey] = $muscles[$muscleKey];
        }

        $musclesByBodyArea = array_map(self::sorted(...), $musclesByBodyArea);

        return new self(self::sorted($bodyAreas), self::sorted($muscles), $musclesByBodyArea);
    }

    /**
     * Filter key for a stored value: lower(trim()), or UNSPECIFIED when blank.
     */
    public static function key(?string $value): string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? self::UNSPECIFIED : mb_strtolower($trimmed);
    }

    /**
     * Muted second line on a picker row: "Body area · Muscle", skipping blanks.
     */
    public static function rowMeta(?string $bodyArea, ?string $targetMuscle): string
    {
        $parts = [];

        if (trim((string) $bodyArea) !== '') {
            $parts[] = self::bodyAreaLabel(self::key($bodyArea));
        }

        if (trim((string) $targetMuscle) !== '') {
            $parts[] = self::muscleLabel(self::key($targetMuscle));
        }

        return implode(' · ', $parts);
    }

    /**
     * Unknown or forged value => '' (no filter).
     */
    public function sanitizeBodyArea(string $value): string
    {
        return array_key_exists($value, $this->bodyAreas) ? $value : '';
    }

    /**
     * A muscle is valid only among the muscles of the chosen body area (or among
     * all muscles when no body area is chosen). Pass a sanitized body area.
     */
    public function sanitizeTargetMuscle(string $bodyArea, string $value): string
    {
        $allowed = $bodyArea === '' ? $this->muscles : ($this->musclesByBodyArea[$bodyArea] ?? []);

        return array_key_exists($value, $allowed) ? $value : '';
    }

    /**
     * True when the filters could narrow anything (more than one choice).
     */
    public function isUseful(): bool
    {
        return count($this->bodyAreas) > 1 || count($this->muscles) > 1;
    }

    /**
     * @return array{
     *     bodyAreas: list<array{value: string, label: string}>,
     *     muscles: list<array{value: string, label: string}>,
     *     musclesByBodyArea: array<string, list<array{value: string, label: string}>>
     * }
     */
    public function toArray(): array
    {
        return [
            'bodyAreas' => self::optionList($this->bodyAreas),
            'muscles' => self::optionList($this->muscles),
            'musclesByBodyArea' => (object) array_map(self::optionList(...), $this->musclesByBodyArea),
        ];
    }

    private static function bodyAreaLabel(string $key): string
    {
        return $key === self::UNSPECIFIED ? self::UNSPECIFIED_LABEL : ExerciseBodyAreas::label($key);
    }

    private static function muscleLabel(string $key): string
    {
        return $key === self::UNSPECIFIED ? self::UNSPECIFIED_LABEL : ExerciseTargetMuscles::label($key);
    }

    /**
     * Alphabetical by label, "Not specified" last.
     *
     * @param  array<string, string>  $options
     * @return array<string, string>
     */
    private static function sorted(array $options): array
    {
        uksort($options, static function (string $a, string $b) use ($options): int {
            if ($a === self::UNSPECIFIED || $b === self::UNSPECIFIED) {
                return ($a === self::UNSPECIFIED) <=> ($b === self::UNSPECIFIED);
            }

            return strnatcasecmp($options[$a], $options[$b]);
        });

        return $options;
    }

    /**
     * @param  array<string, string>  $options
     * @return list<array{value: string, label: string}>
     */
    private static function optionList(array $options): array
    {
        $list = [];
        foreach ($options as $value => $label) {
            $list[] = ['value' => (string) $value, 'label' => $label];
        }

        return $list;
    }
}
