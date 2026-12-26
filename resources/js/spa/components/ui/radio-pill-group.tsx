import * as React from "react"
import { cn } from "@/lib/cn"
import { RadioGroup as RadioGroupPrimitive } from "radix-ui"

function RadioPillGroup({
  className,
  ...props
}: React.ComponentProps<typeof RadioGroupPrimitive.Root>) {
  return (
    <RadioGroupPrimitive.Root
      data-slot="radio-pill-group"
      className={cn("grid w-full grid-cols-2 gap-1 rounded-full border border-border bg-band p-1", className)}
      {...props}
    />
  )
}

function RadioPill({
  className,
  ...props
}: React.ComponentProps<typeof RadioGroupPrimitive.Item>) {
  return (
    <RadioGroupPrimitive.Item
      data-slot="radio-pill"
      className={cn(
        "min-h-11 rounded-full px-2 text-center text-sm font-semibold whitespace-nowrap text-muted-foreground outline-none transition-colors hover:bg-card hover:text-primary-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary data-[state=checked]:bg-primary-soft data-[state=checked]:text-primary-ink data-[state=checked]:ring-1 data-[state=checked]:ring-inset data-[state=checked]:ring-primary/28 motion-reduce:transition-none",
        className
      )}
      {...props}
    />
  )
}

export { RadioPillGroup, RadioPill }
