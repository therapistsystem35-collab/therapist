import { useId, useState, type ReactNode } from "react";
import { Switch } from "@/components/common/Switch";
import {
    Icon,
    MinusIcon,
    PlusIcon,
    SquarePenIcon,
} from "@/components/common/icons";
import { Input as ControlInput } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { cn } from "@/lib/cn";
import { BookingError } from "./BookingCard";
import { BookingInfo } from "./BookingInfo";
import { BOOKING_CONTROL, BOOKING_SELECT } from "./classes";

export type BookingChoice = { value: string; label: string };

/** A label with the small (i) after it. `infoLabel` names the (i) button; `hint` is the bubble. */
function LabelRow({
    htmlFor,
    id,
    label,
    hint,
    infoLabel,
    strong = false,
}: {
    htmlFor?: string;
    id?: string;
    label: string;
    hint?: string;
    infoLabel?: string;
    strong?: boolean;
}) {
    const text = cn(
        "text-sm text-foreground",
        strong ? "font-semibold" : "font-medium",
    );

    return (
        <span className="inline-flex min-h-6 min-w-0 items-center gap-1.5">
            {htmlFor !== undefined || id === undefined ? (
                <label id={id} htmlFor={htmlFor} className={text}>
                    {label}
                </label>
            ) : (
                <span id={id} className={text}>
                    {label}
                </span>
            )}
            {hint !== undefined ? (
                <BookingInfo label={infoLabel ?? label}>{hint}</BookingInfo>
            ) : null}
        </span>
    );
}

/** The grid of dropdowns: one column, two from a 36rem tab, three (`cols3`) from 56rem. */
export function BookingFields({
    cols3 = false,
    children,
}: {
    cols3?: boolean;
    children?: ReactNode;
}) {
    return (
        <div
            className={cn(
                "grid grid-cols-1 gap-x-5 gap-y-4 @xl:grid-cols-2",
                cols3 && "@4xl:grid-cols-3",
            )}
        >
            {children}
        </div>
    );
}

/** A dropdown row: label and (i), the select, and a suffix ("before the session") joined to it. */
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
            <LabelRow
                htmlFor={id}
                label={label}
                hint={hint}
                infoLabel={infoLabel}
            />
            <div className="flex min-w-0 items-stretch">
                <div className="min-w-0 flex-1">
                    <NativeSelect
                        id={id}
                        value={value}
                        aria-describedby={
                            suffix !== undefined ? `${id}-suffix` : undefined
                        }
                        onChange={(event) => onChange(event.target.value)}
                        className={cn(
                            BOOKING_SELECT,
                            suffix !== undefined && "rounded-e-none",
                        )}
                    >
                        {choices.map((choice) => (
                            <option key={choice.value} value={choice.value}>
                                {choice.label}
                            </option>
                        ))}
                    </NativeSelect>
                </div>
                {suffix !== undefined ? (
                    <span
                        id={`${id}-suffix`}
                        className="inline-flex shrink-0 items-center whitespace-nowrap rounded-e-[0.6rem] border border-s-0 border-control-border bg-muted px-3 text-small text-muted-foreground"
                    >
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
            <LabelRow
                htmlFor={id}
                label={label}
                hint={hint}
                infoLabel={infoLabel}
            />
            <ControlInput
                id={id}
                type="number"
                inputMode="numeric"
                dir="ltr"
                min={min}
                max={max}
                step={1}
                value={text}
                className={cn(
                    BOOKING_CONTROL,
                    "[appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none",
                )}
                aria-invalid={error !== undefined || undefined}
                onChange={(event) => {
                    setText(event.target.value);
                    if (
                        event.target.value.trim() !== "" &&
                        Number.isFinite(Number(event.target.value))
                    )
                        onChange(Number(event.target.value));
                }}
                onBlur={() => setText(String(value))}
            />
            {error !== undefined ? <BookingError>{error}</BookingError> : null}
        </div>
    );
}

