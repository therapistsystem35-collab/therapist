import { LockIcon } from './icons';
import { Input } from './Input';
import { Textarea } from './Textarea';
import { Input as UiInput } from '@/components/ui/input';
import { Textarea as UiTextarea } from '@/components/ui/textarea';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n/I18nProvider';

/*
 * `appearance="record"`: the physio Subjective Info locked identity value (Filament .si-locked-input around
 * .pp-inp--readonly, patientSubjectiveInfo.css on origin/main): a red tint, a light red border with a 3px red
 * start border, dark red text, the text stopping short of a 13px red lock 0.7rem from the end (top-aligned on a
 * multi-line value, at least 5.5rem tall).
 */
const RECORD_FIELD =
  'border-destructive/30 border-s-[3px] border-s-destructive bg-destructive/5 pe-[2.1rem] text-destructive-soft-foreground shadow-none focus-visible:border-destructive/45 focus-visible:border-s-destructive focus-visible:ring-0 dark:bg-destructive/10';

/** A read-only value with a lock mark, for fields the viewer may not change. `ltr` keeps a phone number left to right. */
export function LockedValue({
  id,
  value,
  multiline = false,
  appearance = 'default',
  ltr = false,
}: {
  id: string;
  value: string;
  multiline?: boolean;
  /** `record`: the red locked field of the physio record pages. Default `default` (a plain read-only field). */
  appearance?: 'default' | 'record';
  ltr?: boolean;
}) {
  const { t } = useT();

  if (appearance === 'record') {
    return (
      <div className="relative">
        {multiline ? (
          <UiTextarea id={id} rows={3} readOnly tabIndex={-1} aria-readonly="true" placeholder="—" value={value} className={cn(RECORD_FIELD, 'min-h-[5.5rem] resize-none')} />
        ) : (
          <UiInput id={id} type="text" value={value} placeholder="—" readOnly tabIndex={-1} aria-readonly="true" dir={ltr ? 'ltr' : undefined} className={RECORD_FIELD} />
        )}
        <span
          className={cn('pointer-events-none absolute end-[0.7rem] inline-flex text-destructive', multiline ? 'top-3' : 'top-1/2 -translate-y-1/2')}
          title={t('kit.locked')}
          aria-hidden="true"
        >
          <LockIcon className="size-[13px]" />
        </span>
      </div>
    );
  }

  return (
    <div className="relative">
      {multiline ? (
        <Textarea id={id} rows={3} readOnly tabIndex={-1} aria-readonly="true" placeholder="—" value={value} />
      ) : (
        <Input id={id} type="text" value={value} placeholder="—" readOnly tabIndex={-1} aria-readonly="true" dir={ltr ? 'ltr' : undefined} />
      )}
      <span className="pointer-events-none absolute end-3 top-2.5 text-muted-foreground" title={t('kit.locked')} aria-hidden="true">
        <LockIcon className="size-4" />
      </span>
    </div>
  );
}
