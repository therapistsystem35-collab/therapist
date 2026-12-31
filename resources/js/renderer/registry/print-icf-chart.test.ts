import { describe, expect, it } from 'vitest';
import { renderPrintDocument } from '../render/templates';
import { registry } from './print';

const entry = registry['icf-chart'];

function html(props: object): string {
    return renderPrintDocument(entry, entry.schema.parse(props), { locale: 'en', dir: 'ltr' }, '');
}

describe('icf chart', () => {
    it('shows the patient, the six boxes with their items and qualifiers, the notes and the changes', () => {
        const page = html(entry.fixture);

        for (const part of [
            'ICF Chart · Confidential',
            'Rana علي Saleh',
            'File No: P-0042 · Age 36 · Female',
            'Left knee rehabilitation',
            'ICF chart · Week 3 · Jul 20, 2026',
            'Health condition',
            'Body functions &amp; structures',
            'Activities',
            'Participation',
            'Environmental factors',
            'Personal factors',
            'Contextual factors',
            'Climbing stairs',
            'd4551',
            'دعم العائلة',
            '+3',
            '−2',
            'Return to training in 4 weeks',
            'Changes since Jul 02, 2026',
            'Qualifiers: 0 no problem',
        ]) {
            expect(page).toContain(part);
        }
    });

    it('marks an empty box and leaves out notes and changes without them', () => {
        const page = html({
            ...entry.fixture,
            chart: { ...entry.fixture.chart, title: null, notes: null, items: [] },
            comparedWith: null,
            changes: [],
        });

        expect(page).toContain('ICF chart · Jul 20, 2026');
        expect(page.match(/Nothing recorded/g)).toHaveLength(6);
        expect(page).not.toContain('Changes since');
        expect(page).not.toContain('Notes');
    });

    it('says when no rated item is in both charts', () => {
        expect(html({ ...entry.fixture, changes: [] })).toContain('No rated item appears in both charts.');
    });
});
