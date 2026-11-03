<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use App\Core\Render\Testing\FakeRenderer;

/*
| Blog pages are React (Track C of 8-react-only-frontend-plan.md). Under FakeRenderer the default
| suite checks the props the controllers hand to SitePage; the markup is checked against the real
| renderer in tests/Feature/Site/BlogRenderedHtmlTest.php (`renderer` group).
*/

/**
 * The props of the latest `$template` render in this test.
 *
 * @return array<string, mixed>
 */
function blogRenderedProps(string $template): array
{
    $renderer = app(IRenderer::class);
    if (! $renderer instanceof FakeRenderer) {
        throw new LogicException('blogRenderedProps() needs the FakeRenderer.');
    }

    $calls = array_values(array_filter($renderer->rendered(), static fn (array $call): bool => $call['template'] === $template));
    if ($calls === []) {
        throw new LogicException("The renderer was not asked to render \"{$template}\".");
    }

    return $calls[array_key_last($calls)]['props'];
}

/**
 * Titles of the cards (featured first) on a `blog.index` render.
 *
 * @param  array<string, mixed>  $props
 * @return list<string>
 */
function blogIndexTitles(array $props): array
{
    $cards = array_merge($props['featured'] !== null ? [$props['featured']] : [], $props['posts']);

    return array_map(static fn (array $card): string => $card['title'], $cards);
}
