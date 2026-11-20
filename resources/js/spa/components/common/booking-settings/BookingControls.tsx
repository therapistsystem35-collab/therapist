import { useId, useState, type ReactNode } from 'react';
import { InfoTip } from '@/components/common/InfoTip';
import { Icon, PencilIcon } from '@/components/common/icons';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { Switch } from '@/components/common/Switch';
import { BookingError } from './BookingCard';

export type BookingChoice = { value: string; label: string };

/** A label with the small (i) after it. `infoLabel` names the (i) button; `hint` is the bubble. */
function LabelRow({ htmlFor, id, label, hint, infoLabel }: { htmlFor?: string; id?: string; label: string; hint?: string; infoLabel?: string }) {
  return (
    <span className="inline-flex min-w-0 items-center gap-1.5">
      <label id={id} htmlFor={htmlFor} className="text-sm font-medium text-foreground">
        {label}
      </label>
      {hint !== undefined ? <InfoTip label={infoLabel ?? label}>{hint}</InfoTip> : null}
    </span>
  );
}

/** A dropdown row: label and (i), the select, and a suffix ("before the session") in a joined box. */
export function BookingSelect({
  id,
  label,
  hint,
  infoLabel,
  value,
  choices,
  suffix,
  error,
  onChange,
}: {
  id: string;
  label: string;
  hint?: string;
  infoLabel?: string;
  value: string;
  choices: BookingChoice[];
  suffix?: string;
  error?: string;
  onChange: (value: string) => void;
}) {
  return (
    <div className="flex min-w-0 flex-col gap-1.5">
      <LabelRow htmlFor={id} label={label} hint={hint} infoLabel={infoLabel} />
      <div className="flex min-w-0 items-stretch">
        <div className="min-w-0 flex-1">
          <Select id={id} value={value} aria-describedby={suffix !== undefined ? `${id}-suffix` : undefined} onChange={(event) => onChange(event.target.value)}>
            {choices.map((choice) => (
              <option key={choice.value} value={choice.value}>
                {choice.label}
              </option>
            ))}
          </Select>
        </div>
        {suffix !== undefined ? (
          <span id={`${id}-suffix`} className="inline-flex shrink-0 items-center whitespace-nowrap rounded-e-md border border-s-0 border-input bg-muted px-3 text-small text-muted-foreground">
            {suffix}
          </span>
        ) : null}
      </div>
      {error !== undefined ? <BookingError>{error}</BookingError> : null}
    </div>
  );
}

/** A whole-number box. The text is the user's while typing; the number goes to `onChange` once it parses. */
export function BookingNumber({
  id,
  label,
  hint,
  infoLabel,
  min,
  max,
  value,
  error,
  onChange,
}: {
  id: string;
  label: string;
  hint?: string;
  infoLabel?: string;
  min: number;
  max: number;
  value: number;
  error?: string;
  onChange: (value: number) => void;
}) {
  const [text, setText] = useState(String(value));

  const [seenValue, setSeenValue] = useState(value);

  if (seenValue !== value) {
    setSeenValue(value);
    if (Number(text) !== value) setText(String(value));
  }

  return (
    <div className="flex min-w-0 flex-col gap-1.5">
      <LabelRow htmlFor={id} label={label} hint={hint} infoLabel={infoLabel} />
      <Input
        id={id}
        type="number"
        inputMode="numeric"
        min={min}
        max={max}
        step={1}
        value={text}
        onChange={(event) => {
          setText(event.target.value);
          if (event.target.value.trim() !== '' && Number.isFinite(Number(event.target.value))) onChange(Number(event.target.value));
        }}
        onBlur={() => setText(String(value))}
      />
      {error !== undefined ? <BookingError>{error}</BookingError> : null}
    </div>
  );
}

/** Several dropdowns, one per place, under one label. */
export function BookingGroup({ label, hint, infoLabel, children }: { label: string; hint?: string; infoLabel?: string; children?: ReactNode }) {
  const labelId = useId();

  return (
    <div role="group" aria-labelledby={labelId} className="flex min-w-0 flex-col gap-2 @[26rem]:col-span-full">
      <LabelRow id={labelId} label={label} hint={hint} infoLabel={infoLabel} />
      <div className="grid gap-x-5 gap-y-3 rounded-[0.625rem] border border-border bg-muted px-4 py-3.5 @[26rem]:grid-cols-2 @[40rem]:grid-cols-3">{children}</div>
    </div>
  );
}

/** A label with its (i) at the start and a switch at the end. */
export function BookingSwitchRow({ id, label, hint, infoLabel, checked, disabled = false, onChange }: { id: string; label: string; hint?: string; infoLabel?: string; checked: boolean; disabled?: boolean; onChange: (checked: boolean) => void }) {
  return (
    <div className="flex items-center justify-between gap-4">
      <LabelRow id={`${id}-label`} label={label} hint={hint} infoLabel={infoLabel} />
      <Switch id={id} labelledBy={`${id}-label`} checked={checked} disabled={disabled} onChange={onChange} />
    </div>
  );
}

