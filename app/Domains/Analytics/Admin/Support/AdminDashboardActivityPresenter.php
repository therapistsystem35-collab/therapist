<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Support;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Models\AuditLog;
use Illuminate\Support\Str;

final class AdminDashboardActivityPresenter
{
    /**
     * @return array{
     *     text: string,
     *     meta: string,
     *     time: string,
     *     badge_label: string,
     *     badge_variant: string,
     * }
     */
    public static function present(AuditLog $log): array
    {
        $definition = self::definitionFor((string) $log->action);

        return [
            'text' => $definition['text'],
            'meta' => self::buildMeta($log, $definition['meta_context']),
            'time' => $log->created_at?->diffForHumans() ?? 'Just now',
            'badge_label' => $definition['badge_label'],
            'badge_variant' => $definition['badge_variant'],
        ];
    }

    /**
     * @return array{text: string, meta_context: string, badge_label: string, badge_variant: string}
     */
    private static function definitionFor(string $action): array
    {
        return match (AuditAction::tryFrom($action)) {
            AuditAction::TherapistCreated,
            AuditAction::TherapistCreatedWithAdminPassword => [
                'text' => 'New therapist account created',
                'meta_context' => 'therapist',
                'badge_label' => 'New',
                'badge_variant' => 'success',
            ],
            AuditAction::TherapistDeleted => [
                'text' => 'Therapist account removed',
                'meta_context' => 'therapist',
                'badge_label' => 'Removed',
                'badge_variant' => 'danger',
            ],
            AuditAction::TherapistPlanChanged => [
                'text' => 'Therapist subscription plan changed',
                'meta_context' => 'plan',
                'badge_label' => 'Billing',
                'badge_variant' => 'neutral',
            ],
            AuditAction::TherapistSubscriptionAssigned,
            AuditAction::TherapistSubscriptionSubscribedDemo => [
                'text' => 'Subscription assigned to therapist',
                'meta_context' => 'plan',
                'badge_label' => 'Billing',
                'badge_variant' => 'success',
            ],
            AuditAction::TherapistSubscriptionCancelled => [
                'text' => 'Therapist subscription cancelled',
                'meta_context' => 'plan',
                'badge_label' => 'Billing',
                'badge_variant' => 'warning',
            ],
            AuditAction::TherapistSubscriptionManualDays => [
                'text' => 'Subscription validity updated',
                'meta_context' => 'plan',
                'badge_label' => 'Billing',
                'badge_variant' => 'neutral',
            ],
            AuditAction::TherapistStorageQuotaChanged => [
                'text' => 'Storage quota updated',
                'meta_context' => 'storage',
                'badge_label' => 'Storage',
                'badge_variant' => 'warning',
            ],
            AuditAction::TherapistActivationMessageSent => [
                'text' => 'Therapist activation message sent',
                'meta_context' => 'therapist',
                'badge_label' => 'Activation',
                'badge_variant' => 'neutral',
            ],
            AuditAction::PatientCreated,
            AuditAction::PatientCreatedWithAdminPassword => [
                'text' => 'New patient record created',
                'meta_context' => 'patient',
                'badge_label' => 'New',
                'badge_variant' => 'success',
            ],
            AuditAction::PatientUnlinked => [
                'text' => 'Patient unlinked from therapist',
                'meta_context' => 'patient',
                'badge_label' => 'Updated',
                'badge_variant' => 'warning',
            ],
            AuditAction::PatientDeactivated => [
                'text' => 'Patient account deactivated',
                'meta_context' => 'patient',
                'badge_label' => 'Status',
                'badge_variant' => 'danger',
            ],
            AuditAction::PatientReactivated => [
                'text' => 'Patient account reactivated',
                'meta_context' => 'patient',
                'badge_label' => 'Status',
                'badge_variant' => 'success',
            ],
            AuditAction::PatientPortalActivationSent,
            AuditAction::PatientPortalActivationResent => [
                'text' => 'Patient portal activation sent',
                'meta_context' => 'patient',
                'badge_label' => 'Activation',
                'badge_variant' => 'neutral',
            ],
            AuditAction::PatientPortalActivated,
            AuditAction::PatientAccountClaimed => [
                'text' => 'Patient completed first login',
                'meta_context' => 'patient',
                'badge_label' => 'OK',
                'badge_variant' => 'success',
            ],
            AuditAction::PatientReportsAccessApproved => [
                'text' => 'Reports access approved',
                'meta_context' => 'patient',
                'badge_label' => 'Access',
                'badge_variant' => 'success',
            ],
            AuditAction::PatientReportsAccessDeclined => [
                'text' => 'Reports access declined',
                'meta_context' => 'patient',
                'badge_label' => 'Access',
                'badge_variant' => 'warning',
            ],
            AuditAction::PatientDocumentUploaded => [
                'text' => 'Patient document uploaded',
                'meta_context' => 'patient',
                'badge_label' => 'Document',
                'badge_variant' => 'neutral',
            ],
            AuditAction::PatientCaseReportDownloaded,
            AuditAction::PatientSessionReportDownloaded => [
                'text' => 'Patient report exported',
                'meta_context' => 'export',
                'badge_label' => 'Export',
                'badge_variant' => 'neutral',
            ],
            AuditAction::SettingsUpdated => [
                'text' => 'Platform settings updated',
                'meta_context' => 'settings',
                'badge_label' => 'Config',
                'badge_variant' => 'neutral',
            ],
            AuditAction::SubscriptionPlanCreated,
            AuditAction::SubscriptionPlanUpdated,
            AuditAction::SubscriptionPlanDeleted => [
                'text' => 'Subscription plan changed',
                'meta_context' => 'plan',
                'badge_label' => 'Plans',
                'badge_variant' => 'neutral',
            ],
            AuditAction::AdminAnalyticsExported => [
                'text' => 'Analytics export completed',
                'meta_context' => 'export',
                'badge_label' => 'Export',
                'badge_variant' => 'neutral',
            ],
            AuditAction::AdminContactSubmissionsExported => [
                'text' => 'Contact submissions export completed',
                'meta_context' => 'export',
                'badge_label' => 'Export',
                'badge_variant' => 'neutral',
            ],
            AuditAction::AuthLoginFailed,
            AuditAction::AuthLoginLocked,
            AuditAction::AuthLoginBlocked => [
                'text' => 'Sign-in security event recorded',
                'meta_context' => 'security',
                'badge_label' => 'Security',
                'badge_variant' => 'warning',
            ],
            default => [
                'text' => self::humanizeAction($action),
                'meta_context' => 'generic',
                'badge_label' => 'Activity',
                'badge_variant' => 'neutral',
            ],
        };
    }

