import { describe, expect, it } from 'vitest';
import { renderPrintDocument } from '../render/templates';
import { registry } from './print';

const entry = registry['analytics-report'];

function html(props: object): string {
    return renderPrintDocument(entry, entry.schema.parse(props), { locale: 'en', dir: 'ltr' }, '');
}

describe('analytics report', () => {
    it('prints every granted section with its wording', () => {
        const page = html(entry.fixture);

        for (const part of [
            'Analytics Report',
            'Appointments by status',
            'Pain relief vs lasting change',
            '2.5 points',
            'Not enough cases',
            '12 scored sessions (a figure needs 5)',
            'Cases opened vs closed',
            '1 cases closed out of 8 cases in period (12.5%). Trend: up 2 from the previous period.',
            'WhatsApp reminders sent',
            '9 reminders for appointments dated in this period (+3 vs the previous period)',
            "Delivery to the patient&#x27;s phone is not tracked.",
            'Busiest days',
            'Peak hours',
            'No-show rate by weekday and hour',
            'Not enough appointments to calculate a rate: 2 missed of 14 (a rate needs 20).',
            '1/3',
            '3 rated',
            'Median 3 days · 20% same day · 10 bookings.',
            '1 logged after the fact and excluded.',
            'Mid-treatment, nothing booked',
            'Exercise library usage',
            'Body areas of new cases',
        ]) {
            expect(page).toContain(part);
        }
    });

    it('leaves out the sections the plan does not grant and keeps appointments by status', () => {
        const page = html({
            ...entry.fixture,
            stats: null,
            painChange: null,
            casesOpenedVsClosed: null,
            completion: null,
            reminders: null,
            busiestDays: null,
            peakHours: null,
            noShow: null,
            leadTime: null,
            unbooked: null,
            exerciseUsage: null,
            bodyAreas: null,
            appointmentsByStatus: [],
        });

        expect(page).toContain('Appointments by status');
        expect(page).toContain('No data for this period');
        for (const title of ['Summary', 'WhatsApp reminders sent', 'No-show rate', 'Booking lead time', 'Exercise library usage']) {
            expect(page).not.toContain(title);
        }
    });

    it('writes one day for a median of one and shows an overall no-show rate once there are enough appointments', () => {
        const page = html({
            ...entry.fixture,
            leadTime: { ...entry.fixture.leadTime!, medianDays: 1, backdated: 0 },
            noShow: { ...entry.fixture.noShow!, overallRate: '14.3' },
        });

        expect(page).toContain('Median 1 day · 20% same day');
        expect(page).toContain('14.3% overall (2 missed of 14).');
        expect(page).not.toContain('logged after the fact');
    });
});
