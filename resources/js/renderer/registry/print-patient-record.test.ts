import { describe, expect, it } from 'vitest';
import { renderPrintDocument } from '../render/templates';
import { registry } from './print';

const entry = registry['patient-record'];

function html(props: object): string {
    return renderPrintDocument(entry, entry.schema.parse(props), { locale: 'en', dir: 'ltr' }, '');
}

describe('patient record', () => {
    it('prints every requested section with its rows, Arabic as typed', () => {
        const page = html(entry.fixture);

        for (const part of [
            'Patient Record · Confidential',
            'Rana علي Saleh',
            'File No: P-0042 · Age 36 · Female · +961 71 123 456 · Blood type: O+',
            'Personal information',
            'Lebanese',
            'سلمى',
            'Patient-level referral fields',
            'Referred by Dr.: Khoury',
            'Medications',
            'Ongoing',
            'Medical history',
            'Allergy',
            'Penicillin',
            'No surgical history recorded.',
            'No previous rehabilitation recorded.',
            'Cases, sessions, examinations &amp; documents',
            'التواء في الركبة اليسرى',
            'Session 1 exercises (Jul 20, 2026)',
            'Physical examination',
            'ROM &amp; strength recorded',
            'Ibuprofen PRN',
            'mri.pdf',
            'Clinical notes &amp; assessment forms',
            'Profile note · Oct 15, 2026',
            'Pain assessment · Jul 20, 2026 · Case: Left knee rehabilitation · Session Jul 20, 2026',
            'Pain level',
        ]) {
            expect(page).toContain(part);
        }
        expect(page).not.toContain('Some sections were truncated');
    });

    it('leaves out the sections that were not asked for', () => {
        const page = html({ ...entry.fixture, personal: null, referral: null, medications: null, medicalHistory: null, surgicalHistory: null, rehabilitation: null, notes: null });

        expect(page).toContain('Cases, sessions, examinations');
        for (const title of ['Personal information', 'Patient-level referral fields', 'Medications', 'Medical history', 'Surgical history', 'Previous rehabilitation', 'Clinical notes &amp; assessment forms']) {
            expect(page).not.toContain(`>${title}</h2>`);
        }
    });

    it('says when a section is empty or was truncated', () => {
        const page = html({ ...entry.fixture, truncated: true, cases: [], notes: { profile: null, forms: [] }, medications: [] });

        expect(page).toContain('Some sections were truncated to keep this export bounded.');
        expect(page).toContain('No cases recorded.');
        expect(page).toContain('No clinical notes or assessment forms recorded.');
        expect(page).toContain('No medications recorded.');
    });
});
