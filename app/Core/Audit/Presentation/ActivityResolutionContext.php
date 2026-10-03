<?php

declare(strict_types=1);

namespace App\Core\Audit\Presentation;

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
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
    ) {}

    /** @param Collection<int, AuditLog> $logs */
    public static function forPage(Collection $logs): self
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

            $type = self::canonicalType((string) $log->entity_type);
            $idsByType[$type][] = (int) $log->entity_id;
        }

        foreach ($idsByType as $type => $ids) {
            $idsByType[$type] = array_values(array_unique($ids));
        }

        $subjects = [];
        foreach ($idsByType as $type => $ids) {
            $subjects[$type] = self::loadSubjects($type, $ids);
        }

        return new self($actors, $subjects);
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

        return $this->subjects[self::canonicalType((string) $type)][$id] ?? null;
    }

    public static function canonicalType(string $type): string
    {
        return match ($type) {
            'users', 'user', User::class => 'user',
            'patient', Patient::class => 'patient',
            'therapist_profile', TherapistProfile::class => 'therapist',
            'injury', Injury::class => 'injury',
            'appointment_schedule', AppointmentSchedule::class => 'appointment',
            'subscription_plan', SubscriptionPlan::class => 'plan',
            default => $type !== '' ? $type : 'record',
        };
    }

    /** @param list<int> $ids @return array<int, array<string, mixed>> */
    private static function loadSubjects(string $type, array $ids): array
    {
        $rows = match ($type) {
            'user' => DB::table('users as u')->whereIn('u.id', $ids)
                ->get(['u.id', 'u.first_name', 'u.middle_name', 'u.last_name', 'u.email', 'u.deleted_at'])
                ->map(static fn (object $row): array => [
                    'id' => (int) $row->id,
                    'kind' => 'person',
                    'name' => self::personName($row),
                    'deleted' => $row->deleted_at !== null,
                ]),
            'patient' => DB::table('patients as p')->leftJoin('users as u', 'u.id', '=', 'p.user_id')->whereIn('p.id', $ids)
                ->get(['p.id', 'p.deleted_at', 'u.first_name', 'u.middle_name', 'u.last_name', 'u.email'])
                ->map(static fn (object $row): array => [
                    'id' => (int) $row->id,
                    'kind' => 'patient',
                    'name' => self::personName($row),
                    'deleted' => $row->deleted_at !== null,
                ]),
            'therapist' => DB::table('therapist_profiles as tp')->leftJoin('users as u', 'u.id', '=', 'tp.user_id')->whereIn('tp.id', $ids)
                ->get(['tp.id', 'u.first_name', 'u.middle_name', 'u.last_name', 'u.email', 'u.deleted_at'])
                ->map(static fn (object $row): array => [
                    'id' => (int) $row->id,
                    'kind' => 'therapist',
                    'name' => self::personName($row),
                    'deleted' => $row->deleted_at !== null,
                ]),
            'injury' => DB::table('injuries as i')
                ->leftJoin('patients as p', 'p.user_id', '=', 'i.user_id')
                ->leftJoin('users as u', 'u.id', '=', 'i.user_id')
                ->whereIn('i.id', $ids)
                ->get(['i.id', 'i.title', 'p.deleted_at as patient_deleted_at', 'u.first_name', 'u.middle_name', 'u.last_name', 'u.email'])
                ->map(static fn (object $row): array => [
                    'id' => (int) $row->id,
                    'kind' => 'case',
                    'name' => self::personName($row),
                    'title' => trim((string) $row->title),
                    'deleted' => $row->patient_deleted_at !== null,
                ]),
            'appointment' => DB::table('appointment_schedules as a')
                ->leftJoin('patients as p', 'p.id', '=', 'a.patient_id')
                ->leftJoin('users as pu', 'pu.id', '=', 'p.user_id')
                ->leftJoin('users as tu', 'tu.id', '=', 'a.therapist_id')
                ->leftJoin('injuries as i', 'i.id', '=', 'a.injury_id')
                ->whereIn('a.id', $ids)
                ->get(['a.id', 'a.date', 'a.time', 'a.location_type', 'a.guest_patient_name', 'pu.first_name', 'pu.middle_name', 'pu.last_name', 'pu.email', 'p.deleted_at as patient_deleted_at', 'tu.first_name as therapist_first_name', 'tu.middle_name as therapist_middle_name', 'tu.last_name as therapist_last_name', 'i.title'])
                ->map(static function (object $row): array {
                    $patient = self::personName($row);
                    if ($patient === 'Unknown person' && trim((string) $row->guest_patient_name) !== '') {
                        $patient = trim((string) $row->guest_patient_name);
                    }

                    return [
                        'id' => (int) $row->id,
                        'kind' => 'appointment',
                        'name' => $patient,
                        'therapist' => trim(implode(' ', array_filter([(string) $row->therapist_first_name, (string) $row->therapist_middle_name, (string) $row->therapist_last_name]))),
                        'title' => trim((string) $row->title),
                        'date' => $row->date !== null ? (string) $row->date : null,
                        'time' => $row->time !== null ? (string) $row->time : null,
                        'location' => $row->location_type !== null ? (string) $row->location_type : null,
                        'deleted' => $row->patient_deleted_at !== null,
                    ];
                }),
            'plan' => DB::table('subscription_plans')->whereIn('id', $ids)->get(['id', 'name'])
                ->map(static fn (object $row): array => ['id' => (int) $row->id, 'kind' => 'plan', 'name' => (string) $row->name, 'deleted' => false]),
            default => collect(),
        };

        return $rows->mapWithKeys(static fn (array $row): array => [$row['id'] => $row])->all();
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
