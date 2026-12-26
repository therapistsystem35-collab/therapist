import type { Lead } from '@/lib/api/admin/leads';

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

export const formatCount = (value: number) => value.toLocaleString('en-US');
export const plural = (count: number, word: string) => (count === 1 ? word : `${word}s`);

/** 'YYYY-MM-DD' as main writes it ('j M Y'); empty stays empty. */
export function formatDate(date: string): string {
  const [year, month, day] = date.split('-').map(Number);
  return date === '' ? '' : `${day} ${MONTHS[month - 1]} ${year}`;
}

const joinParts = (parts: (string | null)[], glue: string) => [...new Set(parts.map((part) => (part ?? '').trim()).filter(Boolean))].join(glue);

/**
 * Who a lead is across refetches: the encrypted id differs in every response, while the server keeps phone, Instagram
 * and email unique between leads (a lead has at least one).
 */
export const leadKey = (lead: Lead) => `${lead.phone}|${lead.instagram_handle}|${lead.email}`;

export const tableMeta = (lead: Lead) => joinParts([lead.type_label, lead.city, lead.region], ' · ');

export const drawerMeta = (lead: Lead) => joinParts([lead.type_label, joinParts([lead.city, lead.region], ', ')], ' · ');

/** The one contact a row shows: the phone, else the Instagram handle, else the email. */
export const contactText = (lead: Lead) => lead.phone_display || (lead.instagram_handle !== '' ? `@${lead.instagram_handle}` : lead.email);

export function sourceMeta(lead: Lead): string {
  const followers = lead.followers === null ? '' : `${new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 }).format(lead.followers).toLowerCase()} followers`;
  return joinParts([followers, lead.found_at === '' ? '' : `Found ${formatDate(lead.found_at)}`], ' · ');
}

export function notRecorded(lead: Lead): string {
  const missing = Object.entries({
    type: lead.type === '',
    city: lead.city === '',
    region: lead.region === '',
    source: lead.source === '',
    phone: lead.phone === '',
    Instagram: lead.instagram_handle === '',
    email: lead.email === '',
    website: lead.website === '',
    followers: lead.followers === null,
    'found date': lead.found_at === '',
  }).filter(([, isMissing]) => isMissing).map(([name]) => name);
  return missing.length > 0 ? `Not recorded: ${missing.join(', ')}` : '';
}

/** Five page numbers around the current one, as main shows them. */
export function pageWindow(current: number, last: number): number[] {
  if (last <= 1) return [];
  const start = Math.max(1, Math.min(current - 2, last - 4));
  return Array.from({ length: Math.min(last, start + 4) - start + 1 }, (_, index) => start + index);
}
