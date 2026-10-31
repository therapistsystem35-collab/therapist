<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Enums;

/**
 * The two button links in a WhatsApp appointment message: /map/{code} and /contact/{code}.
 */
enum AppointmentLinkPurpose: string
{
    case Map = 'map';
    case Contact = 'contact';
}
