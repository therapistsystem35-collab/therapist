// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { reply, type Handler } from '@/test/api';
import { choose, byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { HomeRelationship, PatientHome } from '../../lib/api/patient/home';
import { PersonProvider } from '@/components/patient/PersonPicker';
import { HomePage, CarePage } from './HomePage';

const HOME = 'GET /patient/home';

const relationship = (id: string, name: string, extra: Partial<HomeRelationship> = {}): HomeRelationship => ({
  personKey: 'person-1',
  therapistKey: `therapist-${id}`,
  patientName: 'Rana Haddad',
  latest: null,
  encryptedId: id,
  status: 'approved',
  therapist: { name, type: 'Sports physio', phone: '+96170123456', phoneDisplay: '+961 70 123 456', email: 'maya@example.test' },
  isActive: true,
  caseCount: 2,
  countdownValue: null,
  countdownUnit: null,
  expired: false,
  ...extra,
});

function home(extra: Partial<PatientHome> = {}): { data: PatientHome } {
  return {
    data: {
      bookingEnabled: false,
      people: [],
      guardian: null,
      notices: [],
      canBook: true,
      stats: { therapists: 1, active: 1, files: 4 },
      relationships: [relationship('enc/r1', 'Dr. Maya Saab')],
      ...extra,
    },
  };
}

const open = (routes: Record<string, Handler> = {}, care=true) =>
  renderPage(care?<CarePage/>:<HomePage />, { path: care?'/patient-dashboard/care':'/patient-dashboard', route: '/patient-dashboard/*', panel: 'patient', routes: { [HOME]: home(), ...routes } });

async function loaded(routes: Record<string, Handler> = {}, care=true) {
  const page = await open(routes,care);
  await waitFor(() => byRole(page.root,'heading',care?'Care':'Home'));
  return page;
}

describe('patient HomePage', () => {
  it.each([false, true])('omits the profile row for a single patient (care page: %s)', async (care) => {
    const page = await loaded({
      [HOME]: home({ people: [{ key: 'self', self: true, name: 'Rana', patientId: 'a' }] }),
    }, care);
    expect(hasText(page.root, 'My profile')).toBe(false);
    expect(byRole(page.root, 'combobox', 'Switch profile')).toBeNull();
  });

  it('shows no booking code on the care team cards (the code lives on the profile page)', async () => {
    const page = await loaded();

    expect(document.querySelectorAll('[data-booking-code]')).toHaveLength(0);
    expect(byRole(page.root, 'button', 'Copy booking code')).toBeNull();
    expect(hasText(page.root, 'Booking code')).toBe(false);
  });

  it('shows the counts and an approved therapist with contact links and the way into the record', async () => {
    const page = await loaded();

    expect(page.meta().title).toBe('Care');
    expect(page.root.querySelector('[data-book-appointment-link]')).toBeNull();
    expect(byRole(page.root, 'img', '1 connected therapist')).not.toBeNull();
    expect(hasText(page.root, 'Therapist')).toBe(true);
    expect(hasText(page.root, '2 cases on record')).toBe(true);
    expect(byRole(page.root, 'link', /\+961 70 123 456/)?.getAttribute('href')).toBe('tel:+96170123456');
    expect(byRole(page.root, 'link', /maya@example.test/)?.getAttribute('href')).toBe('mailto:maya@example.test');

    await press(byRole(page.root, 'link', 'View treatment cases with Dr. Maya Saab'));
    expect(page.location().pathname).toBe('/patient-dashboard/therapist/enc%2Fr1');
  });

  it('links directly to the approved case exercises and hides links on pending records', async () => {
    const latest = { date: '2026-11-02', caseId: 'case/1', sessionId: 's2', title: null };
    const page = await loaded({
      [HOME]: home({
        relationships: [
          relationship('r1', 'Dr. Maya', { latest }),
          relationship('r2', 'Dr. Omar', { status: 'pending', latest: { ...latest, caseId: 'pending' } }),
        ],
      }),
    });

    expect(page.root.querySelector('a[href="/patient-dashboard/case/pending"]')).toBeNull();
    await press(byRole(page.root, 'link', /Latest exercises/));
    expect(page.location().pathname).toBe('/patient-dashboard/case/case%2F1');
  });

  it('uses the right plural for cases, the countdown and the counts', async () => {
    const page = await loaded({
      [HOME]: home({
        stats: { therapists: 2, active: 1, files: 1 },
        relationships: [
          relationship('r1', 'Dr. One', { caseCount: 1 }),
          relationship('r2', 'Dr. Two', { status: 'pending', countdownValue: 1, countdownUnit: 'hour', caseCount: 0 }),
        ],
      }),
    });

    expect(hasText(page.root, '1 case on record')).toBe(true);
    expect(hasText(page.root, '1 hour remaining to approve')).toBe(true);
    expect(byRole(page.root, 'img', '2 connected therapists')).not.toBeNull();
    expect(byRole(page.root, 'img', '1 total file')).not.toBeNull();
  });

  it('names a therapist without a name "Your therapist"', async () => {
    const base = relationship('enc/r1', 'x');
    const page = await loaded({ [HOME]: home({ relationships: [{ ...base, therapist: { ...base.therapist, name: null } }] }) });

    expect(byRole(page.root, 'link', 'View treatment cases with Your therapist')).not.toBeNull();
  });

  it('switches care and the next appointment together for a family', async () => {
    const page = await renderPage(<PersonProvider><HomePage /></PersonProvider>, {
      path: '/patient-dashboard', panel: 'patient', routes: {
        [HOME]: home({bookingEnabled:true, people:[
          {key:'self',self:true,name:'Rana',patientId:'a'}, {key:'child',self:false,name:'Karim',patientId:'b'}
        ], relationships:[relationship('a','Dr. Maya',{personKey:'self', latest:{date:'2026-12-12',sessionId:'s1',caseId:'c1',title:null}}),relationship('b','Dr. Omar',{personKey:'child',latest:{date:'2026-12-14',sessionId:'s2',caseId:'c2',title:null}})]}),
        'GET /patient/booking/mine': {data:{rows:[{state:'confirmed',personKey:'child',when:'Tuesday morning',start:Date.now()/1000+9000}]}}
      }
    });
    const picker = await waitFor(()=>byRole(page.root,'combobox','Switch profile'));
    expect(picker.closest('header')?.querySelector('h1')?.textContent).toBe('Home');
    expect(hasText(page.root,'Dr. Maya')).toBe(true);
    expect(hasText(page.root,'Dr. Omar')).toBe(false);
    expect(hasText(page.root,'Tuesday morning')).toBe(false);
    await choose(picker,'child');
    await waitFor(()=>hasText(page.root,'Tuesday morning'));
    expect(hasText(page.root,'Dr. Omar')).toBe(true);
    expect(hasText(page.root,'Dr. Maya')).toBe(false);
  });

  it('goes to booking only when the patient can book', async () => {
    const page = await loaded({},false);
    expect(page.root.querySelector('[data-pt*="therapist"]')).toBeNull();
    expect(byRole(page.root,'link',/Your care team/)?.getAttribute('href')).toBe('/patient-dashboard/care');
    await press(byRole(page.root, 'link', 'Book an appointment'));
    expect(page.location().pathname).toBe('/patient-dashboard/online-booking');
    page.unmount();

    const noBooking = await loaded({ [HOME]: home({ canBook: false }) },false);
    expect(byRole(noBooking.root, 'link', 'Book an appointment')).toBeNull();
  });

  it('directs patients to Care for pending approval without duplicating the controls on Home', async () => {
    const pending = relationship('r2','Dr. Omar',{status:'pending'});
    const page = await loaded({[HOME]:home({relationships:[pending]})},false);
    expect(byRole(page.root,'link',/Review a request for report access/)?.getAttribute('href')).toBe('/patient-dashboard/care');
    expect(byRole(page.root,'button','Approve')).toBeNull();
    expect(byRole(page.root,'button','Decline')).toBeNull();
  });

  it('approves or declines a pending reports request', async () => {
    const pending = relationship('r2', 'Dr. Omar Khalil', { status: 'pending', countdownValue: 3, countdownUnit: 'day', caseCount: 0 });
    const page = await loaded({
      [HOME]: home({ relationships: [pending] }),
      'POST /patient/relationships/r2/approve': home({ relationships: [{ ...pending, status: 'approved' }] }),
      'POST /patient/relationships/r2/decline': { data: { updated: true } },
    });
    expect(hasText(page.root, 'Pending approval')).toBe(true);
    expect(hasText(page.root, '3 days remaining to approve')).toBe(true);

    await press(byRole(page.root, 'button', 'Decline'));
    expect(page.api.calls('POST /patient/relationships/r2/decline')).toHaveLength(0);
    await press(page.root.querySelector('[data-confirm]'));
    await waitFor(() => page.api.calls('POST /patient/relationships/r2/decline').length === 1);

    await press(byRole(page.root, 'button', 'Approve'));
    await waitFor(() => page.api.calls('POST /patient/relationships/r2/approve').length === 1);
  });

  it('offers nothing to press on an expired, waiting or declined request', async () => {
    const page = await loaded({
      [HOME]: home({
        relationships: [
          relationship('r3', 'Dr. Expired', { status: 'pending', expired: true }),
          relationship('r4', 'Dr. Waiting', { status: 'not_applicable' }),
          relationship('r5', 'Dr. Declined', { status: 'declined' }),
        ],
      }),
    });

    expect(byRole(page.root, 'button', /^Expired$/)?.hasAttribute('disabled')).toBe(true);
    expect(byRole(page.root, 'button', 'Awaiting access')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(page.root, 'button', 'Unavailable')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(page.root, 'button', 'Approve')).toBeNull();
  });

  it('shows whose account a guardian is viewing, and dismisses a care team notice', async () => {
    const page = await loaded({
      [HOME]: home({ guardian: { firstName: 'Lina' }, notices: [{ personKey: 'person-1', patientId: 'n1', title: 'New therapist', message: 'Dr. Maya joined your care team.' }] }),
      'POST /patient/relationships/n1/dismiss-notice': { data: { updated: true } },
    },false);

    expect(hasText(page.root, "Viewing: Lina's account")).toBe(true);
    expect(hasText(page.root, 'Dr. Maya joined your care team.')).toBe(true);
    await press(byRole(page.root, 'button', 'Dismiss notice'));
    await waitFor(() => page.api.calls('POST /patient/relationships/n1/dismiss-notice').length === 1);
  });

  it('says there are no reports yet without a care team, and retries a failed load', async () => {
    const empty = await loaded({ [HOME]: home({ relationships: [], stats: { therapists: 0, active: 0, files: 0 } }) });
    expect(hasText(empty.root, 'No reports yet')).toBe(true);
    empty.unmount();

    const failed = await open({ [HOME]: reply(500, {}) });
    await waitFor(() => byRole(failed.root, 'alert'));
    failed.api.on(HOME, home());
    await press(byRole(failed.root, 'button', 'Try again'));
    await waitFor(() => hasText(failed.root, 'Dr. Maya Saab'));
  });
});
