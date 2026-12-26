#!/usr/bin/env bash
# UI debt counters for the React frontend.
#
# Prints one count per line: "name number". UiDebtGuardTest computes the same
# counts in PHP and fails if any count goes up. Keep the two in step.
#
# css_lines          newline count under public/css/filament/ (same as wc -l)
# tm                 tm-* tokens in resources/js/spa React/TS source (not CSS)
# fi                 fi-* tokens in that source plus the host documents resources/js/documents/*.html
# laralcn            laralcn-* tokens in that source
# page_prefixes      page-only class prefixes in resources/js/spa/pages
# filament_imports   @import lines in resources/js/spa/styles/*.css
#                    that point at public/css/filament
#
# Page prefixes are the ones in page_re below.
# A token inside a URL (/admin-dashboard/…) is not a class. Tailwind spacing
# (pt-4, pt-px) is not the patient pt- prefix.
#
# React-only frontend counters, all held at 0 so nothing comes back:
# BladeFreeGuardTest and TranslationSourceGuardTest compare them with
# tests/Unit/Architecture/react-only-ceilings.php, computed the same way in
# tests/Support/ReactOnlyDebt.php.
#
# blade_views        *.blade.php files under resources/views
# view_calls         view(), response()->view(), View::make|composer|share|first(),
#                    Route::view(), loadView() in app/ and routes/ (*.php) and bootstrap/*.php
# site_css_lines     newline count of *.css under public/css/ and resources/css/
# dompdf_refs        dompdf (any case) and Pdf:: in app/, config/, routes/ and
#                    tests/ (*.php, except tests/Unit/Architecture and
#                    tests/Support/ReactOnlyDebt.php) plus composer.json
# hardcoded_strings  JSX text with a letter, and literal placeholder|title|
#                    aria-label|alt|label|description="…" props, in resources/js/**/*.tsx
# hardcoded_props    copy hardcoded_strings can't see, in resources/js/spa/**/*.tsx
#                    (see tests/Support/ReactOnlyDebt.php); held at a ceiling, not 0
#
# Requires GNU grep (grep -P).

set -euo pipefail
export LC_ALL=C

cd "$(dirname "$0")/.."

code_includes=(--include='*.tsx' --include='*.ts' --include='*.jsx' --include='*.js')

# Production parity copies, to be removed when the pages move to the kit.
# Same list as UI_DEBT_PARITY_EXEMPT_FILES in UiDebtGuardTest.
parity_exempt=(
    resources/js/spa/pages/patient/BookAppointmentPage.tsx
    resources/js/spa/pages/patient/HomePage.tsx
    resources/js/spa/pages/patient/PatientTrail.test.tsx
    resources/js/spa/pages/patient/components/CaseExercisesModal.tsx
    resources/js/spa/pages/shared/NotificationsPage.tsx
    resources/js/spa/components/common/SettingsCard.tsx
    resources/js/spa/components/common/booking-settings/classes.ts
    resources/js/spa/pages/physio/DashboardPage.tsx
    resources/js/spa/pages/physio/patients/case/session/ExerciseDetailsModal.tsx
    resources/js/spa/pages/admin/LeadForm.tsx
    resources/js/spa/pages/admin/LeadImport.tsx
    resources/js/spa/pages/physio/AppointmentsPage.tsx
    resources/js/spa/pages/physio/patients/PatientProfilePage.tsx
    resources/js/spa/pages/patient/CaseDetailPage.tsx
    resources/js/spa/pages/admin/whatsapp-messages/Filters.tsx
)

# grep -H output ("path:match") without the lines from the parity files above.
without_parity() {
    grep -v -F -f <(printf '%s:\n' "${parity_exempt[@]}") || true
}

