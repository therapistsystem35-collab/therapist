import type { ReactNode } from "react";
import {
    CalendarDaysIcon,
    ChevronDownIcon,
    Icon,
    Trash2Icon,
} from "@/components/common/icons";
import { Collapsible } from "@/components/common/Collapsible";
import { Subsection } from "@/components/common/Subsection";
import { CollapsibleTrigger } from "@/components/ui/collapsible";

/** The list of time off. */
export function BookingTimeOffList({
    label,
    children,
}: {
    label: string;
    children?: ReactNode;
}) {
    return (
        <ul aria-label={label} className="flex flex-col gap-2">
            {children}
        </ul>
    );
}

/** One time off: a tinted calendar icon, when, where, the note, and a trash button. */
export function BookingTimeOffRow({
    when,
    where,
    note,
    removeLabel,
    disabled = false,
    onRemove,
}: {
    when: string;
    where?: string;
    note?: string;
    removeLabel: string;
    disabled?: boolean;
    onRemove: () => void;
}) {
    return (
        <li className="flex items-center gap-3 rounded-[0.625rem] border border-border py-2 ps-3 pe-2 transition-colors hover:border-[#cbd5e1] hover:bg-muted dark:hover:border-[#475569]">
            <span className="inline-flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary-soft text-primary [&_svg]:size-[1.2rem]">
                <Icon icon={CalendarDaysIcon} />
            </span>
            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                <span className="text-sm font-semibold text-foreground [overflow-wrap:anywhere]">
                    {when}
                </span>
                {where ? (
                    <span className="text-small leading-[1.45] text-muted-foreground">
                        {where}
                    </span>
                ) : null}
                {note ? (
                    <span className="text-small leading-[1.45] text-muted-foreground [overflow-wrap:anywhere]">
                        {note}
                    </span>
                ) : null}
            </div>
            <button
                type="button"
                title={removeLabel}
                disabled={disabled}
                onClick={onRemove}
                className="inline-flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-muted-foreground transition-colors hover:bg-soft-danger hover:text-destructive disabled:cursor-not-allowed disabled:opacity-50 max-lg:size-11 [&_svg]:size-[1.125rem]"
            >
                <Icon icon={Trash2Icon} />
                <span className="sr-only">{removeLabel}</span>
            </button>
        </li>
    );
}

/** A card that opens and closes ("More options"): the title and a one-line hint are the button. Closed to start with. */
export function BookingDisclosure({
    title,
    hint,
    children,
}: {
    title: string;
    hint: string;
    children?: ReactNode;
}) {
    return (
        <section className="rounded-2xl border border-border bg-card px-6 py-5 shadow-xs">
            <Collapsible>
                <CollapsibleTrigger className="group flex w-full cursor-pointer items-center justify-between gap-4 rounded-lg text-start focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                    <span className="flex min-w-0 flex-col gap-0.5">
                        <span className="text-body-lg leading-normal font-[650] tracking-[-0.01em] text-foreground">
                            {title}
                        </span>
                        <span className="text-small leading-[1.45] text-muted-foreground">
                            {hint}
                        </span>
                    </span>
                    <span className="inline-flex size-8 shrink-0 items-center justify-center rounded-full text-muted-foreground transition-[transform,background-color] group-hover:bg-secondary group-data-[state=open]:rotate-180 motion-reduce:transition-none [&_svg]:size-5">
                        <Icon icon={ChevronDownIcon} />
                    </span>
                </CollapsibleTrigger>
                <Collapsible.Content>
                    <div className="mt-4 flex flex-col gap-4 border-t border-border pt-5">
                        {children}
                    </div>
                </Collapsible.Content>
            </Collapsible>
        </section>
    );
}

/** A group of fields in More options: the kit Subsection title, one helper line, then the fields; groups after the first are divided by a line. */
export function BookingSubsection({
    title,
    help,
    children,
}: {
    title: string;
    help: string;
    children?: ReactNode;
}) {
    return (
        <Subsection title={title} divided>
            <p className="text-small leading-[1.45] text-muted-foreground">
                {help}
            </p>
            {children}
        </Subsection>
    );
}
