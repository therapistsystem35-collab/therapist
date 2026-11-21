import type { ReactNode } from 'react';
import printCss from '@/styles/print.css?inline';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';

/**
 * The renderer prints with every network request blocked, so images arrive as data: URIs
 * (the export action embeds them) and the stylesheet is inlined below.
 */
export function Logo({ src, width = 'md' }: { src: string; width?: 'sm' | 'md' }) {
  const { t } = useT();

  return <img src={src} alt={t('kit.brand')} className={width === 'sm' ? 'h-auto w-32' : 'h-auto w-44'} />;
}

/** The report header (exports/partials base-styles `.header`): logo and clinic on one side, title and meta on the other. */
export function DocumentHeader({
  logo,
  clinic,
  title,
  meta = [],
}: {
  logo?: ReactNode;
  clinic?: { name: ReactNode; lines?: ReactNode[] };
  title: ReactNode;
  meta?: ReactNode[];
}) {
  return (
    <header className="mb-print-section flex items-start justify-between gap-6 border-b-[1.5px] border-primary pb-3">
      <div className="grid gap-2">
        {logo}
        {clinic !== undefined ? (
          <div className="grid text-print-label leading-relaxed text-muted-foreground">
            <span dir="auto" className="text-print-body font-bold text-foreground text-start">{clinic.name}</span>
            {clinic.lines?.map((line, index) => <span key={index} dir="auto" className="text-start">{line}</span>)}
          </div>
        ) : null}
      </div>
      <div className="grid justify-items-end gap-1 text-end text-print-meta text-muted-foreground">
        <h1 className="text-print-title font-bold text-foreground">{title}</h1>
        {meta.map((line, index) => <span key={index}>{line}</span>)}
      </div>
    </header>
  );
}

/** One titled block that stays on one page when it can (`.section` + `.section-title`). */
export function PrintSection({ title, children }: { title?: ReactNode; children?: ReactNode }) {
  return (
    <section className="mb-print-section break-inside-avoid">
      {title !== undefined ? (
        <h2 className="mb-2 border-b border-border pb-1 text-print-label font-bold uppercase tracking-wider text-muted-foreground">{title}</h2>
      ) : null}
      {children}
    </section>
  );
}

/** Repeats at the bottom of every printed page (`div.footer`, ops reports). */
export function FooterFixed({ children }: { children?: ReactNode }) {
  return (
    <div className="fixed inset-x-0 bottom-0 px-print-page-x py-2 text-center text-print-footer text-muted-foreground">
      {children}
    </div>
  );
}

/** The closing "confidential" line after the content (`table.footer`). */
export function FooterConfidential({ start, end }: { start?: ReactNode; end?: ReactNode }) {
  return (
    <footer className="mt-print-section flex justify-between gap-4 border-t border-border pt-2 text-print-label text-muted-foreground">
      <span>{start}</span>
      <span>{end}</span>
    </footer>
  );
}

/**
 * The document every print template renders (Chromium, A4 from print.css). `lang`/`dir` follow
 * the render locale; Chromium shapes Arabic itself, so there is no arabic-text workaround.
 * `footer` is FooterFixed and/or FooterConfidential.
 */
export function PrintLayout({ title, header, footer, children }: { title: string; header?: ReactNode; footer?: ReactNode; children?: ReactNode }) {
  const { locale, dir } = useLocale();

  return (
    <html lang={locale} dir={dir}>
      <head>
        <meta charSet="utf-8" />
        <title>{title}</title>
        <style dangerouslySetInnerHTML={{ __html: printCss }} />
      </head>
      <body className="bg-background font-sans text-foreground">
        <div className="px-print-page-x py-print-page-y">
          {header}
          {children}
          {footer}
        </div>
      </body>
    </html>
  );
}
