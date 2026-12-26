import * as React from "react"
import { cva, type VariantProps } from "class-variance-authority"
import { cn } from "@/lib/cn"
import { Slot } from "radix-ui"
import { useAdminKit } from "@/lib/kit/adminKit"
import { ADMIN_ICON_BUTTON, ADMIN_POPUP_BUTTON, ADMIN_TOUCH_HEIGHT } from "./adminLooks"

const buttonVariants = cva(
  "inline-flex shrink-0 items-center justify-center gap-2 rounded-md text-sm font-medium whitespace-nowrap transition-all outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:pointer-events-none disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4",
  {
    variants: {
      variant: {
        default: "bg-primary text-primary-foreground hover:bg-primary/90",
        // app: solid fill with its -foreground token (dark text in dark mode), so the contrast guard measures what is drawn
        destructive:
          "bg-destructive text-destructive-foreground hover:bg-destructive/90 focus-visible:ring-destructive/20 dark:focus-visible:ring-destructive/40",
        // app: outline secondary CTAs tinted amber / violet (e.g. analytics exports)
        warning:
          "border border-warning/40 bg-warning/10 text-warning-soft-foreground shadow-xs hover:bg-warning/15 focus-visible:ring-warning/20 dark:border-warning/50 dark:bg-warning/10 dark:text-warning-soft-foreground dark:hover:bg-warning/20",
        violet:
          "border border-violet/40 bg-violet/10 text-violet-soft-foreground shadow-xs hover:bg-violet/15 focus-visible:ring-violet/20 dark:border-violet/50 dark:bg-violet/10 dark:text-violet-soft-foreground dark:hover:bg-violet/20",
        // app: the portal accent as a tinted outline (a row's "View" link on a dashboard card)
        soft:
          "border border-primary/28 bg-primary/12 text-primary-ink shadow-xs hover:border-primary/40 hover:bg-primary/18 focus-visible:ring-primary/20",
        // app: the admin's in-page destructive action: a danger outline; the solid red is for the confirm dialog only
        "destructive-outline":
          "border border-destructive/40 bg-background text-destructive shadow-xs hover:bg-destructive/10 focus-visible:ring-destructive/20 dark:border-destructive/50 dark:bg-transparent dark:hover:bg-destructive/15 dark:focus-visible:ring-destructive/40",
        outline:
          "border bg-background shadow-xs hover:bg-accent hover:text-accent-foreground dark:border-input dark:bg-input/30 dark:hover:bg-input/50",
        // app: the record pages' secondary button (Filament .pp-btn-secondary): an 8% accent tint and a 32% accent
        // outline over the page; bg-clip-padding keeps the outline blended with the page, not with the tint
        tinted:
          "border border-primary/32 bg-primary/8 bg-clip-padding font-normal text-primary transition-[background-color,border-color,color] duration-150 hover:border-primary hover:bg-primary/14 hover:text-primary-ink",
        // app: the record pages' overflow button (Filament .pp-overflow-btn): grey outline on the page background
        outlined:
          "border border-control-border bg-background text-control-foreground transition-[background-color] duration-150 hover:bg-band dark:border-border dark:bg-band dark:text-foreground",
        secondary:
          "bg-secondary text-secondary-foreground hover:bg-secondary/80",
        ghost:
          "hover:bg-accent hover:text-accent-foreground dark:hover:bg-accent/50",
        link: "text-primary underline-offset-4 hover:underline",
      },
      size: {
        default: "h-9 px-4 py-2 has-[>svg]:px-3",
        xs: "h-6 gap-1 rounded-md px-2 text-xs has-[>svg]:px-1.5 [&_svg:not([class*='size-'])]:size-3",
        sm: "h-8 gap-1.5 rounded-md px-3 has-[>svg]:px-2.5",
        lg: "h-10 rounded-md px-6 has-[>svg]:px-4",
        // app: the admin's large size: 44px, the phone touch target
        touch: "h-11 rounded-md px-5 has-[>svg]:px-4",
        icon: "size-9",
        "icon-xs": "size-6 rounded-md [&_svg:not([class*='size-'])]:size-3",
        "icon-sm": "size-8",
        "icon-lg": "size-10",
        "icon-touch": "size-11",
        // app: the record pages' buttons (Filament .pp-btn-primary / -secondary / .pp-overflow-btn): 13px on an 8px
        // radius; 44px targets below lg, as the record pages' phone and tablet layout has them
        record:
          "h-auto gap-1.5 rounded-sm px-[18px] py-2 text-[13px] max-lg:min-h-11 max-lg:min-w-11 max-lg:whitespace-normal [&_svg:not([class*='size-'])]:size-[13px]",
        // app: the Health Profile card's "+ Add" header button (Filament .mh-btn-primary): 7px 16px, 13px/500, 8px radius
        section:
          "h-auto gap-1.5 rounded-sm px-4 py-[7px] text-[13px] font-medium max-lg:min-h-11 max-lg:min-w-11 max-lg:whitespace-normal",
        "icon-record":
          "h-auto rounded-sm px-2.5 py-[7px] text-[15px] max-lg:min-h-11 max-lg:min-w-11 [&_svg:not([class*='size-'])]:size-4",
      },
    },
    compoundVariants: [
      // app: the record secondary button's padding, and the record primary's hover (the brand's deeper step; in dark
      // the deeper step is a light ink, so it keeps the 90% fill)
      { variant: "tinted", size: "record", class: "px-3.5 py-[7px]" },
      { variant: "default", size: "record", class: "hover:bg-primary-ink dark:hover:bg-primary/90" },
      { variant: "default", size: "section", class: "hover:bg-primary-ink dark:hover:bg-primary/90" },
    ],
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  }
)

// app: the Admin panel's touch targets and hit areas (lib/kit/adminKit.tsx); nothing is added outside the Admin shell. A Radix trigger
// (tooltip, dropdown, popover) that wraps a Button with asChild replaces its data-slot, and the old [data-slot=button] rules did not reach those, so neither does this.
function adminButtonLook(size: string | null | undefined, hasPopup: boolean) {
  if (size === "icon" || size === "icon-sm") {
    return ADMIN_ICON_BUTTON
  }
  if (size?.startsWith("icon")) {
    return undefined
  }

  return cn(ADMIN_TOUCH_HEIGHT, hasPopup && ADMIN_POPUP_BUTTON)
}

function Button({
  className,
  variant = "default",
  size = "default",
  asChild = false,
  ...props
}: React.ComponentProps<"button"> &
  VariantProps<typeof buttonVariants> & {
    asChild?: boolean
  }) {
  const Comp = asChild ? Slot.Root : "button"
  const admin = useAdminKit()

  return (
    <Comp
      data-slot="button"
      data-variant={variant}
      data-size={size}
      className={cn(buttonVariants({ variant, size, className }), admin && !("data-slot" in props) && adminButtonLook(size, props["aria-haspopup"] !== undefined))}
      {...props}
    />
  )
}

export { Button, buttonVariants }