    private static function buildMeta(AuditLog $log, string $context): string
    {
        $actor = $log->user !== null
            ? trim($log->user?->fullName() ?? '')
            : 'System';

        $newValues = is_array($log->new_values) ? $log->new_values : [];

        return match ($context) {
            'therapist' => self::joinMetaParts([
                $actor,
                self::valueFrom($newValues, ['plan_name', 'clinic_address']),
            ]),
            'patient' => self::joinMetaParts([
                $actor,
                self::valueFrom($newValues, ['patient_name', 'reports_status']),
            ]),
            'plan' => self::joinMetaParts([
                $actor,
                self::valueFrom($newValues, ['plan_name', 'name']),
            ]),
            'storage' => self::joinMetaParts([
                $actor,
                self::formatQuotaChange($newValues),
            ]),
            'settings' => self::joinMetaParts([
                $actor,
                'Platform configuration',
            ]),
            'export' => self::joinMetaParts([
                $actor,
                'Compliance or reporting',
            ]),
            'security' => self::joinMetaParts([
                'Authentication',
                self::valueFrom($newValues, ['login_identifier_masked']),
            ]),
            default => self::joinMetaParts([
                $actor,
                self::humanizeAction((string) $log->action),
            ]),
        };
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  list<string>  $keys
     */
    private static function valueFrom(array $values, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $values[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private static function formatQuotaChange(array $values): ?string
    {
        $quotaMb = $values['quota_mb'] ?? null;

        if (! is_numeric($quotaMb)) {
            return null;
        }

        return number_format((float) $quotaMb, 0).' MB quota';
    }

    /**
     * @param  list<string|null>  $parts
     */
    private static function joinMetaParts(array $parts): string
    {
        $clean = array_values(array_filter(
            $parts,
            static fn (?string $part): bool => is_string($part) && trim($part) !== '',
        ));

        return $clean !== [] ? implode(' · ', $clean) : 'Platform activity';
    }

    private static function humanizeAction(string $action): string
    {
        return Str::of($action)
            ->replace('.', ' ')
            ->replace('_', ' ')
            ->title()
            ->toString();
    }
}
