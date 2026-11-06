import { t } from '@/lib/i18n/t';
import { useMutation } from '@tanstack/react-query';
import axios from 'axios';
import { toast } from '../toast/toast';
import { axiosMessage } from './errors';

type ExportBody = Record<string, unknown>;

/**
 * Queues a server export on its panel URL (these routes sit outside `/api`). The server answers with
 * the toast copy; the file arrives later as a Download notification. True when the request succeeded.
 */
export async function queuePanelExport(url: string, body: ExportBody): Promise<boolean> {
  try {
    const response = await axios.post<{ status?: 'queued' | 'already_in_progress'; title?: string; body?: string }>(url, body, {
      withCredentials: true,
      withXSRFToken: true,
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    });
    toast({
      title: response.data.title ?? t('kit.lib_api_queue_panel_export.export_queued'),
      body: response.data.body,
      status: response.data.status === 'already_in_progress' ? 'warning' : 'info',
    });

    return true;
  } catch (error) {
    toast({ title: t('kit.lib_api_queue_panel_export.export_failed'), body: axiosMessage(error) || t('kit.lib_api_queue_panel_export.the_export_could_not_be_queued'), status: 'danger' });

    return false;
  }
}

/**
 * `queuePanelExport` for an export button: `isPending` is its busy state, and `mutate`'s `onSuccess`
 * gets whether the export was queued. `toBody` maps the page's variables to the request fields.
 */
export function useQueuePanelExport<TVariables = ExportBody>(url: string, toBody?: (variables: TVariables) => ExportBody) {
  return useMutation({
    mutationFn: (variables: TVariables) => queuePanelExport(url, toBody ? toBody(variables) : (variables as ExportBody)),
  });
}
