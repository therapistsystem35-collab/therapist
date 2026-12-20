// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, hasText, press, textOf } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { InfoChip } from './InfoChip';

describe('InfoChip', () => {
  it('is a button with onClick, showing its key, value and muted suffix', async () => {
    const onClick = vi.fn();
    const page = await renderPage(<InfoChip label="Cases" value="2 active" suffix="/ 3" onClick={onClick} />);

    const chip = byRole(page.root, 'button', 'Cases 2 active / 3');
    expect(chip?.tagName).toBe('BUTTON');
    await press(chip);
    expect(onClick).toHaveBeenCalledTimes(1);
  });

  it('is a client-side panel link with to', async () => {
    const page = await renderPage(<InfoChip label="Next visit" value="Nov 20 · 10:00 AM" to="/physio-dashboard/patients/appointments?patient_id=abc" />, { path: '/physio-dashboard/patients/profile' });

    const link = byRole(page.root, 'link', 'Next visit Nov 20 · 10:00 AM');
    expect(link?.getAttribute('href')).toBe('/physio-dashboard/patients/appointments?patient_id=abc');
    await press(link);
    expect(page.location().pathname).toBe('/physio-dashboard/patients/appointments');
  });

  it('is plain text with neither', async () => {
    const page = await renderPage(<InfoChip label="Next visit" value="Nov 20" />, { panel: null });

    expect(byRole(page.root, 'button')).toBeNull();
    expect(byRole(page.root, 'link')).toBeNull();
    expect(textOf(page.root.querySelector('[data-slot="info-chip"]'))).toBe('Next visit Nov 20');
    expect(hasText(page.root, 'Next visit')).toBe(true);
  });
});
