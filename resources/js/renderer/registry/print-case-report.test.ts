import { describe, expect, it } from 'vitest';
import { renderPrintDocument } from '../render/templates';
import { registry } from './print';

const entry = registry['case-report'];

function html(props: object): string {
    return renderPrintDocument(entry, entry.schema.parse(props), { locale: 'en', dir: 'ltr' }, '');
}

describe('case report', () => {
    it('shows the patient, the case head, the case info, the sessions and the templates', () => {
        const page = html(entry.fixture);

        for (const part of [
            'Case Report · Confidential',
            'Generated: Oct 15, 2026',
            'By: Maya Haddad',
            'Rana علي Saleh',
            'File No: P-0042 · Age 36 · Female · +961 71 123 456',
            'Active',
            'Timeline: Jul 01, 2026 · Ongoing',
            'Case info',
            'Moderate',
            'التواء في الركبة اليسرى',
            'Referred by Dr.',
            'Personal Activities: Running',
            'Discharge Summary',
            '6 → 3',
            'Improving steadily',
            'Assigned templates',
            'Pain assessment',
            'Generated Oct 15, 2026 at 09:00',
        ]) {
            expect(page).toContain(part);
        }
        expect(page).not.toContain('Past Medical History');
        expect(page).not.toContain('Pain map');
    });

    it('ends with the latest ICF chart and the changes since the first one, and leaves them out without a chart', () => {
        const page = html(entry.fixture);

        for (const part of ['ICF chart · Week 3 · Jul 20, 2026', 'Contextual factors', 'Climbing stairs', 'دعم العائلة', '+3', 'Changes since Jul 02, 2026', 'Return to training in 4 weeks']) {
            expect(page).toContain(part);
        }

        const without = html({ ...entry.fixture, icf: null });
        expect(without).not.toContain('ICF chart');
        expect(without).not.toContain('Contextual factors');
    });

    it('shows the end date, deleted and unfilled templates, and the empty lines', () => {
        const page = html({
            ...entry.fixture,
            case: { ...entry.fixture.case, end: 'Oct 01, 2026' },
            sessions: [],
            templates: [{ name: null, filledAt: null }],
        });

        expect(page).toContain('→ Oct 01, 2026');
        expect(page).toContain('Deleted template');
        expect(page).toContain('Not yet filled');
        expect(page).toContain('No sessions recorded yet.');

        expect(html({ ...entry.fixture, templates: [] })).toContain('No templates assigned yet.');
    });
});
