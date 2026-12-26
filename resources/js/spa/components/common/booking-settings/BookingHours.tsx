import { useId, type ReactNode } from "react";
import {
    CheckIcon,
    GlobeIcon,
    Icon,
    PlusIcon,
    XIcon,
} from "@/components/common/icons";
import { Input as ControlInput } from "@/components/ui/input";
import { cn } from "@/lib/cn";
import { BOOKING_CONTROL } from "./classes";

/** The practice time zone, as its raw id. `srLabel` is read before the id by a screen reader; `title` is the hover text. */
export function BookingTimezone({
    zone,
    title,
    srLabel,
}: {
    zone: string;
    title: string;
    srLabel: string;
}) {
    return (
        <span
            title={title}
            className="inline-flex items-center gap-1.5 rounded-full border border-border bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground [&_svg]:size-3.5"
        >
            <Icon icon={GlobeIcon} />
            <span>
                <span className="sr-only">{srLabel} </span>
                {zone}
            </span>
        </span>
    );
}

/**
 * One place: its name and address and the "Offered online" switch on the first row; under it the week in one line (`summary`)
 * and the Edit / Done button (`toggle`). `children` is the editor, shown while the place is open for editing.
 */
export function BookingLocation({
    id,
    name,
    address,
    offered,
    control,
    summary,
    toggle,
    children,
}: {
    id: string;
    name: string;
    address?: string;
    offered: boolean;
    control?: ReactNode;
    summary: ReactNode;
    toggle?: ReactNode;
    children?: ReactNode;
}) {
    const titleId = `booking-location-${id}`;

    return (
        <section
            aria-labelledby={titleId}
            className={`flex min-w-0 flex-col gap-2.5 rounded-[0.875rem] border px-4 py-3.5 ${offered ? "border-primary-border" : "border-border"}`}
        >
            <header className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2.5">
                <div className="flex min-w-0 flex-col gap-0.5">
                    <h3
                        id={titleId}
                        className="text-[0.9375rem] font-semibold text-foreground [overflow-wrap:anywhere]"
                    >
                        {name}
                    </h3>
                    {address ? (
                        <p className="text-small leading-[1.45] text-muted-foreground [overflow-wrap:anywhere]">
                            {address}
                        </p>
                    ) : null}
                </div>
                {control}
            </header>
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <p
                    id={`${titleId}-summary`}
                    className={`min-w-0 text-sm [overflow-wrap:anywhere] ${offered ? "text-foreground" : "text-muted-foreground"}`}
                >
                    {summary}
                </p>
                {toggle}
            </div>
            {children}
        </section>
    );
}

/** The seven day pills of a place. */
export function BookingDayPills({
    label,
    help,
    children,
}: {
    label: string;
    help: string;
    children?: ReactNode;
}) {
    return (
        <div className="flex min-w-0 flex-col gap-1.5">
            <fieldset
                aria-label={label}
                className="flex flex-wrap gap-1.5"
            >
                {children}
            </fieldset>
            <p className="text-small text-muted-foreground">{help}</p>
        </div>
    );
}

/** One day as a toggle button (aria-pressed): square and with a tick when open, so it never reads as the round "Offered online" switch. */
export function BookingDayPill({
    id,
    name,
    short,
    pressed,
    onToggle,
}: {
    id: string;
    name: string;
    short: string;
    pressed: boolean;
    onToggle: () => void;
}) {
    return (
        <button
            id={id}
            type="button"
            aria-pressed={pressed}
            aria-label={name}
            onClick={onToggle}
            className={cn(
                "inline-flex min-h-9 min-w-[3.25rem] cursor-pointer items-center justify-center gap-1 rounded-lg border px-2.5 text-[0.8125rem] font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary max-lg:min-h-11",
                pressed
                    ? "border-primary bg-primary text-primary-foreground"
                    : "border-border bg-card text-muted-foreground hover:border-primary-border hover:bg-primary-soft hover:text-primary-ink",
            )}
        >
            {pressed ? <Icon icon={CheckIcon} size="sm" /> : null}
            <span aria-hidden="true">{short}</span>
        </button>
    );
}

