<?php

declare(strict_types=1);

namespace App\Core\Audit\Enums;

/**
 * What kind of actor produced an audit entry (spec 16.9.2, decision 10).
 *
 * `audit_logs.user_id` alone cannot answer this: it is nullable, and a null means
 * only "no users row", which conflates a system sweep with an anonymous patient
 * acting through a booking link. The System Activity page buckets a null actor as
 * "system", so without this column a patient action is displayed as a system one.
 *
 * Stored alongside `user_id`, never instead of it. Existing rows stay null, which
 * reads as "recorded before actor kinds existed" — deliberately distinct from
 * System.
 */
enum AuditActorType: string
{
    case Patient = 'patient';
    case Therapist = 'therapist';
    case System = 'system';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Patient => 'Patient',
            self::Therapist => 'Therapist',
            self::System => 'System',
            self::Admin => 'Admin',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
