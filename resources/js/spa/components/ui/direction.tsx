import { Direction } from "radix-ui"

/** Radix reading direction for every primitive below it (dir="rtl" flips menus and popovers). */
function DirectionProvider({ dir, children }: { dir: "ltr" | "rtl"; children: React.ReactNode }) {
  return <Direction.Provider dir={dir}>{children}</Direction.Provider>
}

export { DirectionProvider }
