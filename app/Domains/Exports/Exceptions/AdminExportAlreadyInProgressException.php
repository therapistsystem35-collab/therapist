<?php

declare(strict_types=1);

namespace App\Domains\Exports\Exceptions;

use RuntimeException;

final class AdminExportAlreadyInProgressException extends RuntimeException {}
