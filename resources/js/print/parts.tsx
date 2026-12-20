import { Fragment, type ReactNode } from 'react';
import type { PdfOptions } from '../renderer/registry/types';
import { toArabicDigits, type Locale, type Translator } from '@/lib/i18n/translator';
import { printFont, printToken } from './tokens';

/**
 * Pieces shared by the report templates, on top of PrintLayout and the print kit. Copy comes in
 * as props or from t() in the template.
 */

export function escapeHtml(text: string): string {
  return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

/**
 * Page margins for a report, and its one-line footer on every page,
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

/** The case (or document) title and the line under it: patient, date of birth (`.case-title` / `.case-meta`). */
export function CaseHeading({ title, meta }: { title: ReactNode; meta: ReactNode[] }) {
  return (
    <div className="mb-print-section">
      <h2 dir="auto" className="mb-1.5 text-start text-[20px] font-bold text-foreground">{title}</h2>
      <p className="text-print-table text-muted-foreground">
        {meta
          .filter((part) => part !== null && part !== '')
          .map((part, index) => (
            <Fragment key={index}>
              {index > 0 ? ' · ' : null}
              {part}
            </Fragment>
          ))}
      </p>
    </div>
  );
}

export interface PrintStatCard {
  key: string;
  label: ReactNode;
  value: ReactNode;
}

/** Two columns of boxed label-over-value cards (`.stat-card`). */
export function PrintStatCards({ cards }: { cards: PrintStatCard[] }) {
  return (
    <div className="mt-1 grid grid-cols-2 gap-x-3 gap-y-2.5">
      {cards.map((card) => (
        <div key={card.key} className="min-h-14 break-inside-avoid rounded-sm border border-border px-3 py-2.5">
          <div className="mb-1 text-print-meta uppercase tracking-wider text-muted-foreground">{card.label}</div>
          <div className="text-[15px] font-semibold text-foreground">{card.value}</div>
        </div>
      ))}
    </div>
  );
}

/** Free text in a bordered box, line breaks kept, with an optional bold heading (`.note-box` / `.summary-box`). */
export function PrintNote({ title, children }: { title?: ReactNode; children: ReactNode }) {
  return (
    <div dir="auto" className="mb-2.5 whitespace-pre-line rounded-sm border border-border p-3 text-start leading-relaxed text-foreground last:mb-0">
      {title !== undefined ? <strong className="block font-bold">{title}</strong> : null}
      {children}
    </div>
  );
}

/** Label-over-value facts in one row of columns (`.info-table`). */
export function PrintFactGrid({ facts }: { facts: PrintStatCard[] }) {
  return (
    <div className="mt-1 grid grid-cols-4 gap-x-3">
      {facts.map((fact) => (
        <div key={fact.key} className="py-2">
          <div className="mb-0.5 text-print-label text-muted-foreground">{fact.label}</div>
          <div dir="auto" className="text-start font-medium text-foreground">{fact.value}</div>
        </div>
      ))}
    </div>
  );
}

/** The muted italic line for an empty list (`.empty`). */
export function PrintEmpty({ children }: { children: ReactNode }) {
  return <p className="mt-1 text-print-table italic text-muted-foreground">{children}</p>;
}

/** Stacked lines (the footer's therapist, license and email). */
export function PrintLines({ lines }: { lines: ReactNode[] }) {
  return (
    <span className="grid justify-items-end text-end">
      {lines.map((line, index) => (
        <span key={index} dir="auto">{line}</span>
      ))}
    </span>
  );
}

/** A whole number as the report's locale writes it: Arabic-Indic digits in Arabic (as the SPA's formatNumber), unchanged in English. */
export function digits(locale: Locale, value: number): string {
  return locale === 'ar' ? toArabicDigits(String(value)) : String(value);
}

/** A length in seconds as "45 sec", "2 min" or "1 min 30 sec"; a dash when unknown. */
export function formatSeconds(t: Translator['t'], seconds: number | null): string {
  if (seconds === null) {
    return t('print.common.dash');
  }

  if (seconds < 60) {
    return t('print.common.seconds', { count: seconds });
  }

  const minutes = Math.floor(seconds / 60);
  const remainder = seconds % 60;

  return remainder === 0 ? t('print.common.minutes', { count: minutes }) : t('print.common.minutes_seconds', { minutes, seconds: remainder });
}

/** "6/10", or a dash when no level was recorded. */
export function formatPain(t: Translator['t'], level: number | null): string {
  return level === null ? t('print.common.dash') : t('print.common.pain', { level });
}
