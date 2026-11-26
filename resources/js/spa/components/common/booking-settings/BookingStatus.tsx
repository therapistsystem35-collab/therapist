import {
    useEffect,
    useRef,
    useState,
    type MouseEvent,
    type ReactNode,
} from "react";
import {
    ArrowUpRightIcon,
    CheckIcon,
    ClipboardIcon,
    Icon,
    LinkIcon,
    type IconComponent,
} from "@/components/common/icons";
import { Button as UiButton } from "@/components/ui/button";
import { cn } from "@/lib/cn";
import { BOOKING_BTN, BOOKING_BTN_QUIET, BOOKING_BTN_RAW } from "./classes";

export type BookingTone = "success" | "warning" | "danger";

const TONE: Record<BookingTone, { box: string; dot: string }> = {
    success: {
        box: "border-soft-success-border bg-soft-success text-soft-success-foreground",
        dot: "bg-success-dot",
    },
    warning: {
        box: "border-soft-warning-border bg-soft-warning text-soft-warning-foreground",
        dot: "bg-warning-dot",
    },
    danger: {
        box: "border-soft-danger-border bg-soft-danger text-soft-danger-foreground",
        dot: "bg-destructive",
    },
};

export type BookingStatusLink = {
    label: string;
    href: string;
    external?: boolean;
    onClick?: (event: MouseEvent<HTMLAnchorElement>) => void;
};

/** "Your booking page" with a coloured dot, what it is now, and the one link that fixes or opens it. */
export function BookingStatusLine({
    tone,
    label,
    text,
    link,
    state,
}: {
    tone: BookingTone;
    label: string;
    text: string;
    link?: BookingStatusLink;
    state?: string;
}) {
    return (
        <p
            role="status"
            data-tone={tone}
            data-state={state}
            className={`flex flex-wrap items-center gap-x-2.5 gap-y-1 rounded-[0.625rem] border px-3.5 py-2.5 text-sm leading-[1.4] ${TONE[tone].box}`}
        >
            <span
                aria-hidden="true"
                className={`size-2 shrink-0 rounded-full ${TONE[tone].dot}`}
            />
            <span className="font-semibold">{label}</span>
            <span className="min-w-0">{text}</span>
            {link !== undefined ? (
                <a
                    href={link.href}
                    onClick={link.onClick}
                    {...(link.external
                        ? { target: "_blank", rel: "noopener noreferrer" }
                        : {})}
                    className="ms-auto inline-flex items-center gap-1 font-semibold underline underline-offset-2"
                >
                    {link.label}
                    {link.external ? <Icon icon={ArrowUpRightIcon} /> : null}
                </a>
            ) : null}
        </p>
    );
}

/** Why the switch is off. */
export function BookingReason({
    id,
    children,
}: {
    id: string;
    children?: ReactNode;
}) {
    return (
        <p
            id={id}
            className="rounded-[0.625rem] bg-soft-warning px-3 py-2 text-small text-soft-warning-foreground"
        >
            {children}
        </p>
    );
}

export type BookingStep = { label: string; done: boolean; status: string };

/** The setup checklist: a done tick or the step number, and the state in words for a screen reader. */
export function BookingSteps({
    label,
    steps,
}: {
    label: string;
    steps: BookingStep[];
}) {
    return (
        <ol aria-label={label} className="flex flex-wrap gap-x-6 gap-y-2">
            {steps.map((step, index) => (
                <li
                    key={step.label}
                    className={`flex items-center gap-2 text-small ${step.done ? "text-foreground" : "text-muted-foreground"}`}
                >
                    <span
                        aria-hidden="true"
                        className={`inline-flex size-[1.375rem] shrink-0 items-center justify-center rounded-full border text-[0.6875rem] font-semibold ${step.done ? "border-primary bg-primary text-primary-foreground" : "border-input"}`}
                    >
                        {step.done ? <Icon icon={CheckIcon} /> : index + 1}
                    </span>
                    <span>{step.label}</span>
                    <span className="sr-only">{step.status}</span>
                </li>
            ))}
        </ol>
    );
}

