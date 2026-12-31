import { useState } from 'react';
import { format, isValid, parse } from 'date-fns';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { CalendarIcon } from '@/components/common/icons';
import { cn } from '@/lib/cn';
import { useAdminKit } from '@/lib/kit/adminKit';
import { ADMIN_FIELD_TRIGGER } from '@/components/ui/adminLooks';
import { formatDay } from '@/lib/dates/format';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';

/** Values stay `yyyy-MM-dd` strings, exactly what the native date input sent to the API. */
const ISO = 'yyyy-MM-dd';

function toDate(value: string | undefined): Date | undefined {
  if (!value) {
    return undefined;
  }
  const date = parse(value, ISO, new Date());
  return isValid(date) ? date : undefined;
}

export interface DatePickerProps {
  id?: string;
  /** Renders a hidden input with this name, for forms read through FormData. */
  name?: string;
  value?: string;
  defaultValue?: string;
  onChange?: (value: string) => void;
  /** Earliest / latest selectable day, as `yyyy-MM-dd`. */
  min?: string;
  max?: string;
  required?: boolean;
  disabled?: boolean;
  invalid?: boolean;
  placeholder?: string;
  /** `dropdown` (default) shows month and year selects; `label` shows the month name with arrows. */
  captionLayout?: 'dropdown' | 'label';
  /** Where the calendar icon sits. `end` is the native date input look (Filament): the text first, the icon at the end. Default `start`. */
  iconPosition?: 'start' | 'end';
  'aria-label'?: string;
  'aria-describedby'?: string;
  'aria-invalid'?: boolean | 'true' | 'false';
}

/**
 * Date field on shadcn's Calendar in a Popover. Month and year dropdowns by default, because some
 * dates are decades back (date of birth); `captionLayout="label"` for near dates. Optional fields get a Clear button.
 */
export function DatePicker({
  id,
  name,
  value,
  defaultValue,
  onChange,
  min,
  max,
  required = false,
  disabled = false,
  invalid = false,
  placeholder,
  captionLayout = 'dropdown',
  iconPosition = 'start',
  'aria-label': ariaLabel,
  'aria-describedby': ariaDescribedBy,
  'aria-invalid': ariaInvalid,
}: DatePickerProps) {
  const { t } = useT();
  const { locale } = useLocale();
  const admin = useAdminKit();
  placeholder ??= t('kit.pick_date');
  const [open, setOpen] = useState(false);
  const [inner, setInner] = useState(defaultValue ?? '');
  const current = value ?? inner;
  const selected = toDate(current);
  const minDate = toDate(min);
  const maxDate = toDate(max);
  const thisYear = new Date().getFullYear();
  const isInvalid = invalid || ariaInvalid === true || ariaInvalid === 'true';

  const commit = (next: string) => {
    if (value === undefined) {
      setInner(next);
    }
    onChange?.(next);
  };

  return (
    <>
      <Popover open={open} onOpenChange={setOpen}>
        <PopoverTrigger asChild>
          <Button
            id={id}
            type="button"
            variant="outline"
            disabled={disabled}
            aria-label={ariaLabel}
            aria-describedby={ariaDescribedBy}
            aria-invalid={isInvalid || undefined}
            aria-required={required || undefined}
            data-empty={selected ? undefined : true}
            className={cn('w-full justify-start gap-2 font-normal data-[empty=true]:text-muted-foreground', admin && ADMIN_FIELD_TRIGGER)}
          >
            {iconPosition === 'start' ? <CalendarIcon aria-hidden="true" /> : null}
            {selected ? (locale === 'en' ? format(selected, 'PP') : (formatDay(format(selected, ISO), locale) ?? format(selected, 'PP'))) : placeholder}
            {iconPosition === 'end' ? <CalendarIcon aria-hidden="true" className="ms-auto text-muted-foreground" /> : null}
          </Button>
        </PopoverTrigger>
        <PopoverContent className="w-auto p-0" align="start">
          <Calendar
            mode="single"
            selected={selected}
            defaultMonth={selected ?? maxDate ?? undefined}
            captionLayout={captionLayout}
            startMonth={minDate ?? new Date(1900, 0)}
            endMonth={maxDate ?? new Date(thisYear + 10, 11)}
            disabled={[...(minDate ? [{ before: minDate }] : []), ...(maxDate ? [{ after: maxDate }] : [])]}
            onSelect={(date) => {
              commit(date ? format(date, ISO) : '');
              setOpen(false);
            }}
          />
          {!required && selected ? (
            <div className="border-t p-2">
              <Button
                type="button"
                variant="ghost"
                size="sm"
                className="w-full"
                onClick={() => {
                  commit('');
                  setOpen(false);
                }}
              >{t('kit.app.common_date_picker.clear')}</Button>
            </div>
          ) : null}
        </PopoverContent>
      </Popover>
      {name !== undefined ? (
        // Carries the value into FormData and keeps `required` in the form's own validation
        // (reportValidity). When the browser flags it, open the calendar instead of a hidden bubble.
        <input
          type="text"
          name={name}
          value={current}
          required={required}
          tabIndex={-1}
          aria-hidden="true"
          className="sr-only"
          onChange={() => undefined}
          onInvalid={(event) => {
            event.preventDefault();
            setOpen(true);
          }}
        />
      ) : null}
    </>
  );
}
