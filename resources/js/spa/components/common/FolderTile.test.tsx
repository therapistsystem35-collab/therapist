// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { FileTextIcon, HeartIcon } from './icons';
import { FolderTile } from './FolderTile';

describe('FolderTile', () => {
  it('links to its folder on the client, named by title and count, with the tooltip', async () => {
    const page = await renderPage(
      <>
        <FolderTile to="/physio-dashboard/patients/subjective-info?patient_id=abc" icon={FileTextIcon} title="Subjective Info" count="Intake forms" filled tooltip="Overview and demographics" />
        <FolderTile to="/physio-dashboard/patients/medical-history?patient_id=abc" icon={HeartIcon} variant="medical" title="Health Profile" count="Not filled" />
      </>,
      { path: '/physio-dashboard/patients/profile' },
    );

    const intake = byRole(page.root, 'link', 'Subjective Info Intake forms');
    expect(intake?.getAttribute('title')).toBe('Overview and demographics');
    expect(intake?.querySelector('svg')?.closest('[aria-hidden="true"]')).not.toBeNull();
    expect(byRole(page.root, 'link', 'Health Profile Not filled')?.hasAttribute('title')).toBe(false);

    await press(intake);
    expect(page.location().pathname).toBe('/physio-dashboard/patients/subjective-info');
  });
});