/** An open day: its name, then its ranges and "Add hours". */
export function BookingDayRow({
    name,
    children,
}: {
    name: string;
    children?: ReactNode;
}) {
    return (
        <div className="flex min-w-0 flex-col gap-1.5 border-t border-[#eef1f5] py-2 dark:border-white/10 @xl:grid @xl:grid-cols-[9.5rem_minmax(0,1fr)] @xl:items-start @xl:gap-x-4">
            <span className="flex min-h-10 items-center text-sm font-medium text-foreground">
                {name}
            </span>
            <div className="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-2 @xl:min-h-10">
                {children}
            </div>
        </div>
    );
}

/** A from–to pair of time boxes (15-minute steps, always left to right), the remove button, and the problem with this range. */
export function BookingRange({
    startLabel,
    endLabel,
    start,
    end,
    onStart,
    onEnd,
    removeLabel,
    onRemove,
    problem,
}: {
    startLabel: string;
    endLabel: string;
    start: string;
    end: string;
    onStart: (value: string) => void;
    onEnd: (value: string) => void;
    removeLabel: string;
    onRemove: () => void;
    problem?: string;
}) {
    const invalid = problem !== undefined;
    const errorId = useId();
    const time = cn(
        BOOKING_CONTROL,
        "min-w-0 w-full px-2 tabular-nums @xl:w-[8.5rem]",
    );

    return (
        <div className="flex w-full min-w-0 flex-col gap-1 @xl:w-auto">
            <div className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-1.5 @[24rem]:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)_auto] @xl:inline-flex">
                <ControlInput
                    type="time"
                    step={900}
                    dir="ltr"
                    aria-label={startLabel}
                    aria-invalid={invalid || undefined}
                    aria-describedby={invalid ? errorId : undefined}
                    value={start}
                    onChange={(event) => onStart(event.target.value)}
                    className={time}
                />
                <span aria-hidden="true" className="hidden text-muted-foreground @[24rem]:inline">
                    –
                </span>
                <ControlInput
                    type="time"
                    step={900}
                    dir="ltr"
                    aria-label={endLabel}
                    aria-invalid={invalid || undefined}
                    aria-describedby={invalid ? errorId : undefined}
                    value={end}
                    onChange={(event) => onEnd(event.target.value)}
                    className={time}
                />
                <button
                    type="button"
                    title={removeLabel}
                    onClick={onRemove}
                    className="inline-flex size-9 shrink-0 cursor-pointer @max-[24rem]:col-start-2 @max-[24rem]:row-span-2 @max-[24rem]:row-start-1 items-center justify-center rounded-lg border-0 bg-transparent text-muted-foreground transition-colors hover:bg-soft-danger hover:text-destructive max-lg:size-11 [&_svg]:size-[1.125rem]"
                >
                    <Icon icon={XIcon} size="sm" />
                    <span className="sr-only">{removeLabel}</span>
                </button>
            </div>
            {problem !== undefined ? (
                <p
                    id={errorId}
                    role="alert"
                    className="max-w-md text-small text-destructive"
                >
                    {problem}
                </p>
            ) : null}
        </div>
    );
}

/** The dashed "Add hours" button of a day. */
export function BookingAddHours({
    label,
    ariaLabel,
    onClick,
}: {
    label: string;
    ariaLabel: string;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            aria-label={ariaLabel}
            onClick={onClick}
            className="inline-flex min-h-9 cursor-pointer items-center gap-1 rounded-lg border border-dashed border-primary-border bg-transparent px-2.5 py-1 text-[0.8125rem] font-medium text-primary transition-colors hover:border-solid hover:bg-primary-soft focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary max-lg:min-h-11"
        >
            <Icon icon={PlusIcon} />
            <span>{label}</span>
        </button>
    );
}