count_grep() {
    local pattern="$1"
    local path="$2"
    shift 2
    local out
    out=$({ grep -R -H -a -o -E "$@" -e "$pattern" "$path" || true; } | without_parity)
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
fi_documents=$(count_grep '\bfi-[A-Za-z0-9_-]+' resources/js/documents --include='*.html')
fi=$((fi_code + fi_documents))
laralcn=$(count_grep '\blaralcn-[A-Za-z0-9_-]+' resources/js/spa "${code_includes[@]}")

# Longest prefix first. Same list as UiDebtGuardTest::pagePrefixPattern().
page_re='(?<![A-Za-z0-9_/])(?:exercises|analytics|therapist|patients|assigned|template|exercise|physio|system|error|login|notif|plans|admin|appt|plan|strg|stg|pcd|pac|tlb|leg|si|mh|ba|td|pt|pp|cd|cl)-[A-Za-z0-9_-]+'
page_out=$({ grep -R -H -a -o -P "${code_includes[@]}" -e "$page_re" resources/js/spa/pages || true; } | without_parity | sed -E 's/^[^:]*://')
if [[ -z "$page_out" ]]; then
    page_prefixes=0
else
    page_prefixes=$(printf '%s\n' "$page_out" | { grep -v -E '^pt-([0-9]+(\.[0-9]+)?|px)$' || true; } | wc -l | tr -d ' ')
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

# Whole-file PCRE match count (grep -z reads each file as one record, so \s spans lines).
count_matches_z() {
    local pattern="$1"
    shift
    if [[ $# -eq 0 ]]; then
        echo 0
        return
    fi
    grep -h -a -o -z -P -e "$pattern" -- "$@" | tr -cd '\0' | wc -c | tr -d ' ' || true
}

# Same patterns as tests/Support/ReactOnlyDebt.php.
view_call_re='(?<!function )(?<![\w$>:|])view\(|response\(\)\s*->view\(|View::(?:make|composer|share|first)\(|Route::view\(|loadView\('
dompdf_re='(?i:dompdf)|\bPdf::'
jsx_text_re='(?<![=\-])>(?!\s*(?:[|:?,]|&(?!#?\w+;)|extends\b))([^<>{}();=]*[A-Za-z][^<>{}();=]*)</?[A-Za-z]'
literal_prop_re='\b(?:placeholder|title|aria-label|alt|label|description)="[^"]*[A-Za-z][^"]*"'
copy_attr_re='\b(?:subtitle|hint|meta|message|caption|heading|tooltip|delta|[a-z][A-Za-z]*(?:Label|Title|Text|Message|Hint))="(?=[^"\n]*[A-Za-z])(?=[^"\n]*[A-Z ])[^"\n]*"'
copy_expr_re="\b(?:placeholder|title|aria-label|alt|label|description|subtitle|hint|meta|message|caption|heading|tooltip|delta|[a-z][A-Za-z]*(?:Label|Title|Text|Message|Hint))=\{[^{}\n]*?'(?=[^'{}\n]*[A-Za-z])(?=[^'{}\n]*[A-Z ])[^'{}\n]*'"
copy_key_re="\b(?:title|body|label|header|description|subtitle|message|placeholder|hint|busyLabel|confirmLabel|cancelLabel|submitLabel)[ \t]*:[ \t]*'(?=[^'\n]*[A-Za-z])(?=[^'\n]*[A-Z ])[^'\n]*'"
client_toast_re="\bclientToast\([ \t]*'(?=[^'\n]*[A-Za-z])(?=[^'\n]*[A-Z ])[^'\n]*'"

# Line-based PCRE match count over the given files with t('…') / tChoice('…') keys blanked.
# Every copy pattern stays on one line, so this matches the PHP whole-file count.
count_copy_props() {
    if [[ $# -eq 0 ]]; then
        echo 0
        return
    fi
    local stripped total=0 n re
    stripped=$(for file in "$@"; do sed -E "s/\b(t|tChoice)\([[:blank:]]*'[^']*'/\1(K/g" -- "$file"; echo; done)
    for re in "$copy_attr_re" "$copy_expr_re" "$copy_key_re" "$client_toast_re"; do
        n=$(printf '%s\n' "$stripped" | { grep -a -o -P -e "$re" || true; } | wc -l | tr -d ' ')
        total=$((total + n))
    done
    echo "$total"
}

blade_views=0
if [[ -d resources/views ]]; then
    blade_views=$(find resources/views -type f -name '*.blade.php' | wc -l | tr -d ' ')
fi

mapfile -d '' view_files < <(
    { find app routes -type f -name '*.php' -print0; find bootstrap -maxdepth 1 -type f -name '*.php' -print0; } 2>/dev/null
)
view_calls=$(count_matches_z "$view_call_re" "${view_files[@]}")

site_css_lines=0
while IFS= read -r -d '' file; do
    site_css_lines=$((site_css_lines + $(wc -l < "$file")))
done < <(find public/css resources/css -type f -name '*.css' -print0 2>/dev/null)

mapfile -d '' dompdf_files < <(
    {
        find app config routes -type f -name '*.php' -print0
        find tests -type f -name '*.php' -not -path 'tests/Unit/Architecture/*' -not -path 'tests/Support/ReactOnlyDebt.php' -print0
        [[ -f composer.json ]] && printf '%s\0' composer.json
    } 2>/dev/null
)
dompdf_refs=$(count_matches_z "$dompdf_re" "${dompdf_files[@]}")

mapfile -d '' tsx_files < <(find resources/js -type f -name '*.tsx' -not -name '*.test.tsx' -print0 2>/dev/null)

# Production parity copies, to be removed when the pages move to the kit.
# Same list as REACT_ONLY_PARITY_EXEMPT_FILES in tests/Support/ReactOnlyDebt.php.
string_exempt=(
    resources/js/spa/pages/physio/settings/RemindersPreview.tsx
)
string_files=()
for file in "${tsx_files[@]}"; do
    skip=0
    for exempt in "${string_exempt[@]}"; do
        [[ "$file" == "$exempt" ]] && skip=1
    done
    [[ $skip -eq 0 ]] && string_files+=("$file")
done
hardcoded_strings=$(( $(count_matches_z "$jsx_text_re" "${string_files[@]}") + $(count_matches_z "$literal_prop_re" "${string_files[@]}") ))

mapfile -d '' spa_tsx_files < <(find resources/js/spa -type f -name '*.tsx' -not -name '*.test.tsx' -print0 2>/dev/null)
hardcoded_props=$(count_copy_props "${spa_tsx_files[@]}")

printf 'css_lines %s\n' "$css_lines"
printf 'tm %s\n' "$tm"
printf 'fi %s\n' "$fi"
printf 'laralcn %s\n' "$laralcn"
printf 'page_prefixes %s\n' "$page_prefixes"
printf 'filament_imports %s\n' "$filament_imports"
printf 'blade_views %s\n' "$blade_views"
printf 'view_calls %s\n' "$view_calls"
printf 'site_css_lines %s\n' "$site_css_lines"
printf 'dompdf_refs %s\n' "$dompdf_refs"
printf 'hardcoded_strings %s\n' "$hardcoded_strings"
printf 'hardcoded_props %s\n' "$hardcoded_props"
