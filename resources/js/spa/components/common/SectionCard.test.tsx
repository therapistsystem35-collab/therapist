// @vitest-environment jsdom
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { SectionCard } from './SectionCard';

const KEY = 'test.section-card.open';

afterEach(() => {
  window.localStorage.clear();
});

function bodyOf(toggle: HTMLElement | null): HTMLElement | null {
  const id = toggle?.getAttribute('aria-controls');
  return id ? document.getElementById(id) : null;
}

describe('SectionCard', () => {
  it('folds its body from the header, remembers the choice and swaps the subtitle', async () => {
    const page = await renderPage(
      <SectionCard eyebrow="Patient information" subtitle="Demographics and contact" collapsedSubtitle="Show details" badge={<span>Active</span>} toggleLabel="Patient information, Active patient" collapsible persistKey={KEY}>
        <a href="tel:+96181995000">+961 81 995 000</a>
      </SectionCard>,
      { panel: null },
    );

    const toggle = byRole(page.root, 'button', 'Patient information, Active patient');
    expect(toggle?.getAttribute('aria-expanded')).toBe('true');
    expect(bodyOf(toggle)?.hasAttribute('inert')).toBe(false);
    expect(byRole(page.root, 'link', '+961 81 995 000')).not.toBeNull();
    expect(byRole(page.root, 'heading', /Patient information/)?.tagName).toBe('H2');
    expect(hasText(page.root, 'Demographics and contact')).toBe(true);
    expect(window.localStorage.getItem(KEY)).toBe('true');

    await press(toggle);
    expect(toggle?.getAttribute('aria-expanded')).toBe('false');
    expect(bodyOf(toggle)?.hasAttribute('inert')).toBe(true);
    expect(byRole(page.root, 'link', '+961 81 995 000')).toBeNull();
    expect(hasText(page.root, 'Show details')).toBe(true);
    expect(hasText(page.root, 'Demographics and contact')).toBe(false);
    expect(window.localStorage.getItem(KEY)).toBe('false');

    await press(toggle);
    expect(toggle?.getAttribute('aria-expanded')).toBe('true');
    expect(window.localStorage.getItem(KEY)).toBe('true');
  });

  it('starts from the stored state, then from defaultOpen when nothing is stored', async () => {
    window.localStorage.setItem(KEY, 'false');
    const stored = await renderPage(<SectionCard eyebrow="Info" collapsible persistKey={KEY} defaultOpen>body</SectionCard>, { panel: null });
    expect(byRole(stored.root, 'button')?.getAttribute('aria-expanded')).toBe('false');
    stored.unmount();
    window.localStorage.clear();

    const fresh = await renderPage(<SectionCard eyebrow="Info" collapsible persistKey={KEY} defaultOpen={false}>body</SectionCard>, { panel: null });
    expect(byRole(fresh.root, 'button')?.getAttribute('aria-expanded')).toBe('false');
    expect(window.localStorage.getItem(KEY)).toBe('false');
  });

  it('follows open / onOpenChange when controlled, and stores nothing', async () => {
    const onOpenChange = vi.fn();
    function Controlled() {
      const [open, setOpen] = useState(false);
      return (
        <SectionCard eyebrow="Info" collapsible open={open} persistKey={KEY} onOpenChange={(next) => { onOpenChange(next); setOpen(next); }}>
          <button type="button">Inside</button>
        </SectionCard>
      );
    }
    const page = await renderPage(<Controlled />, { panel: null });

    const toggle = byRole(page.root, 'button', 'Info');
    expect(toggle?.getAttribute('aria-expanded')).toBe('false');
    expect(byRole(page.root, 'button', 'Inside')).toBeNull();

    await press(toggle);
    expect(onOpenChange).toHaveBeenCalledWith(true);
    expect(toggle?.getAttribute('aria-expanded')).toBe('true');
    expect(byRole(page.root, 'button', 'Inside')).not.toBeNull();
    expect(window.localStorage.getItem(KEY)).toBeNull();
  });

  it('in toolbar mode, puts the chevron after the toolbar and names the body as a region', async () => {
    const page = await renderPage(
      <SectionCard
        collapsible
        toolbarStart={<input type="search" aria-label="Search cases" />}
        toolbarEnd={<button type="button">New case</button>}
        toggleLabel="Toggle cases list"
        bodyLabel="Cases list"
      >
        <table><tbody><tr><td>Knee sprain</td></tr></tbody></table>
      </SectionCard>,
      { panel: null },
    );

    expect(byRole(page.root, 'heading')).toBeNull();
    expect(byRole(page.root, 'textbox', 'Search cases')).not.toBeNull();
    const buttons = Array.from(page.root.querySelectorAll('button')).map((button) => button.getAttribute('aria-label') ?? button.textContent);
    expect(buttons).toEqual(['New case', 'Toggle cases list']);

    const toggle = byRole(page.root, 'button', 'Toggle cases list');
    expect(byRole(page.root, 'region', 'Cases list')).toBe(bodyOf(toggle));

    await press(toggle);
    expect(toggle?.getAttribute('aria-expanded')).toBe('false');
    expect(bodyOf(toggle)?.hasAttribute('inert')).toBe(true);
    expect(byRole(page.root, 'button', 'New case')).not.toBeNull();
  });

  it('names a toolbar chevron from the kit copy when the page gives no label', async () => {
    const page = await renderPage(<SectionCard collapsible toolbarEnd={<span />}>body</SectionCard>, { panel: null });

    expect(byRole(page.root, 'button', 'Show or hide this section')?.getAttribute('aria-expanded')).toBe('true');
  });

  it('has no toggle and never folds unless collapsible', async () => {
    const page = await renderPage(
      <SectionCard eyebrow="Patient information" subtitle="Demographics and contact" collapsedSubtitle="Show details">
        <a href="mailto:maya@example.test">maya@example.test</a>
      </SectionCard>,
      { panel: null },
    );

    expect(byRole(page.root, 'button')).toBeNull();
    expect(byRole(page.root, 'heading', /Patient information/)).not.toBeNull();
    expect(byRole(page.root, 'link', 'maya@example.test')).not.toBeNull();
    expect(hasText(page.root, 'Show details')).toBe(false);
  });
});
