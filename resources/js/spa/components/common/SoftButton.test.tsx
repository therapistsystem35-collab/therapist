// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { SoftButton } from './SoftButton';

describe('SoftButton', () => {
  it('wears its tone and size classes and runs onClick', async () => {
    const onClick = vi.fn();
    const page = await renderPage(
      <SoftButton tone="danger" size="action" onClick={onClick}>
        Missed
      </SoftButton>,
      { panel: null },
    );
    const button = byRole(page.root, 'button', 'Missed');

    expect(button?.className).toContain('bg-soft-danger');
    expect(button?.className).toContain('min-h-11');
    expect(button?.getAttribute('type')).toBe('button');
    await press(button);
    expect(onClick).toHaveBeenCalledTimes(1);
  });

  it('draws the status, neutral, primary and success tones', async () => {
    const page = await renderPage(
      <>
        <SoftButton tone="danger-status">Status</SoftButton>
        <SoftButton tone="neutral" size="modal">Neutral</SoftButton>
        <SoftButton tone="primary" size="modal">Primary</SoftButton>
        <SoftButton tone="success" size="action">Success</SoftButton>
      </>,
      { panel: null },
    );

    expect(byRole(page.root, 'button', 'Status')?.className).toContain('bg-status-danger');
    expect(byRole(page.root, 'button', 'Neutral')?.className).toContain('border-control-border');
    expect(byRole(page.root, 'button', 'Primary')?.className).toContain('px-5');
    expect(byRole(page.root, 'button', 'Success')?.className).toContain('bg-appt-complete');
  });

  it('shows the busy label, sets aria-busy and disables while busy', async () => {
    const onClick = vi.fn();
    const page = await renderPage(
      <SoftButton tone="info" busy busyLabel="Updating…" onClick={onClick}>
        Scheduled
      </SoftButton>,
      { panel: null },
    );
    const button = byRole(page.root, 'button', 'Updating…');

    expect(button).not.toBeNull();
    expect(button?.getAttribute('aria-busy')).toBe('true');
    expect((button as HTMLButtonElement).disabled).toBe(true);
    await press(button);
    expect(onClick).not.toHaveBeenCalled();
  });

  it('draws the compact size and keeps aria-disabled and focus on a locked button', async () => {
    const onClick = vi.fn();
    const page = await renderPage(
      <SoftButton tone="info" size="compact" aria-disabled="true" onClick={onClick}>
        Export
      </SoftButton>,
      { panel: null },
    );
    const button = byRole(page.root, 'button', 'Export') as HTMLButtonElement;

    expect(button.className).toContain('text-[11px]');
    expect(button.getAttribute('aria-disabled')).toBe('true');
    expect(button.disabled).toBe(false);
  });
});
