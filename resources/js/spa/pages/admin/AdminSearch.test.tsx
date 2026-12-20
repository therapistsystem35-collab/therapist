// @vitest-environment jsdom
import { expect, it, vi } from 'vitest';
import { byRole, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import AdminSearch from './AdminSearch';

it('searches only available directories and opens a match by its encoded id', async () => {
  const onSelect = vi.fn();
  const page = await renderPage(
    <AdminSearch items={[{ key: '/admin-dashboard/patients', label: 'Patients' }]} onSelect={onSelect} onClose={() => {}} />,
    {
      panel: 'admin',
      path: '/admin-dashboard',
      routes: {
        'GET /admin/patients': { data: [{ id: 'p/1', name: 'Rana', file_no: 'P100', therapist: null }] },
      },
    },
  );
  await typeInto(byRole(page.root, 'combobox'), '7100');
  const result = await waitFor(() => byRole(page.root, 'option', /Rana/));
  expect(page.api.calls('GET /admin/therapists')).toHaveLength(0);
  await press(result);
  expect(onSelect).toHaveBeenCalledWith(expect.objectContaining({ key: '/admin-dashboard/patient-detail?patient=p%2F1' }));
});
