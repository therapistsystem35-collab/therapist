<?php

declare(strict_types=1);

namespace App\Core\Render\Exceptions;

use RuntimeException;

/** The renderer refused the request (unknown template, bad token, …): a bug or a config error, not retried. */
class RendererException extends RuntimeException {}
