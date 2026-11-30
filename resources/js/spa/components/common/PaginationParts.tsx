import {  } from '@/components/ui/pagination';
import { Button } from '@/components/ui/button';
import { ChevronLeftIcon, ChevronRightIcon } from './icons';
import { formatNumber } from '@/lib/format';
import { useT } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';

/** Previous / next as small outline buttons (the label hides on phones, the icon stays), calling back instead of linking. */
export function StepButton({ direction, disabled, onClick, text }: { direction: 'previous' | 'next'; disabled: boolean; onClick: () => void; text?: string }) {
  const { t } = useT();
  const previous = direction === 'previous';

  if (text !== undefined) {
    return (
      <Button
        variant="outline"
        size="sm"
        type="button"
        className="h-auto min-h-[2.1rem] px-3.5 max-lg:min-h-11 max-sm:min-w-30"
        aria-label={previous ? t('kit.pagination.go_previous') : t('kit.pagination.go_next')}
        disabled={disabled}
        onClick={onClick}
      >
        {text}
      </Button>
    );
  }

  return (
    <Button
      variant="outline"
      size="sm"
      type="button"
      className="gap-1"
      aria-label={previous ? t('kit.pagination.go_previous') : t('kit.pagination.go_next')}
      disabled={disabled}
      onClick={onClick}
    >
      {previous ? <ChevronLeftIcon aria-hidden="true" className="rtl:rotate-180" /> : null}
      <span className="hidden sm:block">{previous ? t('kit.pagination.previous') : t('kit.pagination.next')}</span>
      {previous ? null : <ChevronRightIcon aria-hidden="true" className="rtl:rotate-180" />}
    </Button>
  );
}

export function Summary({ from, to, total, label, strong = 'text-foreground' }: { from: number; to: number; total: number; label: string; strong?: string }) {
  return (
    <>{t('kit.app.common_pagination.showing')}<strong className={strong}>{`${formatNumber(from)}–${formatNumber(to)}`}</strong>{t('kit.app.common_pagination.of')}{' '}
      <strong className={strong}>{formatNumber(total)}</strong> {label}
    </>
  );
}

export const NAV_CLASS = {
  between: { summary: 'flex-wrap items-center justify-between gap-3', plain: 'flex-wrap items-center justify-center gap-3' },
  center: { summary: 'flex-col items-center gap-[0.85rem]', plain: 'flex-col items-center gap-[0.85rem]' },
} as const;

export const SUMMARY_CLASS = {
  between: 'text-sm text-muted-foreground',
  center: 'm-0 text-center text-[0.82rem] leading-[1.45] text-muted-foreground',
} as const;

export const STRONG_CLASS = { between: 'text-foreground', center: 'font-semibold text-foreground' } as const;

/** The summary when the server sends no total: only the page and how many there are. */
export function PageOf({ current, last }: { current: number; last: number }) {
  return <>{t('kit.app.common_pagination.page')}<strong className="text-foreground">{formatNumber(current)}</strong>{t('kit.app.common_pagination.of_2')}<strong className="text-foreground">{formatNumber(last)}</strong></>;
}
