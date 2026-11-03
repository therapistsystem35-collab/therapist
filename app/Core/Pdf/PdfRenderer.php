<?php

declare(strict_types=1);

namespace App\Core\Pdf;

use App\Core\Export\ExportBinary;
use App\Core\Render\Interface\IRenderer;

/**
 * PDFs from React print templates in resources/js/print, registered in renderer/registry/print.ts
 * and printed by the renderer's Chromium (8-react-only-frontend-plan.md S4.4, Track F).
 *
 * Export actions build the props and call this; they never touch a view. A renderer outage throws
 * RendererUnavailableException: queued exports are retried by the queue.
 */
final class PdfRenderer
{
    public function __construct(
        private readonly IRenderer $renderer,
    ) {}

    /**
     * @param  array<string, mixed>  $props  Must pass the template's schema
     * @return string The PDF bytes
     */
    public function render(string $template, array $props, ?string $locale = null): string
    {
        return $this->renderer->pdf($template, $props, self::locale($locale));
    }

    /**
     * @param  array<string, mixed>  $props
     */
    public function binary(string $template, array $props, string $fileName, ?string $locale = null): ExportBinary
    {
        return new ExportBinary(
            contents: $this->render($template, $props, $locale),
            fileName: $fileName,
            mimeType: 'application/pdf',
        );
    }

    private static function locale(?string $locale): string
    {
        return ($locale ?? app()->getLocale()) === 'ar' ? 'ar' : 'en';
    }
}
