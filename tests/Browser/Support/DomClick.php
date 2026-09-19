<?php

declare(strict_types=1);

namespace Tests\Browser\Support;

/**
 * Playwright's locator click() can hang forever on Livewire/Alpine controls
 * (overlays, no full navigation). Native DOM click bypasses that wait.
 */
final class DomClick
{
    public static function selector(mixed $page, string $selector): void
    {
        $page->script(sprintf(
            <<<'JS'
                (() => {
                    const nodes = [...document.querySelectorAll(%s)];
                    if (nodes.length === 0) {
                        throw new Error('DomClick: missing selector ' + %s);
                    }
                    const el = nodes.find((node) => {
                        const style = window.getComputedStyle(node);
                        if (style.display === 'none' || style.visibility === 'hidden') {
                            return false;
                        }
                        const rect = node.getBoundingClientRect();
                        return rect.width > 0 && rect.height > 0;
                    }) || nodes[0];
                    el.click();
                })()
                JS,
            json_encode($selector, JSON_THROW_ON_ERROR),
            json_encode($selector, JSON_THROW_ON_ERROR),
        ));
    }

    /**
     * Click a button/link whose visible label equals $text (whitespace-normalized).
     * Scoped to $withinSelector when provided.
     */
    public static function text(mixed $page, string $text, string $withinSelector = 'body'): void
    {
        $page->script(sprintf(
            <<<'JS'
                (() => {
                    const root = document.querySelector(%s) || document.body;
                    const needle = %s.replace(/\s+/g, ' ').trim();
                    const candidates = root.querySelectorAll('button, a, [role="button"], [role="tab"], label');
                    for (const el of candidates) {
                        const style = window.getComputedStyle(el);
                        if (style.display === 'none' || style.visibility === 'hidden') {
                            continue;
                        }
                        const label = (el.innerText || el.textContent || '').replace(/\s+/g, ' ').trim();
                        if (label === needle || label.endsWith(needle) || label.startsWith(needle)) {
                            el.click();
                            return;
                        }
                    }
                    throw new Error('DomClick: missing clickable text ' + needle);
                })()
                JS,
            json_encode($withinSelector, JSON_THROW_ON_ERROR),
            json_encode($text, JSON_THROW_ON_ERROR),
        ));
    }
}
