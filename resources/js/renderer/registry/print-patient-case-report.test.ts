import { describe, expect, it } from 'vitest';
import { renderPrintDocument } from '../render/templates';
import { registry } from './print';

const entry = registry['patient-case-report'];

function html(props: object): string {
    return renderPrintDocument(entry, entry.schema.parse(props), { locale: 'en', dir: 'ltr' }, '');
}

describe('patient case report', () => {
    it('shows the case, the key facts, the referral background, the summary, the sessions and the therapist', () => {
        const page = html(entry.fixture);

        for (const part of [
            'Case Report',
            'Report available: Oct 15, 2026',
            'Left knee rehabilitation',
            'DOB Mar 04, 1990',
            'Case period: Jul 01, 2026 – Oct 01, 2026',
            'التواء في الركبة اليسرى',
            'Dr. Khoury',
            'Date of referral:',
            'Chief Complaint',
            'Knee pain on stairs',
            'Personal Activities: Running',
            'Quadriceps weakness after the sprain',
            '45 min',
            'Wall squat hold',
            'License: PT-9988',
        ]) {
            expect(page).toContain(part);
        }
        expect(page).not.toContain('Past Medical History');
    });

    it('says when there is no background, no notes and no sessions', () => {
        const empty = { ...entry.fixture.referral, date: null, complaint: null, healthStatus: null, activities: { personal: null, work: null, devices: null } };
        const page = html({ ...entry.fixture, referral: empty, notes: null, sessions: [], casePeriod: null });

        expect(page).toContain('No referral or activity background recorded for this case.');
        expect(page).toContain('No case notes recorded.');
        expect(page).toContain('No sessions recorded for this case.');
        expect(page).not.toContain('Case period');
    });
});
