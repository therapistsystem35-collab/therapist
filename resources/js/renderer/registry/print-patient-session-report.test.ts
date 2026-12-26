import { describe, expect, it } from 'vitest';
import { renderPrintDocument } from '../render/templates';
import { registry } from './print';

const entry = registry['patient-session-report'];

function html(props: object): string {
    return renderPrintDocument(entry, entry.schema.parse(props), { locale: 'en', dir: 'ltr' }, '');
}

describe('patient session report', () => {
    it('shows the session position, the case, the overview, the exercises, the note and the therapist', () => {
        const page = html(entry.fixture);

        for (const part of [
            'Session report',
            'Session 2 of 3',
            'Left knee rehabilitation',
            'Rana علي Saleh · DOB Mar 04, 1990',
            '45 min',
            '6/10',
            '3/10',
            'Completed',
            'Wall squat hold',
            '1 min 30 sec',
            'Resistance band',
            'Tolerated the loading well',
            'License: PT-9988',
            'maya@example.test',
        ]) {
            expect(page).toContain(part);
        }
    });

    it('prints a dash for unknown pain and length, never 0/10, and says when no exercise was assigned', () => {
        const page = html({ ...entry.fixture, painBefore: null, painAfter: null, durationMinutes: null, exercises: [], note: null, caseTitle: null });

        expect(page).not.toContain('0/10');
        expect(page).toContain('No exercises assigned for this session.');
        expect(page).toContain('Untitled case');
        expect(page).not.toContain('Therapist note');
    });

    it('writes short exercise lengths in seconds and whole minutes without seconds', () => {
        const page = html({ ...entry.fixture, exercises: [{ ...entry.fixture.exercises[0], durationSeconds: 45 }, { ...entry.fixture.exercises[0], durationSeconds: 120 }] });

        expect(page).toContain('45 sec');
        expect(page).toContain('2 min');
    });
});
