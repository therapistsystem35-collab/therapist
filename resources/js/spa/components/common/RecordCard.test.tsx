// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { RecordCard } from './RecordCard';

describe('RecordCard', () => {
  it('shows the title, subtitle, status, the non-empty details and the aside, with no link without `to`', async () => {
    const page = await renderPage(
      <RecordCard title="Knee sprain" subtitle="Sports injury" status="Active" details={['Knee', null, '']} aside="Nov 10, 2026" />,
      { panel: null },
    );

    expect(byRole(page.root, 'listitem')?.textContent).toBe('Knee sprainSports injuryActiveKneeNov 10, 2026');
    expect(byRole(page.root, 'link')).toBeNull();
  });

  it('opens the record from its title link, named by the label, while its actions stay their own buttons', async () => {
    const acted = vi.fn();
    const page = await renderPage(
      <RecordCard title="Knee sprain" label="View case Knee sprain" to="/physio-dashboard/patients/case?case_id=c1" actions={<button type="button" onClick={acted}>Edit</button>} />,
      { path: '/physio-dashboard/patients/profile' },
    );

    await press(byRole(page.root, 'button', 'Edit'));
    expect(acted).toHaveBeenCalledTimes(1);
    expect(page.location().pathname).toBe('/physio-dashboard/patients/profile');

    await press(byRole(page.root, 'link', 'View case Knee sprain'));
    expect(page.location().pathname).toBe('/physio-dashboard/patients/case');
    expect(page.location().search).toBe('?case_id=c1');
  });
});
