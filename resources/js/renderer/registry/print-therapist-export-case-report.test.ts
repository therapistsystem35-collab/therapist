import { describe, expect, it } from 'vitest';
import { renderPrintDocument } from '../render/templates';
import { registry } from './print';

const entry = registry['therapist-export-case-report'];

function html(props: object): string {
    return renderPrintDocument(entry, entry.schema.parse(props), { locale: 'en', dir: 'ltr' }, '');
}

describe('therapist export case report', () => {
    it('shows the case head, the sessions with their exercises, the pain map and the clinical records', () => {
        const page = html(entry.fixture);

        for (const part of [
            'By: Maya Haddad',
            'Knee · Moderate · Started: Jul 01, 2026 · Closed: Oct 01, 2026',
            'Injury type',
            'Referral &amp; background (patient-level)',
            'Referred by Dr.: Khoury',
            'Medication: Ibuprofen',
            'Discharge summary',
            'Back to running',
            'Session 1 exercises (Jul 20, 2026)',
            'Wall squat hold',
            'Position (from left)',
            '42.0%',
            'Physical assessment',
            'Pain (0–10)',
            'Visible swelling over lateral malleolus',
            'Ibuprofen PRN',
            'Lifestyle',
            'Desk work',
            'Psychological',
            'Mental barriers',
            'Generated Oct 15, 2026 at 09:00',
        ]) {
            expect(page).toContain(part);
        }
    });

    it('leaves out the clinical sections with no data and says when there are no sessions or pain points', () => {
        const page = html({ ...entry.fixture, sessions: [], painPoints: [], physical: null, lifestyle: [], psychological: [] });

        expect(page).toContain('No sessions recorded for this case.');
        expect(page).toContain('No pain map recorded for this case.');
        expect(page).not.toContain('Physical assessment');
        expect(page).not.toContain('Lifestyle');
        expect(page).not.toContain('Psychological');
    });
});
