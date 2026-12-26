import * as React from "react"
import { cn } from "@/lib/cn"
import { useAdminKit } from "@/lib/kit/adminKit"
import { ADMIN_PLACEHOLDER, ADMIN_TOUCH_HEIGHT } from "./adminLooks"

function Input({ className, type, ...props }: React.ComponentProps<"input">) {
  const admin = useAdminKit()
  // app: the 44px touch height is for plain inputs; a group control (data-slot="input-group-control") sits in a group that carries its own
  const touch = type !== "checkbox" && type !== "radio" && type !== "file" && !("data-slot" in props)

  return (
    <input
      type={type}
      data-slot="input"
      className={cn(
        "no-spin-buttons h-9 w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-1 text-base shadow-xs transition-[color,box-shadow] outline-none selection:bg-primary selection:text-primary-foreground file:inline-flex file:h-7 file:border-0 file:bg-transparent file:text-sm file:font-medium file:text-foreground placeholder:text-muted-foreground disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 md:text-sm dark:bg-input/30",
        "focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50",
        "aria-invalid:border-destructive aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40",
        className,
        admin && cn(ADMIN_PLACEHOLDER, touch && ADMIN_TOUCH_HEIGHT)
      )}
      {...props}
    />
  )
}

export { Input }
