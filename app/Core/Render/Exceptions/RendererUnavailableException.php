<?php

declare(strict_types=1);

namespace App\Core\Render\Exceptions;

/**
 * The renderer is down, timed out, answered 5xx, is not configured, or its circuit is open.
 * Pages fall back to client rendering; mail and PDF jobs let the queue retry.
 */
final class RendererUnavailableException extends RendererException {}
