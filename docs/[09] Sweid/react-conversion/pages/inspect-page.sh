#!/usr/bin/env bash
# React migration Phase 0.2 — inspect one Filament page (or Livewire child) from code.
# Usage (from repo root):
#   source "docs/[09] Sweid/react-conversion/pages/inspect-page.sh"
#   inspect_page app/Filament/Physio/Pages/Subscription.php            # view read from $view
#   inspect_page app/Filament/Physio/Livewire/SubscriptionHistoryTable.php   # view read from render()
#   inspect_page <ClassFile> filament.some.view                         # explicit view
# Read-only: only greps files, changes nothing.
inspect_page() {
  local cls="$1" view="$2"
  [ -z "$view" ] && view=$(grep -oE "string \\\$view = '[^']+'" "$cls" | sed "s/.*= '//;s/'//")
  [ -z "$view" ] && view=$(grep -oE "view\(\s*'[^']+'" "$cls" | head -1 | grep -oE "'[^']+'" | tr -d "'")
  [ -z "$view" ] && { echo "No view found in $cls - pass the view name as 2nd argument"; return 1; }
  local files=()
  _walk() {
    local v=$1 d=$2 f
    f="resources/views/$(echo "$v" | tr . /).blade.php"
    [ -f "$f" ] || { f="resources/views/$(echo "$v" | tr . /)/index.blade.php"; [ -f "$f" ] || return; }
    printf '%*s%s\n' $((d*2)) '' "$f"; files+=("$f")
    local c; for c in $(grep -oE "@include(If|When|Unless|First)?\(\s*'[^']+'" "$f" | grep -oE "'[^']+'" | tr -d "'" | sort -u); do _walk "$c" $((d+1)); done
  }
  echo "## 1. Page class: $cls"; grep -nE "slug =|title =|navigation(Group|Label|Icon|Sort)|function (mount|canAccess|getBreadcrumbs|getHeading)|authorize\(|Gate::|->can\(" "$cls"
  echo; echo "## 2. View tree (@include)"; _walk "$view" 0
  [ ${#files[@]} -eq 0 ] && { echo "View file for '$view' not found"; unset -f _walk; return 1; }
  echo; echo "## 3. Livewire children"; grep -hoE "@livewire\(\s*['\\\\A-Za-z.:-]+|<livewire:[a-z.-]+" "${files[@]}" | sort | uniq -c
  echo; echo "## 4. Blade components"; grep -hoE "<x-[a-z0-9.:-]+" "${files[@]}" | sort | uniq -c | sort -rn
  echo; echo "## 5. Interactions (file:line)"; grep -nE "wire:(click|submit|model|change|poll|navigate)|x-on:|@click|@change|@submit|@keydown|x-show|x-if|x-data|\\\$dispatch\(|\\\$wire\.|open-modal|x-trap" "${files[@]}" | sed 's|resources/views/||' | cut -c1-200
  echo; echo "   counts:"; grep -hoE "wire:(click|submit|model|change|poll)|x-on:[a-z-]+|@click|x-show|\\\$dispatch\(|\\\$wire\.[A-Za-z]+" "${files[@]}" | sort | uniq -c | sort -rn
  echo; echo "## 6. CSS / JS loaded by these views"; grep -hoE "(css|js)/[A-Za-z0-9/_.-]+\.(css|js)|@vite\([^)]*\)" "${files[@]}" | sort -u
  echo; echo "## 7. Public methods (user actions + data loaders)"; grep -nE "^\s+public function [a-zA-Z_]+" "$cls" | sed 's/^\s*//'
  echo; echo "## 8. Backend classes used by the page class"; grep -E '^use App.(Domains|Core|Http)' "$cls" | sed 's/^use //;s/;$//'
  unset -f _walk
}
