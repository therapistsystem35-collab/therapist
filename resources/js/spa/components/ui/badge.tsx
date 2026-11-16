import * as React from "react"
import { cva, type VariantProps } from "class-variance-authority"
import { cn } from "@/lib/cn"
import { Slot } from "radix-ui"

const badgeVariants = cva(
  "inline-flex w-fit shrink-0 items-center justify-center gap-1 overflow-hidden rounded-full border border-transparent px-2 py-0.5 text-xs font-medium whitespace-nowrap transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 [&>svg]:pointer-events-none [&>svg]:size-3",
  {
    variants: {
      variant: {
        default: "bg-primary text-primary-foreground [a&]:hover:bg-primary/90",
        // app: secondary (Badge tone="neutral") reads as a soft grey chip: a --muted fill and a subtle border, not bare text
        secondary:
          "border-border/60 bg-muted text-foreground [a&]:hover:bg-muted/80",
        // app: status badges are soft, never solid: a 10% tint, a faint border, and the darker -soft-foreground text
        // (the contrast guard measures that text on the tint). Solid fills are for actions (Button), not statuses.
        destructive:
          "border-destructive/20 bg-destructive/10 text-destructive-soft-foreground focus-visible:ring-destructive/20 dark:focus-visible:ring-destructive/40 [a&]:hover:bg-destructive/15",
        // app: success and warning, built like destructive
        success:
          "border-success/20 bg-success/10 text-success-soft-foreground focus-visible:ring-success/20 [a&]:hover:bg-success/15",
        warning:
          "border-warning/20 bg-warning/10 text-warning-soft-foreground focus-visible:ring-warning/20 [a&]:hover:bg-warning/15",
        // app: info (a neutral notice, distinct from the portal accent), built like success
        info:
          "border-info/20 bg-info/10 text-info-soft-foreground focus-visible:ring-info/20 [a&]:hover:bg-info/15",
        // app: the portal accent as a soft status (a scheduled visit), built like success; text is the deeper --primary-ink
        primary:
          "border-primary/20 bg-primary/10 text-primary-ink focus-visible:ring-primary/20 [a&]:hover:bg-primary/15",
        // app: the quietest status (Badge tone="outline"): a clearer border (foreground at 20%, reads in dark too), no fill, muted text
        outline:
          "border-foreground/20 bg-transparent text-muted-foreground [a&]:hover:bg-accent [a&]:hover:text-accent-foreground",
        ghost: "[a&]:hover:bg-accent [a&]:hover:text-accent-foreground",
        link: "text-primary underline-offset-4 [a&]:hover:underline",
      },
    },
    defaultVariants: {
      variant: "default",
    },
  }
)

function Badge({
  className,
  variant = "default",
  asChild = false,
  ...props
}: React.ComponentProps<"span"> &
  VariantProps<typeof badgeVariants> & { asChild?: boolean }) {
  const Comp = asChild ? Slot.Root : "span"

  return (
    <Comp
      data-slot="badge"
      data-variant={variant}
      className={cn(badgeVariants({ variant }), className)}
      {...props}
    />
  )
}

export { Badge, badgeVariants }
