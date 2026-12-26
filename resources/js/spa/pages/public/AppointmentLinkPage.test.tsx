// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { allByRole, byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { AppointmentLinkPage } from './AppointmentLinkPage';

const copy = (lang: 'en' | 'ar') => ({
  title: lang === 'en' ? 'Clinic' : 'العيادة',
  map_lead: lang === 'en' ? 'Open the map for directions.' : 'افتح الخريطة',
  contact_lead: lang === 'en' ? 'Call or message the clinic.' : 'اتصل بالعيادة',
  address: lang === 'en' ? 'Address' : 'العنوان',
  phone: lang === 'en' ? 'Phone' : 'الهاتف',
  call: lang === 'en' ? 'Call' : 'اتصال',
  whatsapp: 'WhatsApp',
  no_details: lang === 'en' ? 'The clinic has not added its details yet.' : 'لا تفاصيل',
  gone_title: lang === 'en' ? 'Link not available' : 'الرابط غير متاح',
  gone_lead: lang === 'en' ? 'This appointment link has expired.' : 'انتهت صلاحية الرابط',
});

const found = {
  found: true,
  location_name: 'Hamra Clinic',
  address: 'Hamra Street, Beirut',
  phone_display: '+961 70 123 456',
  phone_e164: '+96170123456',
  copy: { en: copy('en'), ar: copy('ar') },
};

let assign: ReturnType<typeof vi.fn>;
let replace: ReturnType<typeof vi.fn>;

const open = (purpose: 'map' | 'contact', answer: unknown) =>
  renderPage(<AppointmentLinkPage purpose={purpose} />, { path: `/${purpose}/ABC123`, route: `/${purpose}/:code`, panel: null, routes: { [`GET /${purpose}/ABC123`]: answer } });

beforeEach(() => {
  assign = vi.fn();
  replace = vi.fn();
  vi.stubGlobal('location', { ...window.location, assign, replace });
});

afterEach(() => vi.unstubAllGlobals());

describe('AppointmentLinkPage', () => {
  it('loads the link by its code and shows the clinic in English and Arabic', async () => {
    const page = await open('map', found);
    await waitFor(() => hasText(page.root, 'Hamra Clinic'));

    expect(page.api.last('GET /map/ABC123')).toBeDefined();
    expect(hasText(page.root, 'Open the map for directions.')).toBe(true);
    expect(hasText(page.root, 'Hamra Street, Beirut')).toBe(true);
    expect(page.root.querySelector('[data-lang="ar"]')?.getAttribute('dir')).toBe('rtl');
    expect(hasText(page.root, 'افتح الخريطة')).toBe(true);
  });

  it('calls the clinic, or opens WhatsApp without the plus', async () => {
    const open_ = vi.spyOn(window, 'open').mockImplementation(() => null);
    const page = await open('contact', found);
    await waitFor(() => hasText(page.root, 'Call or message the clinic.'));

    await press(byRole(page.root, 'button', 'Call'));
    expect(assign).toHaveBeenCalledWith('tel:+96170123456');

    await press(allByRole(page.root, 'button', 'WhatsApp')[0]);
    expect(open_).toHaveBeenCalledWith('https://wa.me/96170123456', '_blank', 'noopener,noreferrer');
    open_.mockRestore();
  });

  it('says when the clinic has no details, and offers no buttons', async () => {
    const page = await open('contact', { ...found, address: null, phone_display: null, phone_e164: null });
    await waitFor(() => hasText(page.root, 'The clinic has not added its details yet.'));

    expect(byRole(page.root, 'button')).toBeNull();
  });

  it('says the link is gone when it is no longer valid', async () => {
    const page = await open('map', { found: false, copy: found.copy });
    await waitFor(() => hasText(page.root, 'Link not available'));

    expect(hasText(page.root, 'This appointment link has expired.')).toBe(true);
    expect(hasText(page.root, 'Hamra Street, Beirut')).toBe(false);
  });

  it('follows a redirect from the server instead of rendering', async () => {
    const page = await open('map', { redirect: 'https://maps.google.com/?q=Hamra' });
    await waitFor(() => replace.mock.calls.length > 0);

    expect(replace).toHaveBeenCalledWith('https://maps.google.com/?q=Hamra');
    expect(hasText(page.root, 'Hamra Clinic')).toBe(false);
  });
});
