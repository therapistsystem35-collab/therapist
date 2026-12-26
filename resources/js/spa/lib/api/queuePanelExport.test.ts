import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { bodyOf, invalid, reply, stubApi, type ApiStub } from '@/test/api';
import { t } from '../i18n/t';
import { toast } from '../toast/toast';
import { queuePanelExport } from './queuePanelExport';

vi.mock('../toast/toast', () => ({ toast: vi.fn() }));

const url = '/physio-dashboard/physio-exports/patients';
let stub: ApiStub;

beforeEach(() => {
  stub = stubApi();
  vi.mocked(toast).mockClear();
});

afterEach(() => stub.restore());

describe('queuePanelExport', () => {
  it('posts the filters to the panel URL and shows the server copy', async () => {
    stub.on(`POST ${url}`, { status: 'queued', title: 'Export queued', body: 'You will get a notification.' });

    expect(await queuePanelExport(url, { period: 'month' })).toBe(true);
    expect(bodyOf(stub.last(`POST ${url}`))).toEqual({ period: 'month' });
    expect(toast).toHaveBeenCalledWith({ title: 'Export queued', body: 'You will get a notification.', status: 'info' });
  });

  it('warns when the same export is already running, and has its own title without one', async () => {
    stub.on(`POST ${url}`, { status: 'already_in_progress' });

    expect(await queuePanelExport(url, {})).toBe(true);
    expect(toast).toHaveBeenCalledWith({ title: t('kit.lib_api_queue_panel_export.export_queued'), body: undefined, status: 'warning' });
  });

  it('shows the first validation message, or a fallback, when the export could not be queued', async () => {
    stub.on(`POST ${url}`, invalid({ date_from: ['The from date is required.'] }));
    expect(await queuePanelExport(url, {})).toBe(false);
    expect(toast).toHaveBeenLastCalledWith({
      title: t('kit.lib_api_queue_panel_export.export_failed'),
      body: 'The from date is required.',
      status: 'danger',
    });

    stub.on(`POST ${url}`, reply(500, {}));
    expect(await queuePanelExport(url, {})).toBe(false);
    expect(toast).toHaveBeenLastCalledWith(expect.objectContaining({ body: t('kit.lib_api_queue_panel_export.the_export_could_not_be_queued'), status: 'danger' }));
  });
});
