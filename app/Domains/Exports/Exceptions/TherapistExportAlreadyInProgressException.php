<?php

declare(strict_types=1);

namespace App\Domains\Exports\Exceptions;

use DomainException;

final class TherapistExportAlreadyInProgressException extends DomainException {}
