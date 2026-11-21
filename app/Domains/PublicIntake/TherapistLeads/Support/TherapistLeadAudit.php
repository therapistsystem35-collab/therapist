<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Support;

/**
 * System Activity action names and entity type for lead changes. Single create and edit are
 * not logged; single delete, import and every bulk action are.
 */
final class TherapistLeadAudit
{
    public const string ENTITY_TYPE = 'therapist_leads';

    public const string IMPORTED = 'therapist_leads.imported';

    public const string BULK_UPDATED = 'therapist_leads.bulk_updated';

    public const string BULK_DELETED = 'therapist_leads.bulk_deleted';

    public const string EXPORTED = 'therapist_leads.exported';

    public const string DELETED = 'therapist_leads.deleted';
}
