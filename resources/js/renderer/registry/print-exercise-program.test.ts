import { describe, expect, it } from 'vitest';
import { renderPrintDocument } from '../render/templates';
import { registry } from './print';

const entry = registry['exercise-program'];

function html(props: object): string {
    return renderPrintDocument(entry, entry.schema.parse(props), { locale: 'en', dir: 'ltr' }, '');
}

describe('exercise program', () => {
    it('shows the header, the how-to box and a full card in order: media beside the name, then steps, equipment, note and links', () => {
        const page = html(entry.fixture);
        const card = page.slice(page.indexOf('Bridge hold'), page.indexOf('Plain walk'));

        for (const part of [
            'Your home exercise program',
            'Prepared for Rana Saleh',
            ' · Jul 20, 2026',
            'Haddad Physio Clinic',
            'How to use this program',
            'Do the exercises in order and follow your dose.',
            'Tap Play animation to see the movement and save it to your phone.',
            'If pain gets worse, stop and call us.',
        ]) {
            expect(page).toContain(part);
        }

        expect(card).toContain('3 sets of 12 reps · hold 1 min 35 sec · 2.5 kg');
        expect(card.indexOf('How to do it')).toBeLessThan(card.indexOf('Equipment: Resistance band'));
        expect(card.indexOf('Equipment: Resistance band')).toBeLessThan(card.indexOf('Note from your therapist'));
        expect(card.indexOf('Note from your therapist')).toBeLessThan(card.indexOf('Play animation'));
        expect(card.indexOf('Play animation')).toBeLessThan(card.indexOf('Watch how to do it'));
        expect(card).toContain('href="https://www.youtube.com/watch?v=abc123"');
        expect(page.match(/data-step/g)).toHaveLength(3);
        expect(page.match(/<figcaption[^>]*>(Start|Middle|End)<\/figcaption>/g)).toHaveLength(3);
        expect(page).toContain('<span dir="auto">ارفع الوركين ببطء ثم أنزلهما.</span>');
    });

    it('prints only the number, the name and the empty line for an all-empty card, with no dashes', () => {
        const page = html(entry.fixture);
        const card = page.slice(page.indexOf('Plain walk'));

        expect(card).toContain('Your therapist will show you how to do this one.');
        expect(card).not.toContain('How to do it');
        expect(card).not.toContain('Equipment');
        expect(card).not.toContain('<a ');
        expect(card).not.toContain('<img');
        expect(card).not.toContain('—');
    });

    it('keeps a short card whole and starts a card taller than a page on a fresh page', () => {
        const long = { ...entry.fixture.exercises[1], number: 3, name: 'Very long', keepTogether: false };
        const page = html({ ...entry.fixture, exercises: [...entry.fixture.exercises, long] });

        expect(page.match(/break-inside-avoid[^"]*" data-keep="together"/g)).toHaveLength(2);
        expect(page).toMatch(/break-before-page[^"]*" data-keep="long"/);
    });

    it('draws the footer lines and "Page x of y" in the bottom margin', () => {
        const options = entry.pdf?.(entry.fixture);

        expect(options?.margin?.bottom).toBe('28mm');
        for (const part of [
            'Questions? Contact Dr. Maya Haddad · +961 71 555 555',
            'Hamra Street, Beirut',
            'Confidential. Prepared for Rana Saleh. Generated Oct 15, 2026.',
            'Page <span class="pageNumber"></span> of <span class="totalPages"></span>',
        ]) {
            expect(options?.footerTemplate).toContain(part);
        }
    });
});