/** Several dropdowns, one per place, under one label; it takes the whole row. */
export function BookingGroup({
    label,
    hint,
    infoLabel,
    children,
}: {
    label: string;
    hint?: string;
    infoLabel?: string;
    children?: ReactNode;
}) {
    const labelId = useId();

    return (
        <div
            role="group"
            aria-labelledby={labelId}
            className="col-span-full flex min-w-0 flex-col gap-2"
        >
            <LabelRow
                id={labelId}
                label={label}
                hint={hint}
                infoLabel={infoLabel}
            />
            <div className="grid grid-cols-[repeat(auto-fill,minmax(12rem,1fr))] gap-x-5 gap-y-3 rounded-[0.625rem] border border-[#eef1f5] bg-muted px-4 py-3.5 dark:border-white/10 [&_label]:font-normal">
                {children}
            </div>
        </div>
    );
}

/** A label with its (i) at the start and a switch at the end. */
export function BookingSwitchRow({
    id,
    label,
    hint,
    infoLabel,
    checked,
    disabled = false,
    describedBy,
    onChange,
}: {
    id: string;
    label: string;
    hint?: string;
    infoLabel?: string;
    checked: boolean;
    disabled?: boolean;
    describedBy?: string;
    onChange: (checked: boolean) => void;
}) {
    return (
        <div className="flex items-center justify-between gap-4">
            <LabelRow
                id={`${id}-label`}
                htmlFor={id}
                label={label}
                hint={hint}
                infoLabel={infoLabel}
            />
            <Switch
                id={id}
                labelledBy={`${id}-label`}
                describedBy={describedBy}
                checked={checked}
                disabled={disabled}
                onChange={onChange}
            />
        </div>
    );
}

/** The master switch in the first card's header: bold label, its (i), and the large switch, 0.75rem apart. */
export function BookingMasterSwitch({
    id,
    label,
    hint,
    infoLabel,
    checked,
    disabled = false,
    describedBy,
    onChange,
}: {
    id: string;
    label: string;
    hint: string;
    infoLabel: string;
    checked: boolean;
    disabled?: boolean;
    describedBy?: string;
    onChange: (checked: boolean) => void;
}) {
    return (
        <div className="inline-flex items-center gap-3 max-sm:w-full max-sm:justify-between">
            <LabelRow
                id={`${id}-label`}
                htmlFor={id}
                label={label}
                hint={hint}
                infoLabel={infoLabel}
                strong
            />
            <Switch
                id={id}
                labelledBy={`${id}-label`}
                describedBy={describedBy}
                checked={checked}
                disabled={disabled}
                onChange={onChange}
            />
        </div>
    );
}

/** A switch with its text beside it and the (i) after, as the "Offered online" toggle of a place. */
export function BookingInlineSwitch({
    id,
    label,
    hint,
    infoLabel,
    checked,
    onChange,
}: {
    id: string;
    label: string;
    hint: string;
    infoLabel: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
}) {
    return (
        <span className="inline-flex items-center gap-1.5">
            <Switch
                id={id}
                label={label}
                checked={checked}
                onChange={onChange}
            />
            <BookingInfo label={infoLabel} align="end">
                {hint}
            </BookingInfo>
        </span>
    );
}

const MIN_MINUTES = 15;
const MAX_MINUTES = 180;
const STEP_MINUTES = 5;

