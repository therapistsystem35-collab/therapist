<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

/**
 * Deterministic plain-text replies for simple single-tool results (skip continue LLM).
 *
 * Never finalizes when the tool answer shape conflicts with the user ask
 * (e.g. a count tool for a list/names ask), or when a lookup collection is empty.
 */
final class FormatDirectToolReply
{
    /** @var list<string> */
    private const ALLOWLIST = [
        'patientCount',
        'appointmentCount',
        'caseCount',
        'exerciseCount',
        'attendanceRate',
        'getTodayAppointments',
        'getPatientSummary',
        'getSubscription',
        'getPracticeStats',
        'searchPatients',
    ];

    /** Tools that only answer "how many / totals". */
    /** @var list<string> */
    private const COUNT_TOOLS = [
        'patientCount',
        'appointmentCount',
        'caseCount',
        'exerciseCount',
        'attendanceRate',
    ];

    /**
     * Collection keys whose empty array means "lookup failed / no matches"
     * (not a legitimate empty calendar-style answer).
     *
     * @var array<string, string>
     */
    private const LOOKUP_COLLECTION_KEYS = [
        'searchPatients' => 'patients',
    ];

    public static function isAllowlisted(string $toolName): bool
    {
        return in_array($toolName, self::ALLOWLIST, true);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function format(string $toolName, array $payload, string $userMessage = ''): ?string
    {
        if (isset($payload['error']) || ! self::isAllowlisted($toolName)) {
            return null;
        }

        if ($userMessage !== '' && ! self::isCompatibleWithAsk($toolName, $userMessage)) {
            return null;
        }

        if (self::isEmptyLookupCollection($toolName, $payload)) {
            return null;
        }

        return match ($toolName) {
            'patientCount' => self::countLine('patients', $payload),
            'appointmentCount' => self::countLine('appointments', $payload),
            'exerciseCount' => self::exerciseCount($payload),
            'caseCount' => self::caseCount($payload),
            'attendanceRate' => self::attendance($payload),
            'getTodayAppointments' => self::todayAppointments($payload),
            'getPatientSummary' => self::patientSummary($payload),
            'getSubscription' => self::subscription($payload),
            'getPracticeStats' => self::practiceStats($payload),
            'searchPatients' => self::searchPatients($payload, $userMessage),
            default => null,
        };
    }

    public static function isCompatibleWithAsk(string $toolName, string $userMessage): bool
    {
        if (! in_array($toolName, self::COUNT_TOOLS, true)) {
            return true;
        }

        // Count tools must not finalize list/identity asks — continue LLM instead.
        if (DetectAskShape::wantsList($userMessage) || DetectAskShape::wantsIdentity($userMessage)) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function isEmptyLookupCollection(string $toolName, array $payload): bool
    {
        $key = self::LOOKUP_COLLECTION_KEYS[$toolName] ?? null;

        if ($key === null || ! isset($payload[$key]) || ! is_array($payload[$key])) {
            return false;
        }

        return $payload[$key] === [];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function countLine(string $noun, array $payload): ?string
    {
        if (! isset($payload['count']) || ! is_numeric($payload['count'])) {
            return null;
        }

        $count = (int) $payload['count'];
        $status = isset($payload['status']) && is_string($payload['status']) && $payload['status'] !== 'all'
            ? ' ('.$payload['status'].')'
            : '';

        return "You have {$count} {$noun}{$status}.";
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function exerciseCount(array $payload): ?string
    {
        if (! isset($payload['total']) || ! is_numeric($payload['total'])) {
            return null;
        }

        return 'You have '.(int) $payload['total'].' exercises in your library.';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function caseCount(array $payload): ?string
    {
        if (isset($payload['count']) && is_numeric($payload['count'])) {
            $status = isset($payload['status']) && is_string($payload['status'])
                ? $payload['status']
                : 'cases';

            return 'You have '.(int) $payload['count'].' '.$status.' cases.';
        }

        $open = isset($payload['open_count']) && is_numeric($payload['open_count'])
            ? (int) $payload['open_count']
            : null;
        $closed = isset($payload['closed_count']) && is_numeric($payload['closed_count'])
            ? (int) $payload['closed_count']
            : null;

        if ($open === null && $closed === null) {
            return null;
        }

        $parts = [];
        if ($open !== null) {
            $parts[] = "Open cases: {$open}";
        }
        if ($closed !== null) {
            $parts[] = "Closed cases: {$closed}";
        }

        return implode("\n", $parts);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function attendance(array $payload): ?string
    {
        if (! isset($payload['rate']) || ! is_numeric($payload['rate'])) {
            return null;
        }

        $rate = $payload['rate'];
        $line = "Attendance rate: {$rate}%";

        if (isset($payload['attended'], $payload['total']) && is_numeric($payload['attended']) && is_numeric($payload['total'])) {
            $line .= ' ('.(int) $payload['attended'].' of '.(int) $payload['total'].' visits)';
        }

        return $line;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function todayAppointments(array $payload): ?string
    {
        $date = isset($payload['date']) && is_string($payload['date']) ? $payload['date'] : 'today';
        $rows = isset($payload['appointments']) && is_array($payload['appointments'])
            ? $payload['appointments']
            : null;

        if ($rows === null) {
            return null;
        }

        if ($rows === []) {
            return "No appointments on {$date}.";
        }

        $lines = ["Appointments on {$date}:"];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $time = isset($row['start_time']) ? (string) $row['start_time'] : '';
            $name = isset($row['patient_name']) && is_string($row['patient_name'])
                ? $row['patient_name']
                : 'Patient';
            $status = isset($row['status']) ? (string) $row['status'] : '';
            $lines[] = trim("{$time} — {$name}".($status !== '' ? " ({$status})" : ''));
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function patientSummary(array $payload): ?string
    {
        if (! isset($payload['name']) || ! is_string($payload['name']) || $payload['name'] === '') {
            return null;
        }

        $lines = ['Name: '.$payload['name']];

        if (isset($payload['patient_id']) && is_numeric($payload['patient_id'])) {
            $lines[] = 'Patient id: '.(int) $payload['patient_id'];
        }
        if (isset($payload['case_count']) && is_numeric($payload['case_count'])) {
            $lines[] = 'Cases: '.(int) $payload['case_count'];
        }
        if (isset($payload['next_appointment']) && is_string($payload['next_appointment']) && $payload['next_appointment'] !== '') {
            $lines[] = 'Next appointment: '.$payload['next_appointment'];
        }
        if (isset($payload['last_session_date']) && is_string($payload['last_session_date']) && $payload['last_session_date'] !== '') {
            $lines[] = 'Last session: '.$payload['last_session_date'];
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function subscription(array $payload): ?string
    {
        $plan = isset($payload['plan_name']) && is_string($payload['plan_name'])
            ? $payload['plan_name']
            : null;
        $status = isset($payload['status']) && is_string($payload['status']) ? $payload['status'] : null;

        if ($plan === null && $status === null) {
            return null;
        }

        $lines = [];
        if ($plan !== null) {
            $lines[] = 'Plan: '.$plan;
        }
        if ($status !== null) {
            $lines[] = 'Status: '.$status;
        }
        if (isset($payload['subscription_ends_at']) && is_string($payload['subscription_ends_at'])) {
            $lines[] = 'Ends: '.$payload['subscription_ends_at'];
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function practiceStats(array $payload): ?string
    {
        $lines = [];
        foreach ([
            'active_patients' => 'Active patients',
            'new_patients' => 'New patients',
            'sessions_completed' => 'Sessions completed',
            'sessions_in_period' => 'Sessions in period',
        ] as $key => $label) {
            if (isset($payload[$key]) && is_numeric($payload[$key])) {
                $lines[] = $label.': '.(int) $payload[$key];
            }
        }

        return $lines === [] ? null : implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function searchPatients(array $payload, string $userMessage): ?string
    {
        $patients = isset($payload['patients']) && is_array($payload['patients'])
            ? $payload['patients']
            : null;

        if ($patients === null || $patients === []) {
            return null;
        }

        if (count($patients) === 1 && is_array($patients[0])) {
            $row = $patients[0];
            $name = isset($row['name']) ? (string) $row['name'] : 'Patient';
            $file = isset($row['file_no']) ? (string) $row['file_no'] : '';
            $id = isset($row['id']) ? (string) $row['id'] : '';

            return trim("Name: {$name}\n".($file !== '' ? "File No: {$file}\n" : '').($id !== '' ? "Id: {$id}" : ''));
        }

        // Explicit list asks: name the matches. Otherwise let the LLM disambiguate.
        if ($userMessage !== '' && DetectAskShape::wantsList($userMessage)) {
            return self::namedEntityList('Patients', $patients);
        }

        return null;
    }

    /**
     * @param  list<mixed>  $rows
     */
    private static function namedEntityList(string $heading, array $rows): ?string
    {
        $lines = [$heading.':'];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $name = isset($row['name']) && is_string($row['name']) && $row['name'] !== ''
                ? $row['name']
                : null;

            if ($name === null) {
                continue;
            }

            $file = isset($row['file_no']) && is_string($row['file_no']) && $row['file_no'] !== ''
                ? ' ('.$row['file_no'].')'
                : '';

            $lines[] = "- {$name}{$file}";
        }

        return count($lines) > 1 ? implode("\n", $lines) : null;
    }
}
