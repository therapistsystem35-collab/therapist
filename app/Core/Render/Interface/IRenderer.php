<?php

declare(strict_types=1);

namespace App\Core\Render\Interface;

use App\Core\Render\DTO\RenderedMail;
use App\Core\Render\DTO\RenderedPage;
use App\Core\Render\DTO\RendererHealth;
use App\Core\Render\Exceptions\RendererException;

/**
 * The Node renderer service (resources/js/renderer): React pages, React Email
 * templates and PDF print templates. `$template` is a key in its registry;
 * `$props` must pass that template's schema.
 *
 * @throws RendererException on every method except health()
 */
interface IRenderer
{
    /** @param  array<string, mixed>  $props */
    public function page(string $template, array $props, string $locale): RenderedPage;

    /** @param  array<string, mixed>  $props */
    public function mail(string $template, array $props, string $locale): RenderedMail;

    /**
     * @param  array<string, mixed>  $props
     * @return string The PDF bytes
     */
    public function pdf(string $template, array $props, string $locale): string;

    /**
     * The fixture props a template is registered with, for the local /_dev previews. The
     * renderer only serves them outside NODE_ENV=production.
     *
     * @param  'page'|'mail'|'pdf'  $kind
     * @return array<string, mixed>
     */
    public function fixture(string $kind, string $template): array;

    /** Never throws: an unreachable renderer is reported in the result. */
    public function health(): RendererHealth;
}
