<?php

declare(strict_types=1);

namespace App\Core\Audit\Presentation;

use App\Core\Audit\Models\AuditLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class ActivityResolutionContext
{
    /**
     * @param  array<int, array{name: string, role: string, deleted: bool}>  $actors
     * @param  array<string, array<int, array<string, mixed>>>  $subjects
     */
    private function __construct(
        private array $actors,
        private array $subjects,
        private ActivityEntityResolverRegistry $resolverRegistry,
    ) {}

    /** @param Collection<int, AuditLog> $logs */
    public static function forPage(Collection $logs, ActivityEntityResolverRegistry $resolverRegistry): self
    {
        $actorIds = $logs->pluck('user_id')->filter()->map(static fn (mixed $id): int => (int) $id)->unique()->values()->all();
        $actors = $actorIds === [] ? [] : DB::table('users')
            ->whereIn('id', $actorIds)
            ->get(['id', 'first_name', 'middle_name', 'last_name', 'email', 'role', 'deleted_at'])
            ->mapWithKeys(static fn (object $user): array => [(int) $user->id => [
                'name' => self::personName($user),
                'role' => self::roleLabel((string) $user->role),
                'deleted' => $user->deleted_at !== null,
            ]])
            ->all();

        $idsByType = [];
        foreach ($logs as $log) {
            if ($log->entity_id === null) {
                continue;
            }

            $type = $resolverRegistry->canonicalType((string) $log->entity_type);
            $idsByType[$type][] = (int) $log->entity_id;
        }

        foreach ($idsByType as $type => $ids) {
            $idsByType[$type] = array_values(array_unique($ids));
        }

        foreach ($resolverRegistry->referencedIds($logs) as $type => $ids) {
            $idsByType[$type] = array_values(array_unique(array_merge($idsByType[$type] ?? [], $ids)));
        }

        $subjects = [];
        foreach ($idsByType as $type => $ids) {
            $subjects[$type] = $resolverRegistry->resolve($type, $ids);
        }

        return new self($actors, $subjects, $resolverRegistry);
    }

    /** @return array{name: string, role: string, deleted: bool}|null */
    public function actor(?int $id): ?array
    {
        return $id !== null ? ($this->actors[$id] ?? null) : null;
    }

    /** @return array<string, mixed>|null */
    public function subject(?string $type, ?int $id): ?array
    {
        if ($id === null) {
            return null;
        }

        return $this->subjects[$this->resolverRegistry->canonicalType((string) $type)][$id] ?? null;
    }

    public function canonicalType(string $type): string
    {
        return $this->resolverRegistry->canonicalType($type);
    }

    /** @return array<string, mixed>|null */
    public function reference(string $canonicalType, ?int $id): ?array
    {
        return $id !== null ? ($this->subjects[$canonicalType][$id] ?? null) : null;
    }

    private static function personName(object $row): string
    {
        $name = trim(implode(' ', array_filter([
            trim((string) ($row->first_name ?? '')),
            trim((string) ($row->middle_name ?? '')),
            trim((string) ($row->last_name ?? '')),
        ])));

        return $name !== '' ? $name : (trim((string) ($row->email ?? '')) ?: 'Unknown person');
    }

    private static function roleLabel(string $role): string
    {
        return match (strtolower($role)) {
            'admin' => 'Admin',
            'therapist', 'physio' => 'Therapist',
            'patient' => 'Patient',
            default => 'User',
        };
    }
}
