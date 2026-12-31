<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

/**
 * The case page tabs a therapist can switch off (Customize layout). Overview always shows, so the rail is never empty.
 * Stored under `ui_preferences.case_tabs.hidden` as the switched-off keys only, so a tab added later shows by default.
 * Mirrors CASE_TABS in resources/js/spa/pages/physio/patients/case/useCaseTab.ts.
 */
final class CaseTabLayout
{
    /** @var list<string> */
    public const array HIDEABLE = ['sessions', 'progress', 'assessments', 'background', 'isncsci', 'icf', 'files'];

    /**
     * The known hidden keys of a stored preferences object, de-duplicated, in tab order.
     *
     * @param  array<array-key, mixed>|null  $preferences
     * @return list<string>
     */
    public static function hidden(?array $preferences): array
    {
        $caseTabs = $preferences['case_tabs'] ?? null;
        $stored = is_array($caseTabs) && is_array($caseTabs['hidden'] ?? null) ? $caseTabs['hidden'] : [];

        return self::normalize($stored);
    }

    /**
     * @param  array<array-key, mixed>  $keys
     * @return list<string>
     */
    public static function normalize(array $keys): array
    {
        return array_values(array_filter(self::HIDEABLE, static fn (string $tab): bool => in_array($tab, $keys, true)));
    }

    /**
     * The preferences object with the case tabs' hidden keys replaced; other keys are kept.
     *
     * @param  array<array-key, mixed>|null  $preferences
     * @param  list<string>  $hidden
     * @return array<array-key, mixed>
     */
    public static function withHidden(?array $preferences, array $hidden): array
    {
        $next = $preferences ?? [];
        $caseTabs = is_array($next['case_tabs'] ?? null) ? $next['case_tabs'] : [];
        $caseTabs['hidden'] = self::normalize($hidden);
        $next['case_tabs'] = $caseTabs;

        return $next;
    }
}
