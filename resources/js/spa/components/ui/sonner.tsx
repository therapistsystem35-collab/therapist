"use client"

import * as React from "react"
import {
  CircleCheckIcon,
  InfoIcon,
  Loader2Icon,
  OctagonXIcon,
  TriangleAlertIcon,
} from "lucide-react"
import { Toaster as Sonner, type ToasterProps } from "sonner"

// app: the theme comes from html[data-theme] (colored | white | dark, set by the theme bootstrap), not a theme provider.
function documentTheme(): ToasterProps["theme"] {
  return document.documentElement.dataset.theme === "dark" ? "dark" : "light"
}

const Toaster = ({ ...props }: ToasterProps) => {
  const [theme, setTheme] = React.useState(documentTheme)

  React.useEffect(() => {
    const observer = new MutationObserver(() => setTheme(documentTheme()))
    observer.observe(document.documentElement, { attributes: true, attributeFilter: ["data-theme"] })
    return () => observer.disconnect()
  }, [])

  return (
    <Sonner
      theme={theme}
      className="toaster group"
      icons={{
        success: <CircleCheckIcon className="size-4" />,
        info: <InfoIcon className="size-4" />,
        warning: <TriangleAlertIcon className="size-4" />,
        error: <OctagonXIcon className="size-4" />,
        loading: <Loader2Icon className="size-4 animate-spin" />,
      }}
      style={
        {
          "--normal-bg": "var(--popover)",
          "--normal-text": "var(--popover-foreground)",
          "--normal-border": "var(--border)",
          "--border-radius": "var(--radius)",
          // app: rich colors from the status tokens (a soft tint, a light edge, the darker soft text), as Badge draws them.
          "--success-bg": "color-mix(in srgb, var(--success) 10%, var(--popover))",
          "--success-border": "color-mix(in srgb, var(--success) 25%, var(--popover))",
          "--success-text": "var(--success-soft-foreground)",
          "--error-bg": "color-mix(in srgb, var(--destructive) 10%, var(--popover))",
          "--error-border": "color-mix(in srgb, var(--destructive) 25%, var(--popover))",
          "--error-text": "var(--destructive-soft-foreground)",
          "--warning-bg": "color-mix(in srgb, var(--warning) 10%, var(--popover))",
          "--warning-border": "color-mix(in srgb, var(--warning) 25%, var(--popover))",
          "--warning-text": "var(--warning-soft-foreground)",
          "--info-bg": "color-mix(in srgb, var(--primary) 10%, var(--popover))",
          "--info-border": "color-mix(in srgb, var(--primary) 25%, var(--popover))",
          "--info-text": "var(--primary)",
        } as React.CSSProperties
      }
      {...props}
    />
  )
}

export { Toaster }