/** The link, read-only, always left to right, on one line. `shown` may be shortened in the middle; `full` is its title and its name for a screen reader. */
export function BookingLinkBox({
    label,
    shown,
    full,
}: {
    label: string;
    shown: string;
    full: string;
}) {
    return (
        <div className="flex min-h-10 min-w-0 items-center gap-2 rounded-[0.625rem] border border-border bg-muted px-3 py-1.5 text-sm text-foreground">
            <Icon icon={LinkIcon} />
            <span
                dir="ltr"
                title={full}
                aria-hidden="true"
                className="min-w-0 truncate"
            >
                {shown}
            </span>
            <span className="sr-only">
                {label}: {full}
            </span>
        </div>
    );
}

/** The link card's body: the link, then Copy (primary) and the secondary group, the "save first" hint, and the stats. */
export function BookingLinkBlock({
    box,
    copy,
    actions,
    hint,
    children,
}: {
    box: ReactNode;
    copy: ReactNode;
    actions: ReactNode;
    hint?: ReactNode;
    children?: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-2.5">
            {box}
            <div className="flex flex-col gap-2 @xl:flex-row @xl:flex-wrap">
                <div className="flex flex-col [&>*]:max-lg:h-11 @xl:[&>*]:min-w-40">
                    {copy}
                </div>
                <div
                    role="group"
                    className="flex flex-wrap gap-2 @xl:flex-nowrap [&>*]:flex-[1_1_7rem] @xl:[&>*]:flex-none"
                >
                    {actions}
                </div>
            </div>
            {hint}
            {children}
        </div>
    );
}

/** The look of a secondary link action: the quiet outlined button, 44px high on a phone. */
export const BOOKING_LINK_ACTION = cn(
    BOOKING_BTN_RAW,
    "max-lg:h-11 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:border-border disabled:hover:bg-card disabled:hover:text-foreground",
);

/** One secondary action of the link: a link (opens in a tab) or a button, and a plain disabled button while the form has unsaved changes. */
export function BookingLinkAction({
    label,
    icon,
    href,
    external = false,
    disabled = false,
    describedBy,
    onClick,
}: {
    label: string;
    icon: IconComponent;
    href?: string;
    external?: boolean;
    disabled?: boolean;
    describedBy?: string;
    onClick?: () => void;
}) {
    const className = BOOKING_LINK_ACTION;
    const content = (
        <>
            <Icon icon={icon} />
            <span>{label}</span>
        </>
    );

    if (href !== undefined && !disabled) {
        return (
            <a
                href={href}
                {...(external
                    ? { target: "_blank", rel: "noopener noreferrer" }
                    : {})}
                className={className}
            >
                {content}
            </a>
        );
    }

    return (
        <button
            type="button"
            disabled={disabled}
            aria-describedby={disabled ? describedBy : undefined}
            onClick={onClick}
            className={className}
        >
            {content}
        </button>
    );
}

async function copyText(text: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(text);
    } catch {
        const field = document.createElement("textarea");
        field.value = text;
        field.setAttribute("readonly", "");
        field.style.position = "fixed";
        field.style.opacity = "0";
        document.body.appendChild(field);
        field.select();
        try {
            document.execCommand("copy");
        } catch {
            /* nothing more to try */
        }
        document.body.removeChild(field);
    }
}

/** Copies `text`; for two seconds it reads "Copied" in the success colour. */
export function BookingCopyButton({
    text,
    label,
    copiedLabel,
    disabled = false,
    describedBy,
    quiet = false,
}: {
    text: string;
    label: string;
    copiedLabel: string;
    disabled?: boolean;
    describedBy?: string;
    /** The outlined secondary look instead of the filled primary one. */
    quiet?: boolean;
}) {
    const [copied, setCopied] = useState(false);
    const timer = useRef<number | undefined>(undefined);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    async function copy() {
        await copyText(text);
        setCopied(true);
        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => setCopied(false), 2000);
    }

    return (
        <UiButton
            type="button"
            disabled={disabled}
            aria-describedby={disabled ? describedBy : undefined}
            onClick={() => void copy()}
            aria-live="polite"
            className={cn(
                BOOKING_BTN,
                quiet
                    ? cn(BOOKING_BTN_QUIET, "max-lg:h-11 [&_svg]:size-[1.0625rem]")
                    : "border border-primary [&_svg]:size-[1.0625rem]",
                copied &&
                    "border-[#15803d] bg-[#15803d] text-white hover:bg-[#15803d]",
            )}
        >
            <Icon icon={copied ? CheckIcon : ClipboardIcon} />
            {copied ? copiedLabel : label}
        </UiButton>
    );
}
