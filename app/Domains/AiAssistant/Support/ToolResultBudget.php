<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\AiAssistant\Enums\ToolResultMode;

/**
 * Per-tool field / list / string budgets applied after execute (summary default).
 */
final class ToolResultBudget
{
    /**
     * @return array<string, array{
     *     max_items?: int,
     *     max_string?: int,
     *     top_keys?: list<string>,
     *     list_key?: string,
     *     item_keys?: list<string>
     * }>
     */
    private static function summaryBudgets(): array
    {
        return [
            'searchPatients' => [
                'max_items' => 5,
                'max_string' => 120,
                'top_keys' => ['patients'],
                'list_key' => 'patients',
                'item_keys' => ['id', 'name', 'file_no'],
            ],
            'getPatient' => [
                'max_string' => 160,
                'top_keys' => ['id', 'name', 'file_no', 'status', 'phone', 'email'],
            ],
            'getPatientSummary' => [
                'max_string' => 160,
                'top_keys' => [
                    'patient_id',
                    'name',
                    'case_count',
                    'active_case_titles',
                    'next_appointment',
                    'last_session_date',
                ],
            ],
            'listPatientCases' => [
                'max_items' => 5,
                'max_string' => 120,
                'top_keys' => ['patient_id', 'cases'],
                'list_key' => 'cases',
                'item_keys' => ['id', 'title', 'status', 'body_area'],
            ],
            'listPendingFollowUps' => [
                'max_items' => 5,
                'max_string' => 120,
            ],
            'getTodayAppointments' => [
                'max_items' => 6,
                'max_string' => 80,
                'top_keys' => ['appointments', 'date'],
                'list_key' => 'appointments',
                'item_keys' => ['id', 'date', 'start_time', 'status', 'patient_name'],
            ],
            'getUpcomingAppointments' => [
                'max_items' => 6,
                'max_string' => 80,
                'list_key' => 'appointments',
                'item_keys' => ['id', 'date', 'start_time', 'status', 'patient_name'],
            ],
            'searchAppointments' => [
                'max_items' => 6,
                'max_string' => 80,
                'list_key' => 'appointments',
                'item_keys' => ['id', 'date', 'start_time', 'status', 'patient_name'],
            ],
            'getMissedAppointments' => [
                'max_items' => 6,
                'max_string' => 80,
                'list_key' => 'appointments',
                'item_keys' => ['id', 'date', 'start_time', 'status', 'patient_name'],
            ],
            'getPatientSessions' => [
                'max_items' => 5,
                'max_string' => 120,
            ],
            'searchExercises' => [
                'max_items' => 5,
                'max_string' => 100,
            ],
            'getAssignedExercises' => [
                'max_items' => 5,
                'max_string' => 100,
            ],
            'listTemplates' => [
                'max_items' => 8,
                'max_string' => 80,
            ],
            'commonBodyAreas' => [
                'max_items' => 8,
                'max_string' => 60,
            ],
            'patientCount' => [
                'top_keys' => ['count', 'status'],
            ],
            'appointmentCount' => [
                'top_keys' => ['count', 'start_date', 'end_date', 'status'],
            ],
            'caseCount' => [
                'top_keys' => ['count', 'open_count', 'closed_count', 'status'],
            ],
            'exerciseCount' => [
                'top_keys' => ['total', 'default_library', 'my_custom'],
            ],
            'attendanceRate' => [
                'top_keys' => ['rate', 'attended', 'total', 'start_date', 'end_date'],
            ],
            'getPracticeStats' => [
                'top_keys' => [
                    'start_date',
                    'end_date',
                    'sessions_completed',
                    'sessions_in_period',
                    'active_patients',
                    'new_patients',
                ],
            ],
            'getSubscription' => [
                'top_keys' => [
                    'has_active_subscription',
                    'plan_name',
                    'status',
                    'subscription_ends_at',
                    'days_remaining',
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function apply(string $toolName, array $payload, ToolResultMode $mode): array
    {
        if (isset($payload['error'])) {
            return $payload;
        }

        if ($mode === ToolResultMode::Details) {
            return CompactToolPayload::compact($payload);
        }

        $budget = self::summaryBudgets()[$toolName] ?? null;

        if ($budget === null) {
            return CompactToolPayload::compact(
                $payload,
                max(40, (int) config('ai-assistant.max_tool_string_chars', 240)),
                max(1, min(6, (int) config('ai-assistant.max_tool_list_items', 8))),
            );
        }

        if (isset($budget['top_keys']) && is_array($budget['top_keys'])) {
            /** @var list<string> $topKeys */
            $topKeys = $budget['top_keys'];
            $payload = array_intersect_key($payload, array_flip($topKeys));
        }

        $listKey = $budget['list_key'] ?? null;
        $itemKeys = $budget['item_keys'] ?? null;
        $maxItems = isset($budget['max_items']) ? (int) $budget['max_items'] : null;

        if (is_string($listKey) && isset($payload[$listKey]) && is_array($payload[$listKey])) {
            $list = $payload[$listKey];

            if (array_is_list($list)) {
                if ($maxItems !== null && count($list) > $maxItems) {
                    $list = array_slice($list, 0, $maxItems);
                }

                if (is_array($itemKeys)) {
                    $list = array_map(
                        static function (mixed $item) use ($itemKeys): mixed {
                            if (! is_array($item)) {
                                return $item;
                            }

                            /** @var list<string> $itemKeys */
                            return array_intersect_key($item, array_flip($itemKeys));
                        },
                        $list,
                    );
                }

                $payload[$listKey] = $list;
            }
        } elseif ($maxItems !== null) {
            foreach ($payload as $key => $value) {
                if (is_array($value) && array_is_list($value) && count($value) > $maxItems) {
                    $payload[$key] = array_slice($value, 0, $maxItems);
                }
            }
        }

        $maxString = isset($budget['max_string'])
            ? (int) $budget['max_string']
            : max(40, (int) config('ai-assistant.max_tool_string_chars', 240));
        $maxList = $maxItems ?? max(1, (int) config('ai-assistant.max_tool_list_items', 8));

        return CompactToolPayload::compact($payload, $maxString, $maxList);
    }
}
