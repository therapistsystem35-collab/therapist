import { describe, expect, it } from "vitest";
import { setActiveNumerals } from "@/lib/i18n/t";
import { blockDate } from "./logic";

describe("blockDate", () => {
    it("keeps the English read", () => {
        expect(blockDate("2026-11-04", "en")).toBe("Wed 4 Nov 2026");
    });

    it("prints the calendar month names with Latin digits in Arabic", () => {
        setActiveNumerals("latn");
        const text = blockDate("2026-11-04", "ar");
        expect(text).toContain("نوفمبر");
        expect(text).toContain("4");
        expect(text).toContain("2026");
        expect(text).not.toContain("تشرين");
    });
});
