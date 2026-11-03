<?php

declare(strict_types=1);

namespace App\Core\Render\Testing;

use App\Core\Render\DTO\RenderedMail;
use App\Core\Render\DTO\RenderedPage;
use App\Core\Render\DTO\RendererHealth;
use App\Core\Render\Interface\IRenderer;
use App\Core\Render\Support\LocaleDirection;
use PHPUnit\Framework\Assert;

/**
 * Pest stand-in for the Node renderer (bound when config('renderer.fake')).
 *
 * Output is a stable wrapper: `<!--fake-render:{template}-->` followed by the
 * JSON of {dir, locale, props, template} with every object's keys sorted, so a
 * test can assert on the exact props a caller sent. PDFs start with `%PDF-FAKE`.
 */
final class FakeRenderer implements IRenderer
{
    /** @var list<array{kind: string, template: string, locale: string, props: array<string, mixed>}> */
    private array $rendered = [];

    public function page(string $template, array $props, string $locale): RenderedPage
    {
        return new RenderedPage(
            html: $this->wrap('page', $template, $props, $locale),
            locale: $locale,
            dir: LocaleDirection::for($locale),
        );
    }

    public function mail(string $template, array $props, string $locale): RenderedMail
    {
        $body = $this->wrap('mail', $template, $props, $locale);

        return new RenderedMail(html: $body, text: $body, subject: "fake:{$template}");
    }

    public function pdf(string $template, array $props, string $locale): string
    {
        return '%PDF-FAKE'.$this->wrap('pdf', $template, $props, $locale);
    }

    public function health(): RendererHealth
    {
        return new RendererHealth(reachable: true, browser: 'up', build: 'fake');
    }

    /**
     * @param  array<string, mixed>  $props
     */
    public static function payload(string $template, array $props, string $locale): string
    {
        return '<!--fake-render:'.$template.'-->'.json_encode(
            self::sortKeys([
                'template' => $template,
                'locale' => $locale,
                'dir' => LocaleDirection::for($locale),
                'props' => $props,
            ]),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );
    }

    /** @return list<array{kind: string, template: string, locale: string, props: array<string, mixed>}> */
    public function rendered(): array
    {
        return $this->rendered;
    }

    /**
     * @param  (callable(array<string, mixed>): bool)|null  $props
     */
    public function assertRendered(string $template, ?callable $props = null, ?string $kind = null): void
    {
        $matches = array_filter(
            $this->rendered,
            fn (array $call): bool => $call['template'] === $template
                && ($kind === null || $call['kind'] === $kind)
                && ($props === null || $props($call['props']) === true),
        );

        Assert::assertNotEmpty($matches, "The renderer was not asked to render \"{$template}\" with the expected props.");
    }

    public function assertNothingRendered(): void
    {
        Assert::assertSame([], $this->rendered, 'The renderer was asked to render something.');
    }

    /**
     * @param  array<string, mixed>  $props
     */
    private function wrap(string $kind, string $template, array $props, string $locale): string
    {
        $this->rendered[] = ['kind' => $kind, 'template' => $template, 'locale' => $locale, 'props' => $props];

        return self::payload($template, $props, $locale);
    }

    private static function sortKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $sorted = array_map(self::sortKeys(...), $value);

        if (! array_is_list($sorted)) {
            ksort($sorted);
        }

        return $sorted;
    }
}
