<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

use App\Core\AgenticAi\DTO\CaseAgentContextChange;

final class CaseAgentContextDiffService
{
    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>  $live
     * @return list<CaseAgentContextChange>
     */
    public function diff(array $snapshot, array $live): array
    {
        $changes = [];
        $this->walk($snapshot, $live, '', $changes);

        return $changes;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, list<array{path: string, value: string}>>
     */
    public function sentGroups(array $snapshot): array
    {
        $groups = [];

        foreach ($snapshot as $key => $value) {
            $group = $this->groupName((string) $key);
            $leaves = [];
            $this->collectLeaves($value, (string) $key, $leaves);

            if ($leaves !== []) {
                $groups[$group] = $leaves;
            }
        }

        return $groups;
    }

    /**
     * @param  list<CaseAgentContextChange>  $changes
     * @return array<string, list<array{path: string, kind: string, before: ?string, after: ?string}>>
     */
    public function groupedChanges(array $changes): array
    {
        $groups = [];

        foreach ($changes as $change) {
            $groups[$change->group][] = [
                'path' => $change->path,
                'kind' => $change->kind,
                'before' => $change->before,
                'after' => $change->after,
            ];
        }

        return $groups;
    }

    /**
     * @param  list<CaseAgentContextChange>  $changes
     */
    private function walk(mixed $snapshot, mixed $live, string $path, array &$changes): void
    {
        if ($this->isEmpty($snapshot) && $this->isEmpty($live)) {
            return;
        }

        if ($this->isMap($snapshot) && ($this->isMap($live) || $this->isEmpty($live))) {
            $liveMap = $this->isMap($live) ? $live : [];
            $keys = array_unique([...array_keys($snapshot), ...array_keys($liveMap)]);
            $list = $this->isList($snapshot) || $this->isList($liveMap);

            foreach ($keys as $key) {
                $this->walk(
                    array_key_exists($key, $snapshot) ? $snapshot[$key] : null,
                    array_key_exists($key, $liveMap) ? $liveMap[$key] : null,
                    $this->childPath($path, $key, $list),
                    $changes,
                );
            }

            return;
        }

        if ($this->isMap($live) && $this->isEmpty($snapshot)) {
            $list = $this->isList($live);

            foreach ($live as $key => $value) {
                $this->walk(null, $value, $this->childPath($path, $key, $list), $changes);
            }

            return;
        }

        if ($this->same($snapshot, $live)) {
            return;
        }

        $hasSnapshot = ! $this->isEmpty($snapshot);
        $hasLive = ! $this->isEmpty($live);

        if ($hasLive && ! $hasSnapshot) {
            $changes[] = $this->change($path, 'added', null, $live);

            return;
        }

        if ($hasSnapshot && ! $hasLive) {
            $changes[] = $this->change($path, 'removed', $snapshot, null);

            return;
        }

        $changes[] = $this->change($path, 'changed', $snapshot, $live);
    }

    /**
     * @param  list<array{path: string, value: string}>  $leaves
     */
    private function collectLeaves(mixed $value, string $path, array &$leaves): void
    {
        if ($this->isEmpty($value)) {
            return;
        }

        if ($this->isMap($value)) {
            foreach ($value as $key => $child) {
                $this->collectLeaves(
                    $child,
                    $this->childPath($path, $key, $this->isList($value)),
                    $leaves,
                );
            }

            return;
        }

        $leaves[] = [
            'path' => $path,
            'value' => $this->display($value),
        ];
    }

    private function change(string $path, string $kind, mixed $before, mixed $after): CaseAgentContextChange
    {
        $root = $this->rootKey($path);

        return new CaseAgentContextChange(
            path: $path !== '' ? $path : $root,
            kind: $kind,
            before: $before === null ? null : $this->display($before),
            after: $after === null ? null : $this->display($after),
            group: $this->groupName($root),
        );
    }

    private function childPath(string $prefix, int|string $key, bool $list): string
    {
        $segment = (string) $key;

        if ($prefix === '') {
            return $segment;
        }

        if ($list || is_int($key) || ctype_digit($segment)) {
            return $prefix.'['.$segment.']';
        }

        return $prefix.'.'.$segment;
    }

    private function rootKey(string $path): string
    {
        if ($path === '') {
            return 'case';
        }

        $cut = strcspn($path, '.[') ;

        return substr($path, 0, $cut) ?: $path;
    }

    private function groupName(string $key): string
    {
        return match ($key) {
            'patient_main' => 'Patient',
            'subjective' => 'Subjective',
            'health_profile' => 'Health profile',
            'case' => 'Case',
            'case_assessments_templates' => 'Assessments',
            'sessions' => 'Sessions',
            'patient_id' => 'Patient',
            'case_id' => 'Case',
            default => ucfirst(str_replace('_', ' ', $key)),
        };
    }

    private function isMap(mixed $value): bool
    {
        return is_array($value);
    }

    /**
     * @param  array<mixed>  $value
     */
    private function isList(array $value): bool
    {
        return $value !== [] && array_is_list($value);
    }

    private function isEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    private function same(mixed $left, mixed $right): bool
    {
        if ($this->isEmpty($left) && $this->isEmpty($right)) {
            return true;
        }

        if (is_array($left) || is_array($right)) {
            return $left === $right;
        }

        if (is_bool($left) || is_bool($right)) {
            return $left === $right;
        }

        return (string) $left === (string) $right;
    }

    private function display(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }

        if (is_array($value)) {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE);

            return $this->truncate($encoded === false ? '[array]' : $encoded);
        }

        return $this->truncate((string) $value);
    }

    private function truncate(string $value): string
    {
        if (mb_strlen($value) <= 160) {
            return $value;
        }

        return mb_substr($value, 0, 157).'…';
    }
}
