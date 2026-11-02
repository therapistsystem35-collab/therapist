#!/usr/bin/env bash
# UI debt counters for the React migration (docs/[09] Sweid/react-conversion/7-real-react-ui-plan.md).
#
# Prints one count per line: "name number". UiDebtGuardTest computes the same
# counts in PHP and fails if any count goes up. Keep the two in step.
#
# css_lines          newline count under public/css/filament/ (same as wc -l)
# tm                 tm-* tokens in resources/js/spa React/TS source (not CSS)
# fi                 fi-* tokens in that source plus resources/views/spa*.blade.php
# laralcn            laralcn-* tokens in that source
# page_prefixes      page-only class prefixes in resources/js/spa/pages
# filament_imports   @import lines in resources/js/spa/styles/*.css
#                    that point at public/css/filament
#
# Page prefixes are the ones named in that plan (section 0.2 and section 6).
# A token inside a URL (/admin-dashboard/…) is not a class. Tailwind spacing
# (pt-4, pt-px) is not the patient pt- prefix.
#
# Requires GNU grep (grep -P).

set -euo pipefail
export LC_ALL=C

cd "$(dirname "$0")/.."

code_includes=(--include='*.tsx' --include='*.ts' --include='*.jsx' --include='*.js')

count_grep() {
    local pattern="$1"
    local path="$2"
    shift 2
    local out
    out=$(grep -R -h -a -o -E "$@" -e "$pattern" "$path" || true)
    if [[ -z "$out" ]]; then
        echo 0
        return
    fi
    printf '%s\n' "$out" | wc -l | tr -d ' '
}

css_lines=0
if [[ -d public/css/filament ]]; then
    while IFS= read -r -d '' file; do
        css_lines=$((css_lines + $(wc -l < "$file")))
    done < <(find public/css/filament -type f -print0)
fi

tm=$(count_grep '\btm-[A-Za-z0-9_-]+' resources/js/spa "${code_includes[@]}")
fi_code=$(count_grep '\bfi-[A-Za-z0-9_-]+' resources/js/spa "${code_includes[@]}")
fi_blade_out=$(grep -h -a -o -E -e '\bfi-[A-Za-z0-9_-]+' resources/views/spa*.blade.php || true)
if [[ -z "$fi_blade_out" ]]; then
    fi_blade=0
else
    fi_blade=$(printf '%s\n' "$fi_blade_out" | wc -l | tr -d ' ')
fi
fi=$((fi_code + fi_blade))
laralcn=$(count_grep '\blaralcn-[A-Za-z0-9_-]+' resources/js/spa "${code_includes[@]}")

# Longest prefix first. Same list as UiDebtGuardTest::pagePrefixPattern().
page_re='(?<![A-Za-z0-9_/])(?:exercises|analytics|therapist|patients|assigned|template|exercise|physio|system|error|login|notif|plans|admin|appt|plan|strg|stg|pcd|pac|tlb|leg|si|mh|ba|td|pt|pp|cd|cl)-[A-Za-z0-9_-]+'
page_out=$(grep -R -h -a -o -P "${code_includes[@]}" -e "$page_re" resources/js/spa/pages || true)
if [[ -z "$page_out" ]]; then
    page_prefixes=0
else
    page_prefixes=$(printf '%s\n' "$page_out" | grep -v -E '^pt-([0-9]+(\.[0-9]+)?|px)$' | wc -l | tr -d ' ')
fi

filament_imports=0
for file in resources/js/spa/styles/*.css; do
    [[ -f "$file" ]] || continue
    while IFS= read -r line || [[ -n "$line" ]]; do
        if [[ "$line" == *@import* && "$line" == *public/css/filament* ]]; then
            filament_imports=$((filament_imports + 1))
        fi
    done < "$file"
done

printf 'css_lines %s\n' "$css_lines"
printf 'tm %s\n' "$tm"
printf 'fi %s\n' "$fi"
printf 'laralcn %s\n' "$laralcn"
printf 'page_prefixes %s\n' "$page_prefixes"
printf 'filament_imports %s\n' "$filament_imports"
