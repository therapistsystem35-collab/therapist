<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Enums;

enum PortalAccessBadge: string
{
    case Active = 'active';
    case AwaitingFirstLogin = 'awaiting_first_login';
    case ActivationPending = 'activation_pending';
    case NotActivated = 'not_activated';
}
