import { useEffect, useRef, useState, type ClipboardEvent, type KeyboardEvent } from 'react';
import { Button } from '@/components/common/Button';
import { CircleIcon, Icon, SquareIcon, XIcon } from '@/components/common/icons';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n/I18nProvider';
import { formQuestionInputId } from './types';

/**
 * The answer list of a dropdown or checkboxes question, edited in place: one line per option.
 * Enter adds the next option, Backspace on an empty one removes it, and pasting several lines
 * adds one option per line.
 */
export function ChoiceOptionsEditor({
  uid,
  options,
  multiple,
  numbered,
  disabled,
  error,
  onChange,
}: {
  uid: string;
  options: string[];
  /** Checkboxes draw a square marker, a single choice a circle. */
  multiple: boolean;
  /** A dropdown numbers its options instead. */
  numbered: boolean;
  disabled: boolean;
  error?: string;
  onChange: (options: string[]) => void;
}) {
  const { t } = useT();
  const pendingFocusIndex = useRef<number | null>(null);
  const selectOnFocus = useRef(false);
  const [focusTick, setFocusTick] = useState(0);

  const requestFocus = (index: number) => {
    pendingFocusIndex.current = index;
    setFocusTick((tick) => tick + 1);
  };

  useEffect(() => {
    const index = pendingFocusIndex.current;
    if (index === null) return;
    pendingFocusIndex.current = null;
    const input = document.getElementById(formQuestionInputId(uid, 'option', index));
    if (input instanceof HTMLInputElement) {
      input.focus();
      if (selectOnFocus.current) input.select();
    }
    selectOnFocus.current = false;
  }, [focusTick, uid]);

  const seen = new Map<string, number>();
  const duplicates = new Set<number>();
  options.forEach((option, index) => {
    const key = option.trim().toLocaleLowerCase();
    if (key === '') return;
    if (seen.has(key)) duplicates.add(index);
    else seen.set(key, index);
  });

  const update = (index: number, value: string) => onChange(options.map((option, at) => (at === index ? value : option)));
  const insertAfter = (index: number, values: string[]) => onChange([...options.slice(0, index + 1), ...values, ...options.slice(index + 1)]);
  const remove = (index: number) => {
    onChange(options.filter((_, at) => at !== index));
    requestFocus(Math.max(0, index - 1));
  };
  const addOption = () => {
    onChange([...options, t('kit.form_builder.option_n', { n: options.length + 1 })]);
    selectOnFocus.current = true;
    requestFocus(options.length);
  };

  const onKeyDown = (index: number) => (event: KeyboardEvent<HTMLInputElement>) => {
    if (event.key === 'Enter') {
      event.preventDefault();
      insertAfter(index, ['']);
      requestFocus(index + 1);
    } else if (event.key === 'Backspace' && options[index] === '' && options.length > 1) {
      event.preventDefault();
      remove(index);
    } else if (event.key === 'ArrowDown' && index < options.length - 1) {
      event.preventDefault();
      requestFocus(index + 1);
    } else if (event.key === 'ArrowUp' && index > 0) {
      event.preventDefault();
      requestFocus(index - 1);
    }
  };

  const onPaste = (index: number) => (event: ClipboardEvent<HTMLInputElement>) => {
    const lines = event.clipboardData.getData('text').split(/\r?\n/).map((line) => line.trim()).filter((line) => line !== '');
    if (lines.length < 2) return;
    event.preventDefault();
    const [first, ...rest] = lines;
    const next = options.map((option, at) => (at === index ? (option.trim() === '' ? first : option) : option));
    const added = options[index].trim() === '' ? rest : lines;
    onChange([...next.slice(0, index + 1), ...added, ...next.slice(index + 1)]);
    requestFocus(index + added.length);
  };

  const marker = (index: number) => numbered
    ? <span className="w-6 shrink-0 text-end text-sm text-muted-foreground tabular-nums">{`${index + 1}.`}</span>
    : <span className="shrink-0 text-muted-foreground"><Icon icon={multiple ? SquareIcon : CircleIcon} size="md" /></span>;

  return (
    <div className="flex flex-col gap-1">
      <ul className="flex flex-col gap-1">
        {options.map((option, index) => (
          // Options carry no id of their own; the index is their identity, as in the saved option list.
          <li key={index} className="group/option flex items-center gap-3">
            {marker(index)}
            <div className="flex min-w-0 flex-1 flex-col">
              <input
                id={formQuestionInputId(uid, 'option', index)}
                value={option}
                disabled={disabled}
                aria-label={t('kit.form_builder.option_n', { n: index + 1 })}
                aria-invalid={duplicates.has(index) || undefined}
                placeholder={t('kit.form_builder.option_n', { n: index + 1 })}
                maxLength={255}
                onChange={(event) => update(index, event.target.value)}
                onKeyDown={onKeyDown(index)}
                onPaste={onPaste(index)}
                className={cn(
                  'h-9 w-full min-w-0 border-0 border-b border-transparent bg-transparent px-0 text-sm text-foreground outline-none transition-colors',
                  'placeholder:text-muted-foreground hover:border-border focus:border-b-2 focus:border-primary disabled:cursor-not-allowed disabled:hover:border-transparent',
                  'aria-invalid:border-destructive',
                )}
              />
              {duplicates.has(index) ? <span className="text-label text-destructive">{t('kit.form_builder.duplicate_option')}</span> : null}
            </div>
            {!disabled && options.length > 1 ? (
              <Button variant="ghost" size="sm" iconOnly icon={<Icon icon={XIcon} />} onClick={() => remove(index)}>
                {t('kit.form_builder.remove_option', { n: index + 1 })}
              </Button>
            ) : null}
          </li>
        ))}
      </ul>
      {!disabled ? (
        <div className="flex items-center gap-3">
          {marker(options.length)}
          <button
            type="button"
            onClick={addOption}
            className="h-9 rounded-sm px-0 text-start text-sm text-muted-foreground hover:text-foreground hover:underline focus-visible:shadow-focus focus-visible:outline-none"
          >
            {t('kit.form_builder.add_option')}
          </button>
        </div>
      ) : null}
      {error !== undefined ? <p role="alert" className="text-sm text-destructive">{error}</p> : null}
    </div>
  );
}
