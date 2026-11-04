import type { ReactNode } from 'react';
import type { PdfOptions } from '../renderer/registry/types';
import { printFont, printToken } from './tokens';

/**
 * Pieces shared by the report templates, on top of PrintLayout and the print kit. Copy comes in
 * as props or from t() in the template.
 */

function escapeHtml(text: string): string {
  return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

/**
 * Page margins for a report, and its one-line footer on every page (the Blade reports' fixed `div.footer`),
 * drawn by Chromium in the bottom margin so it never covers the content. `pageOf` is the
 * "Page {page} of {pages}" pattern, already translated.
 */
export function reportPdf({ footer, pageOf, align = 'center' }: { footer?: string; pageOf?: string; align?: 'center' | 'end' } = {}): PdfOptions {
  const parts: string[] = [];

  if (footer !== undefined && footer !== '') {
    parts.push(`<span>${escapeHtml(footer)}</span>`);
  }

  if (pageOf !== undefined && pageOf !== '') {
    parts.push(
      escapeHtml(pageOf)
        .replace('{page}', '<span class="pageNumber"></span>')
        .replace('{pages}', '<span class="totalPages"></span>'),
    );
  }

  const style = [
    'width:100%',
    'padding:0 36px',
    'font-size:8px',
    `font-family:${escapeHtml(printFont())}`,
    `color:${printToken('muted-foreground')}`,
    `text-align:${align === 'end' ? 'right' : 'center'}`,
  ].join(';');

  return {
    margin: { top: '10mm', bottom: parts.length > 0 ? '12mm' : '10mm', left: '0', right: '0' },
    footerTemplate: parts.length > 0 ? `<div style="${style}">${parts.join(' ')}</div>` : undefined,
  };
}

export interface PrintStat {
  key: string;
  label: ReactNode;
  value: ReactNode;
  tone?: 'positive' | 'negative';
}

/** Headline figures in a row of boxed cells (`.summary-block`): value over label. */
export function PrintStatGrid({ stats }: { stats: PrintStat[] }) {
  return (
    <div className={`mb-print-section grid gap-1 ${stats.length === 4 ? 'grid-cols-4' : stats.length === 3 ? 'grid-cols-3' : 'grid-cols-2'}`}>
      {stats.map((stat) => (
        <div key={stat.key} className="break-inside-avoid border border-border bg-muted px-1 py-2.5 text-center">
          <div className={`text-print-title font-bold ${stat.tone === 'positive' ? 'text-success' : stat.tone === 'negative' ? 'text-destructive' : 'text-foreground'}`}>
            {stat.value}
          </div>
          <div className="mt-0.5 text-print-meta text-muted-foreground">{stat.label}</div>
        </div>
      ))}
    </div>
  );
}

/** "Label: value" lines under the header (period, generated date). */
export function PrintMeta({ lines }: { lines: { key: string; label: ReactNode; value: ReactNode }[] }) {
  return (
    <div className="mb-print-section grid text-print-meta leading-relaxed text-muted-foreground">
      {lines.map((line) => (
        <span key={line.key}>
          <strong className="font-semibold text-foreground">{line.label}</strong> {line.value}
        </span>
      ))}
    </div>
  );
}

/** A figure coloured by its sign (net amounts in tables). */
export function Signed({ positive, children }: { positive: boolean; children: ReactNode }) {
  return <span className={positive ? 'text-success' : 'text-destructive'}>{children}</span>;
}
