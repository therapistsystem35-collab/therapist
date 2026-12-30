<?php

declare(strict_types=1);

namespace App\Domains\AssessmentDictionary\Support;

/**
 * The category hierarchy in memory, from `id => parent_id` (and `id => name` for paths). Pure: the caller loads the
 * rows (locked when it is about to move a category).
 */
final class AssessmentCategoryTree
{
    /**
     * @param  array<int, int|null>  $parents  id => parent id (null = top level)
     * @param  array<int, string>  $names  id => name
     */
    public function __construct(
        private readonly array $parents,
        private readonly array $names = [],
    ) {}

    public function has(int $id): bool
    {
        return array_key_exists($id, $this->parents);
    }

    /**
     * Every category below `$id`, at any depth (not `$id` itself).
     *
     * @return list<int>
     */
    public function descendantIds(int $id): array
    {
        $children = [];
        foreach ($this->parents as $child => $parent) {
            if ($parent !== null) {
                $children[$parent][] = $child;
            }
        }

        $found = [];
        $queue = $children[$id] ?? [];
        while ($queue !== []) {
            $next = array_shift($queue);
            if (isset($found[$next]) || $next === $id) {
                continue;
            }
            $found[$next] = true;
            foreach ($children[$next] ?? [] as $grandchild) {
                $queue[] = $grandchild;
            }
        }

        return array_keys($found);
    }

    /** True when `$id` may not move under `$parentId`: itself, or one of its own descendants. */
    public function wouldCycle(int $id, ?int $parentId): bool
    {
        if ($parentId === null) {
            return false;
        }

        return $parentId === $id || in_array($parentId, $this->descendantIds($id), true);
    }

    /**
     * The names from the top-level category down to `$id`, e.g. ["Neuro", "Spinal cord", "ASIA"].
     *
     * @return list<string>
     */
    public function path(int $id): array
    {
        $path = [];
        $seen = [];
        $current = $id;

        while ($current !== null && $this->has($current) && ! isset($seen[$current])) {
            $seen[$current] = true;
            array_unshift($path, $this->names[$current] ?? '');
            $current = $this->parents[$current];
        }

        return $path;
    }
}