/** A switch with its text beside it and the (i) after, as the "Offered online" toggle of a place. */
export function BookingInlineSwitch({ id, label, hint, infoLabel, checked, onChange }: { id: string; label: string; hint: string; infoLabel: string; checked: boolean; onChange: (checked: boolean) => void }) {
  return (
    <span className="inline-flex items-center gap-1.5 text-sm font-medium">
      <Switch id={id} checked={checked} onChange={onChange} label={label} />
      <InfoTip label={infoLabel}>{hint}</InfoTip>
    </span>
  );
}

const MIN_MINUTES = 15;
const MAX_MINUTES = 180;
const STEP_MINUTES = 5;

const fit = (minutes: number) => Math.min(MAX_MINUTES, Math.max(MIN_MINUTES, Math.round(minutes / STEP_MINUTES) * STEP_MINUTES));

/**
 * A session length: one row of pills (the `presets`, in minutes) and "Custom", which opens a minus / number / plus
 * stepper. A saved length that is not a preset opens on Custom with that number; nothing rounds it until the user edits it.
 */
export function BookingDuration({
  id,
  label,
  value,
  presets,
  unit,
  customLabel,
  minutesLabel,
  rangeHint,
  lessLabel,
  moreLabel,
  inputLabel,
  error,
  onChange,
}: {
  id: string;
  label: string;
  value: number;
  presets: number[];
  /** "min", after each preset. */
  unit: string;
  customLabel: string;
  /** "minutes", after the stepper. */
  minutesLabel: string;
  rangeHint: string;
  lessLabel: string;
  moreLabel: string;
  inputLabel: string;
  error?: string;
  onChange: (value: number) => void;
}) {
  const [customOpen, setCustomOpen] = useState(false);
  const [edited, setEdited] = useState(false);
  const custom = customOpen || !presets.includes(value);

  function nudge(delta: number) {
    setEdited(true);
    onChange(fit(value + delta));
  }

  return (
    <div className="flex min-w-0 flex-col gap-2">
      <span id={`${id}-label`} className="text-sm font-medium text-foreground">
        {label}
      </span>
      <div role="radiogroup" aria-labelledby={`${id}-label`} className="flex flex-wrap gap-2">
        {presets.map((preset) => (
          <Pill
            key={preset}
            name={id}
            checked={!custom && value === preset}
            onPick={() => {
              setCustomOpen(false);
              onChange(preset);
            }}
          >
            {preset}
            <span className="font-normal text-muted-foreground"> {unit}</span>
          </Pill>
        ))}
        <Pill name={id} checked={custom} onPick={() => setCustomOpen(true)}>
          <Icon icon={PencilIcon} />
          {customLabel}
        </Pill>
      </div>
      {custom ? (
        <div className="flex flex-wrap items-center gap-2">
          <div className="flex items-center gap-1">
            <StepButton label={lessLabel} disabled={value <= MIN_MINUTES} onClick={() => nudge(-STEP_MINUTES)}>
              <span aria-hidden="true">−</span>
            </StepButton>
            <div className="w-20">
              <Input
                id={`${id}-manual`}
                type="number"
                inputMode="numeric"
                min={MIN_MINUTES}
                max={MAX_MINUTES}
                step={STEP_MINUTES}
                aria-label={inputLabel}
                aria-describedby={`${id}-range`}
                value={value}
                onChange={(event) => {
                  setEdited(true);
                  onChange(Number(event.target.value));
                }}
                onBlur={() => {
                  if (edited) onChange(Number.isFinite(value) ? fit(value) : 60);
                }}
              />
            </div>
            <StepButton label={moreLabel} disabled={value >= MAX_MINUTES} onClick={() => nudge(STEP_MINUTES)}>
              <span aria-hidden="true">+</span>
            </StepButton>
          </div>
          <span className="text-small text-muted-foreground">{minutesLabel}</span>
          <span id={`${id}-range`} className="text-small text-muted-foreground">
            {rangeHint}
          </span>
        </div>
      ) : null}
      {error !== undefined ? <BookingError>{error}</BookingError> : null}
    </div>
  );
}

function Pill({ name, checked, onPick, children }: { name: string; checked: boolean; onPick: () => void; children?: ReactNode }) {
  return (
    <label className="relative inline-flex cursor-pointer">
      <input type="radio" name={name} checked={checked} onChange={onPick} className="peer sr-only" />
      <span className="inline-flex min-h-9 items-center gap-1.5 rounded-full border border-control-border bg-background px-3.5 py-1.5 text-small font-semibold text-control-foreground transition-colors hover:border-primary-border-strong hover:bg-primary-soft peer-checked:border-primary-border-strong peer-checked:bg-primary-soft peer-checked:text-primary-ink peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary max-lg:min-h-11">
        {children}
      </span>
    </label>
  );
}

function StepButton({ label, disabled, onClick, children }: { label: string; disabled: boolean; onClick: () => void; children?: ReactNode }) {
  return (
    <button
      type="button"
      aria-label={label}
      disabled={disabled}
      onClick={onClick}
      className="inline-flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-md border border-input bg-background text-foreground transition-colors hover:bg-primary-soft disabled:cursor-not-allowed disabled:opacity-50 focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary max-lg:size-11"
    >
      {children}
    </button>
  );
}
