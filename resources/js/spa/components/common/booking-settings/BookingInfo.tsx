import type { ReactNode } from "react";
import { Tooltip as Tip } from "radix-ui";
import { InfoIcon } from "@/components/common/icons";
import { useTipState } from "@/components/common/useTipState";

/**
 * The (i) next to a label or a card title, as the Filament Booking tab draws it: a 24px round button with an 18px glyph and a
 * white card bubble (up to 18rem, no arrow). Hover, keyboard focus and a tap open it; Esc or a tap outside closes it.
 */
export function BookingInfo({
    label,
    children,
    align = "start",
}: {
    label: string;
    children: ReactNode;
    align?: "start" | "center" | "end";
}) {
    const { open, setOpen, trigger, onClick } =
        useTipState<HTMLButtonElement>();

    return (
        <Tip.Provider delayDuration={0}>
            <Tip.Root open={open} onOpenChange={setOpen}>
                <Tip.Trigger asChild>
                    <button
                        ref={trigger}
                        type="button"
                        aria-label={label}
                        onClick={onClick}
                        className="inline-flex size-6 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-primary-soft hover:text-primary-ink focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary [&_svg]:size-[1.125rem]"
                    >
                        <InfoIcon aria-hidden="true" />
                    </button>
                </Tip.Trigger>
                <Tip.Portal>
                    <Tip.Content
                        side="bottom"
                        align={align}
                        sideOffset={6}
                        collisionPadding={8}
                        className="z-50 w-max max-w-[min(18rem,78vw)] rounded-[0.625rem] border border-border bg-card px-3 py-2 text-start text-[0.8125rem] leading-[1.45] font-normal tracking-normal text-foreground normal-case shadow-[0_12px_32px_rgba(15,23,42,0.14)]"
                    >
                        {children}
                    </Tip.Content>
                </Tip.Portal>
            </Tip.Root>
        </Tip.Provider>
    );
}
