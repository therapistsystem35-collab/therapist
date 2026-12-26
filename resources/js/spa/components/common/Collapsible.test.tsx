// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { Collapsible } from './Collapsible';

function Section(props: { persistKey?: string; defaultOpen?: boolean; forceOpen?: boolean }) {
  return (
    <Collapsible {...props}>
      <Collapsible.Trigger>Medical history</Collapsible.Trigger>
      <Collapsible.Content>
        <p>Knee surgery in 2019</p>
      </Collapsible.Content>
    </Collapsible>
  );
}

afterEach(() => window.localStorage.clear());

describe('Collapsible', () => {
  it('opens and closes from its trigger, starting from defaultOpen', async () => {
    const page = await renderPage(<Section defaultOpen />);
    const trigger = byRole(page.root, 'button', 'Medical history');
    expect(trigger?.getAttribute('aria-expanded')).toBe('true');
    expect(hasText(page.root, 'Knee surgery in 2019')).toBe(true);

    await press(trigger);
    expect(trigger?.getAttribute('aria-expanded')).toBe('false');
    expect(hasText(page.root, 'Knee surgery in 2019')).toBe(false);
  });

  it('remembers open or closed under its persistKey', async () => {
    window.localStorage.setItem('physio.case.history', 'true');
    const page = await renderPage(<Section persistKey="physio.case.history" />);
    expect(byRole(page.root, 'button', 'Medical history')?.getAttribute('aria-expanded')).toBe('true');

    await press(byRole(page.root, 'button', 'Medical history'));
    expect(window.localStorage.getItem('physio.case.history')).toBe('false');
  });

  it('ignores a stored value that is not true or false', async () => {
    window.localStorage.setItem('physio.case.history', 'yes');
    const page = await renderPage(<Section persistKey="physio.case.history" />);

    expect(byRole(page.root, 'button', 'Medical history')?.getAttribute('aria-expanded')).toBe('false');
  });

  it('opens with forceOpen over a stored closed state', async () => {
    window.localStorage.setItem('physio.case.history', 'false');
    const page = await renderPage(<Section persistKey="physio.case.history" forceOpen />);

    expect(hasText(page.root, 'Knee surgery in 2019')).toBe(true);
  });
});
