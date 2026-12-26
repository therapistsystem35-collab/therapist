import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { api } from '../client';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Option, RangePageMeta } from '../types';

/**
 * Admin WhatsApp Messages: /api/admin/whatsapp-messages (AdminWhatsAppMessagesController; Resources in
 * app/Http/Resources/Admin/WhatsAppMessages). Read only: there is no write, so no mutation hook. Ids are
 * EncryptedId strings. A list row never carries a phone or message text; the detail does.
 */

export type WhatsAppStatus = 'queued' | 'sent' | 'delivered' | 'read' | 'not_sent' | 'failed';

/** The server's badge colour name for a status or timeline step. */
export type WhatsAppTone = 'amber' | 'blue' | 'teal' | 'green' | 'red' | 'muted';

export type WhatsAppMessageRow = {
  id: string;
  sent_iso: string;
  sent_label: string;
  sent_date: string;
  sent_time: string;
  sent_relative: string;
  from_name: string;
  from_note: string;
  to_name: string;
  to_note: string;
  is_guardian: boolean;
  /** The template key: reminder_clinic, reminder_private, activation, login_ready, otp, account_locked, subscription_expiry, booking_confirmed, auto_reply. */
  type_key: string;
  type_label: string;
  is_private: boolean;
  about_label: string | null;
  about_title: string | null;
  about_note: string;
  status: WhatsAppStatus | string;
  status_label: string;
  status_tone: WhatsAppTone;
  /** How many of sent, delivered, read it reached (0 to 3). */
  progress: number;
  is_problem: boolean;
  is_backfill: boolean;
  last_update_label: string | null;
  last_update_title: string | null;
  last_update_relative: string | null;
  last_update_iso: string | null;
  /** The status badge tooltip: when it reached each step, one per line. */
  status_title: string;
  /** The plain-language failure reason, on a failed or not-sent row. */
  reason: string | null;
};

/** Each count equals the list total after its card is chosen as the status filter. */
export type WhatsAppSummary = {
  sent: number;
  delivered: number;
  read: number;
  read_percent: number | null;
  /** Not sent plus failed after sending. */
  problems: number;
  not_sent: number;
  failed: number;
  failure_rate: number | null;
  top_reason: { reason: string; label: string; count: number } | null;
};

export type WhatsAppMessageList = {
  data: WhatsAppMessageRow[];
  meta: RangePageMeta;
  summary: WhatsAppSummary;
  options: { therapists: Option[]; reasons: Option[]; per_page: number[] };
  period: { preset: string; from: string | null; to: string; first_message_at: string | null };
};

export type WhatsAppTimelineStep = {
  key: string;
  type: string;
  label: string;
  tone: WhatsAppTone;
  at: string | null;
  at_iso: string | null;
  note: string | null;
  /** Meta's own object, pretty printed; null once pruned. */
  raw: string | null;
  raw_pruned: boolean;
  hint: string | null;
};

export type WhatsAppProblem = {
  stage: string;
  label: string;
  explanation: string;
  what_to_do: string;
  code: string | null;
  title: string | null;
  message: string | null;
  details: string | null;
  reference_url: string;
};

/** The message as sent. The two halves are plain text with WhatsApp's *bold* markers; the second is Arabic. */
export type WhatsAppMessageBody = {
  stored: boolean;
  header: string | null;
  footer: string | null;
  buttons: string[];
  ltr_text: string | null;
  rtl_text: string | null;
  copy_version: string | null;
};

/** `therapist_id` and `patient_id` are EncryptedIds, set only on a reminder. Button codes are never in a detail. */
export type WhatsAppMessageDetail = {
  id: string;
  is_reminder: boolean;
  sent_iso: string;
  sent_label: string;
  from_name: string;
  from_note: string;
  to_name: string;
  to_note: string;
  file_no: string | null;
  is_guardian: boolean;
  recipient_name: string | null;
  phone: string | null;
  therapist_id: string | null;
  patient_id: string | null;
  type_key: string;
  type_label: string;
  is_private: boolean;
  status: WhatsAppStatus | string;
  status_label: string;
  status_tone: WhatsAppTone;
  progress: number;
  is_backfill: boolean;
  appointment_label: string | null;
  location: string | null;
  message: WhatsAppMessageBody;
  problem: WhatsAppProblem | null;
  not_sent_reason: string | null;
  timeline: WhatsAppTimelineStep[];
  taps: { label: string; at: string | null }[];
  clicks: { label: string; at: string | null; by_bot: boolean }[];
  pricing: { category: string; billable: string } | null;
  raw_retention_days: number;
};

/** `period` is a preset (today, 7d, 30d, 90d, all) or `custom`, which sends `from` and `to`. */
export type WhatsAppMessageFilters = {
  search: string;
  status: string;
  therapist: string;
  type: string;
  reason: string;
  source: string;
  period: string;
  from: string;
  to: string;
  perPage: number;
  page: number;
};

const MESSAGES = '/admin/whatsapp-messages';

export function useWhatsAppMessages(filters: WhatsAppMessageFilters) {
  const custom = filters.period === 'custom';

  return useQuery({
    queryKey: queryKeys.admin.whatsappMessages(filters),
    queryFn: async () => (await api.get<WhatsAppMessageList>(MESSAGES, {
      params: {
        q: filters.search || undefined,
        status: filters.status === 'all' ? undefined : filters.status,
        therapist: filters.therapist || undefined,
        type: filters.type === 'all' ? undefined : filters.type,
        reason: filters.reason === 'all' ? undefined : filters.reason,
        source: filters.source === 'all' ? undefined : filters.source,
        period: filters.period,
        from: custom ? filters.from || undefined : undefined,
        to: custom ? filters.to || undefined : undefined,
        per_page: filters.perPage,
        page: filters.page > 1 ? filters.page : undefined,
      },
    })).data,
    placeholderData: keepPreviousData,
  });
}

/** One message in full, loaded when its drawer opens (`id` null keeps it idle). */
export function useWhatsAppMessage(id: string | null) {
  return useQuery({
    queryKey: queryKeys.admin.whatsappMessage(id ?? ''),
    queryFn: async () => (await api.get<{ data: WhatsAppMessageDetail }>(apiUrl(MESSAGES, id ?? ''))).data.data,
    enabled: id !== null,
  });
}
