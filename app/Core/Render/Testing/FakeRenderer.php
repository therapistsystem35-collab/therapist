<?php

declare(strict_types=1);

namespace App\Core\Render\Testing;

use App\Core\Render\DTO\RenderedMail;
use App\Core\Render\DTO\RenderedPage;
use App\Core\Render\DTO\RendererHealth;
use App\Core\Render\Exceptions\RendererException;
use App\Core\Render\Exceptions\RendererUnavailableException;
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

    private bool $down = false;

    /** @var array<string, array<string, mixed>> "{kind}:{template}" => props */
    private array $fixtures = [];

    /**
     * What fixture() returns for one template; any other template is unknown.
     *
     * @param  'page'|'mail'|'pdf'  $kind
     * @param  array<string, mixed>  $props
     */
    public function withFixture(string $kind, string $template, array $props): self
    {
        $this->fixtures["{$kind}:{$template}"] = $props;

        return $this;
    }

    public function fixture(string $kind, string $template): array
    {
        if ($this->down) {
            throw new RendererUnavailableException("The fake renderer is down ({$kind} fixture \"{$template}\").");
        }

        return $this->fixtures["{$kind}:{$template}"]
            ?? throw new RendererException("Renderer {$kind} \"{$template}\" refused (404): No {$kind} template named \"{$template}\".");
    }

    /** Every render throws RendererUnavailableException until down(false). */
    public function down(bool $down = true): self
    {
        $this->down = $down;

        return $this;
    }

    public function page(string $template, array $props, string $locale): RenderedPage
    {
        $html = $this->wrap('page', $template, $props, $locale);

        return new RenderedPage(
            html: $html,
            locale: $locale,
            dir: LocaleDirection::for($locale),
            head: '<title>fake:'.$template.'</title>'."\n".'<!--site-assets-->',
            body: $html,
            assets: ['resources/js/spa/styles/site/'.self::area($template).'.css'],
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
        if ($this->down) {
            throw new RendererUnavailableException("The fake renderer is down ({$kind} \"{$template}\").");
        }

        $this->rendered[] = ['kind' => $kind, 'template' => $template, 'locale' => $locale, 'props' => $props];

        return self::payload($template, $props, $locale);
    }

    /** The page sheet a template uses: `marketing.home` is home.css, a blog or error template its track's sheet. */
    private static function area(string $template): string
    {
        [$track, $page] = array_pad(explode('.', $template, 2), 2, '');

        return match ($track) {
            'marketing' => $page,
            'blog', 'errors' => $track,
            default => $template,
        };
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
