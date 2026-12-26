// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole, flush, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { WhatsAppMessagesPage } from './WhatsAppMessages';

const URL = '/admin-dashboard/whatsapp-messages';
const LIST = 'GET /admin/whatsapp-messages';
const ONE = 'GET /admin/whatsapp-messages/:id';

const row = {
  id: 'm1', sent_iso: '2026-01-05T10:00:00+02:00', sent_label: 'Jan 5, 2026 10:00 AM', sent_date: 'Jan 5', sent_time: '10:00 AM', sent_relative: '1 hour ago',
  from_name: 'Dr. Rana', from_note: 'Clinic', to_name: 'Sami Test', to_note: '', is_guardian: true, type_key: 'reminder_clinic', type_label: 'Clinic reminder',
  is_private: false, about_label: null, about_title: null, about_note: '', status: 'failed', status_label: 'Failed', status_tone: 'red', progress: 1,
  is_problem: true, is_backfill: true, last_update_label: null, last_update_title: null, last_update_relative: null, last_update_iso: null, status_title: 'Failed', reason: 'Number not on WhatsApp',
};

const list = {
  data: [row],
  meta: { total: 1, per_page: 50, current_page: 1, last_page: 1, from: 1, to: 1 },
  summary: { sent: 4, delivered: 3, read: 1, read_percent: 33, problems: 2, not_sent: 1, failed: 1, failure_rate: 2.5, top_reason: { reason: 'no_whatsapp', label: 'Number not on WhatsApp', count: 1 } },
  options: { therapists: [], reasons: [{ value: 'no_whatsapp', label: 'Number not on WhatsApp' }], per_page: [50, 100, 200] },
  period: { preset: '7d', from: '2025-12-30', to: '2026-01-05', first_message_at: null },
};

const detail = {
  ...row, is_reminder: false, file_no: null, recipient_name: null, phone: null, therapist_id: null, patient_id: null, appointment_label: null, location: null,
  message: { stored: false, header: null, footer: null, buttons: [], ltr_text: null, rtl_text: null, copy_version: null },
  problem: null, not_sent_reason: null, timeline: [], taps: [], clicks: [], pricing: null, raw_retention_days: 30,
};

describe('admin WhatsApp messages', () => {
  it('shows the cards and row, sets the status from a card without toggling, and opens the details', async () => {
    const page = await renderPage(<WhatsAppMessagesPage />, { path: URL, panel: 'admin', routes: { [LIST]: list, [ONE]: { data: detail } } as never });
    await waitFor(() => hasText(page.root, 'Sami Test'), 'the row');

    for (const text of ['At least 33% of delivered', '2.5%', '1 message', 'Last 7 days', 'Showing 1 to 1 of 1 messages', 'Older record', 'Guardian']) {
      expect(hasText(page.root, text), text).toBe(true);
    }

    const failed = () => page.root.querySelector<HTMLButtonElement>('[data-card="failed"]');
    await press(failed());
    await waitFor(() => page.api.last(LIST)?.params?.status === 'problems', 'the status request');
    await press(failed());
    await flush();
    expect(page.api.last(LIST)?.params?.status).toBe('problems');
    expect(byRole(page.root, 'button', 'Remove filter Status: Not sent or failed')).toBeTruthy();

    await press(byRole(page.root, 'button', 'View message to Sami Test'));
    await waitFor(() => hasText(document.body, 'The text of this message is not stored. It used the approved Clinic reminder template.'), 'the details');
    expect(page.api.unmatched).toEqual([]);
  });
});
