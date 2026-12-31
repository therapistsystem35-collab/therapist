import { describe, expect, it } from 'vitest';
import { reportPdf } from '@print/parts';
import { renderPrintDocument } from '../render/templates';
import { registry } from './print';

const entry = registry['income-statement-report'];

function html(props: object): string {
    return renderPrintDocument(entry, entry.schema.parse(props), { locale: 'en', dir: 'ltr' }, '');
}

function expectAll(text: string, parts: string[]): void {
    for (const part of parts) {
        expect(text).toContain(part);
    }
}

describe('print parts', () => {
    it('puts the footer and the page numbers in the bottom margin, escaped', () => {
        const options = reportPdf({ footer: 'A & B <C>', pageOf: 'Page {page} of {pages}' });

        expectAll(options.footerTemplate ?? '', ['A &amp; B &lt;C&gt;', 'Page <span class="pageNumber"></span> of <span class="totalPages"></span>']);
        expect(options.margin).toMatchObject({ top: '10mm', bottom: '12mm', left: '0', right: '0' });
        expect(reportPdf().footerTemplate).toBeUndefined();
    });
});

describe('income statement', () => {
    it('shows the summary, the expense breakdown and the period summary, with signed figures coloured', () => {
        const page = html(entry.fixture);

        expectAll(page, [
            'Income Statement',
            'Maya Haddad',
            'Jul 01, 2026 – Jul 31, 2026',
            'Total Revenue',
            '$4,200.00',
            'Profit Margin',
            '64.3%',
            'Expense Breakdown',
            'إيجار المعدات',
            '66.7%',
            'Period Summary',
            'Jul 2026',
        ]);
        expect(page.match(/text-success/g)?.length ?? 0).toBeGreaterThanOrEqual(3);
    });

    it('leaves out the tables with no rows and colours a loss red', () => {
        const page = html({ ...entry.fixture, expenses: [], periods: [], summary: { ...entry.fixture.summary, net: { value: '-$10.00', positive: false } } });

        expect(page).not.toContain('Expense Breakdown');
        expect(page).not.toContain('Period Summary');
        expect(page).toContain('text-destructive');
    });

    it('prints the footer from the props', () => {
        expect(entry.pdf?.(entry.fixture).footerTemplate).toContain('TheraLink · Income Statement · Generated Oct 15, 2026 · Confidential');
    });
});
