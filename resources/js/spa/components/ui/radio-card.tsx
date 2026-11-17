import * as React from "react"
import { cn } from "@/lib/cn"
import { RadioGroup as RadioGroupPrimitive } from "radix-ui"

/**
 * A radio item drawn by its caller (a selectable card): the Radix radio without the dot, so the caller's
 * children are the whole control. Sits in a `RadioGroup` from ./radio-group, which gives the arrow keys.
 */
function RadioCard({
  className,
  ...props
}: React.ComponentProps<typeof RadioGroupPrimitive.Item>) {
  return (
    <RadioGroupPrimitive.Item
      data-slot="radio-card"
      className={cn(
        "outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50",
        className
      )}
      {...props}
    />
  )
}

export { RadioCard }
