<?php

declare(strict_types=1);

namespace App\Domains\Patients\Enums;

enum PortalIdentitySaveMode: string
{
    case IdentityOnly = 'identity_only';
    case Overview = 'overview';
}
