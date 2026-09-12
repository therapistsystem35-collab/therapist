<?php

declare(strict_types=1);

namespace App\Domains\AdminAnalytics\Support;

use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Users\Presenters\UserNamePresenter;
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
        return match ($action) {
            'therapist.created',
            'therapist.created_with_admin_password' => [
                'text' => 'New therapist account created',
                'meta_context' => 'therapist',
                'badge_label' => 'New',
                'badge_variant' => 'success',
            ],
            'therapist.deleted' => [
                'text' => 'Therapist account removed',
                'meta_context' => 'therapist',
                'badge_label' => 'Removed',
                'badge_variant' => 'danger',
            ],
            'therapist.plan_changed' => [
                'text' => 'Therapist subscription plan changed',
                'meta_context' => 'plan',
                'badge_label' => 'Billing',
                'badge_variant' => 'neutral',
            ],
            'therapist.subscription_assigned',
            'therapist.subscription_subscribed_demo' => [
                'text' => 'Subscription assigned to therapist',
                'meta_context' => 'plan',
                'badge_label' => 'Billing',
                'badge_variant' => 'success',
            ],
            'therapist.subscription_cancelled' => [
                'text' => 'Therapist subscription cancelled',
                'meta_context' => 'plan',
                'badge_label' => 'Billing',
                'badge_variant' => 'warning',
            ],
            'therapist.subscription_manual_days' => [
                'text' => 'Subscription validity updated',
                'meta_context' => 'plan',
                'badge_label' => 'Billing',
                'badge_variant' => 'neutral',
            ],
            'therapist.storage_quota_changed' => [
                'text' => 'Storage quota updated',
                'meta_context' => 'storage',
                'badge_label' => 'Storage',
                'badge_variant' => 'warning',
            ],
            'therapist.activation_message_sent' => [
                'text' => 'Therapist activation message sent',
                'meta_context' => 'therapist',
                'badge_label' => 'Activation',
                'badge_variant' => 'neutral',
            ],
            'patient.created',
            'patient.created_with_admin_password' => [
                'text' => 'New patient record created',
                'meta_context' => 'patient',
                'badge_label' => 'New',
                'badge_variant' => 'success',
            ],
            'patient.unlinked' => [
                'text' => 'Patient unlinked from therapist',
                'meta_context' => 'patient',
                'badge_label' => 'Updated',
                'badge_variant' => 'warning',
            ],
            'patient.deactivated' => [
                'text' => 'Patient account deactivated',
                'meta_context' => 'patient',
                'badge_label' => 'Status',
                'badge_variant' => 'danger',
            ],
            'patient.reactivated' => [
                'text' => 'Patient account reactivated',
                'meta_context' => 'patient',
                'badge_label' => 'Status',
                'badge_variant' => 'success',
            ],
            'patient.portal_activation_sent',
            'patient.portal_activation_resent' => [
                'text' => 'Patient portal activation sent',
                'meta_context' => 'patient',
                'badge_label' => 'Activation',
                'badge_variant' => 'neutral',
            ],
            'patient.portal_activated',
            'patient.account_claimed' => [
                'text' => 'Patient completed first login',
                'meta_context' => 'patient',
                'badge_label' => 'OK',
                'badge_variant' => 'success',
            ],
            'patient.reports_access_approved' => [
                'text' => 'Reports access approved',
                'meta_context' => 'patient',
                'badge_label' => 'Access',
                'badge_variant' => 'success',
            ],
            'patient.reports_access_declined' => [
                'text' => 'Reports access declined',
                'meta_context' => 'patient',
                'badge_label' => 'Access',
                'badge_variant' => 'warning',
            ],
            'patient.document_uploaded' => [
                'text' => 'Patient document uploaded',
                'meta_context' => 'patient',
                'badge_label' => 'Document',
                'badge_variant' => 'neutral',
            ],
            'patient.case_report_downloaded',
            'patient.session_report_downloaded' => [
                'text' => 'Patient report exported',
                'meta_context' => 'export',
                'badge_label' => 'Export',
                'badge_variant' => 'neutral',
            ],
            'settings.updated' => [
                'text' => 'Platform settings updated',
                'meta_context' => 'settings',
                'badge_label' => 'Config',
                'badge_variant' => 'neutral',
            ],
            'subscription_plan.created',
            'subscription_plan.updated',
            'subscription_plan.deleted' => [
                'text' => 'Subscription plan changed',
                'meta_context' => 'plan',
                'badge_label' => 'Plans',
                'badge_variant' => 'neutral',
            ],
            'admin.analytics_exported' => [
                'text' => 'Analytics export completed',
                'meta_context' => 'export',
                'badge_label' => 'Export',
                'badge_variant' => 'neutral',
            ],
            'admin.contact_submissions_exported' => [
                'text' => 'Contact submissions export completed',
                'meta_context' => 'export',
                'badge_label' => 'Export',
                'badge_variant' => 'neutral',
            ],
            'auth.login.failed',
            'auth.login.locked',
            'auth.login.blocked' => [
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
            ? trim(UserNamePresenter::format($log->user))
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
