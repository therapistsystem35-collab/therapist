<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

/**
 * Maps hallucinated / vendor-specific tool names onto catalog tools.
 */
final class ToolNameAlias
{
    /** @var array<string, string> */
    private const ALIASES = [
        'getappointmenthistory' => 'searchAppointments',
        'getappointments' => 'searchAppointments',
        'appointmenthistory' => 'searchAppointments',
        'listappointments' => 'searchAppointments',
        'getsessionnotes' => 'getLastSession',
        'getsessionhistory' => 'getPatientSessions',
        'listsessions' => 'getPatientSessions',
        'getsessions' => 'getPatientSessions',
        'getlastsession' => 'getLastSession',
        'lastsession' => 'getLastSession',
        'getpatientinfo' => 'getPatient',
        'getpatientdetails' => 'getPatient',
        'patientdetails' => 'getPatient',
    ];

    public static function resolve(string $name): string
    {
        $name = trim($name);

        if ($name === '') {
            return '';
        }

        $key = strtolower($name);

        return self::ALIASES[$key] ?? $name;
    }
}