const fit = (minutes: number) =>
    Math.min(
        MAX_MINUTES,
        Math.max(
            MIN_MINUTES,
            Math.round(minutes / STEP_MINUTES) * STEP_MINUTES,
        ),
    );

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
            <span
                id={`${id}-label`}
                className="text-sm font-medium text-foreground"
            >
                {label}
            </span>
            <div
                role="radiogroup"
                aria-labelledby={`${id}-label`}
                className="flex flex-wrap gap-1.5"
            >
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
                        <span
                            data-unit
                            className="font-normal text-muted-foreground"
                        >
                            {" "}
                            {unit}
                        </span>
                    </Pill>
                ))}
                <Pill
                    name={id}
                    checked={custom}
                    onPick={() => setCustomOpen(true)}
                >
                    <Icon icon={SquarePenIcon} />
                    {customLabel}
                </Pill>
            </div>
            {custom ? (
                <div className="flex flex-wrap items-center gap-x-2.5 gap-y-1.5 rounded-[0.625rem] bg-muted px-2.5 py-2">
                    <div className="inline-flex items-stretch overflow-hidden rounded-[0.625rem] border border-border bg-card transition-[border-color,box-shadow] focus-within:border-primary focus-within:ring-[3px] focus-within:ring-primary/20">
                        <StepButton
                            label={lessLabel}
                            disabled={value <= MIN_MINUTES}
                            onClick={() => nudge(-STEP_MINUTES)}
                        >
                            <Icon icon={MinusIcon} />
                        </StepButton>
                        <input
                            id={`${id}-manual`}
                            type="number"
                            inputMode="numeric"
                            dir="ltr"
                            min={MIN_MINUTES}
                            max={MAX_MINUTES}
                            step={STEP_MINUTES}
                            aria-label={inputLabel}
                            aria-describedby={`${id}-range`}
                            value={value}
                            className="w-[3.75rem] border-0 border-x border-[#eef1f5] bg-transparent p-0 text-center text-[0.9375rem] font-semibold text-foreground tabular-nums outline-none [appearance:textfield] dark:border-white/10 [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
                            onChange={(event) => {
                                setEdited(true);
                                onChange(Number(event.target.value));
                            }}
                            onBlur={() => {
                                if (edited)
                                    onChange(
                                        Number.isFinite(value)
                                            ? fit(value)
                                            : 60,
                                    );
                            }}
                        />
                        <StepButton
                            label={moreLabel}
                            disabled={value >= MAX_MINUTES}
                            onClick={() => nudge(STEP_MINUTES)}
                        >
                            <Icon icon={PlusIcon} />
                        </StepButton>
                    </div>
                    <span className="whitespace-nowrap text-[0.8125rem] text-muted-foreground">
                        {minutesLabel}
                    </span>
                    <span
                        id={`${id}-range`}
                        className="text-[0.8125rem] leading-[1.45] text-muted-foreground"
                    >
                        {rangeHint}
                    </span>
                </div>
            ) : null}
            {error !== undefined ? <BookingError>{error}</BookingError> : null}
        </div>
    );
}

function Pill({
    name,
    checked,
    onPick,
    children,
}: {
    name: string;
    checked: boolean;
    onPick: () => void;
    children?: ReactNode;
}) {
    return (
        <label className="relative inline-flex cursor-pointer">
            <input
                type="radio"
                name={name}
                checked={checked}
                onChange={onPick}
                className="peer sr-only"
            />
            <span className="inline-flex min-h-9 items-center gap-[0.3rem] rounded-full border border-border bg-card px-3 text-[0.8125rem] font-medium whitespace-nowrap text-foreground tabular-nums transition-colors hover:border-primary-border hover:bg-primary-soft peer-checked:border-primary peer-checked:bg-primary peer-checked:text-primary-foreground peer-checked:shadow-[0_2px_8px_rgba(26,107,158,0.25)] peer-checked:[&>[data-unit]]:text-primary-foreground/80 peer-checked:hover:bg-primary peer-focus-visible:ring-[3px] peer-focus-visible:ring-primary/25 max-lg:min-h-11 [&_svg]:size-[0.9375rem]">
                {children}
            </span>
        </label>
    );
}

function StepButton({
    label,
    disabled,
    onClick,
    children,
}: {
    label: string;
    disabled: boolean;
    onClick: () => void;
    children?: ReactNode;
}) {
    return (
        <button
            type="button"
            aria-label={label}
            disabled={disabled}
            onClick={onClick}
            className="inline-flex size-10 shrink-0 cursor-pointer items-center justify-center border-0 bg-transparent text-foreground transition-colors hover:bg-primary-soft hover:text-primary-ink disabled:cursor-not-allowed disabled:text-[#cbd5e1] disabled:hover:bg-transparent focus-visible:bg-primary-soft focus-visible:outline-none"
        >
            {children}
        </button>
    );
}
