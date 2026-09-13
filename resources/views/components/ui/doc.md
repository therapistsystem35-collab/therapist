# UI Components Documentation

This document provides an overview of reusable UI components in the system.

---

## Feedback / empty

### `ui/empty-state.blade.php`

**Purpose:** Canonical empty state for lists, tables, charts, and section panels.

**Props:**
- `title` (required)
- `description` (optional)
- `icon` (optional) — Heroicon short name (`inbox` → `heroicon-o-inbox`)
- `size` (optional) — `default` | `compact`

**Slots:**
- `icon` — custom icon markup (overrides `icon` prop)
- `actions` — optional CTA buttons (`wire:click` / Alpine)

**CSS:** [`public/css/filament/shared/empty-state.css`](../../../public/css/filament/shared/empty-state.css) (registered on Admin / Physio / Patient panel styles)

**Usage:**

```blade
<x-ui.empty-state
    title="Nothing here yet"
    description="Records will appear here once created."
    icon="inbox"
>
    <x-slot:actions>
        <button type="button" class="pcd-btn pcd-btn--primary" wire:click="create">Add first</button>
    </x-slot:actions>
</x-ui.empty-state>
```

True empty vs no-results: pass different `title` / `description` (and omit CTA when filters are active).

**Out of scope:** combobox “no matches”, field-level empty copy, JS-injected empties.

---

## 🏗️ Layout Components

### `ui/breadcrumb.blade.php`

**Purpose:** Panel-aligned breadcrumb trail for physio/admin flow pages

**Props:**
- `items` (required) — list of `['label' => string, 'url' => ?string]`; last segment uses `url: null` for the current page
- `truncate` (optional, default `false`) — mobile truncation via `tl-breadcrumb__list--truncate`

**Usage:**

```blade
<x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />
```

**Styling:** [`public/css/filament/shared/breadcrumb.css`](public/css/filament/shared/breadcrumb.css) — matches Filament `.fi-breadcrumbs` (primary links, muted current segment).

---

### `layout/page-header.blade.php`

**Purpose:** Page header component

**Props:**
- `title` (required)
- `subtitle` (optional)
- `actions` (optional)

**Usage:** Used at top of every public page.

---

### `layout/card.blade.php`

**Purpose:** Visual container

**Features:**
- Slot-based
- Used everywhere

---

### `layout/section.blade.php`

**Purpose:** Provides consistent spacing

**Features:**
- Optional title
- Consistent spacing across sections

---

## 📝 Form Components

### `form/button.blade.php`

**Purpose:** Standardized button component

**Props:**
- `variant` - Options: `primary`, `secondary`, `danger`
- `loading` - Boolean
- `disabled` - Boolean

**Note:** This prevents button chaos later.

---

### `form/field.blade.php`

**Purpose:** Form field wrapper for consistency

**Wraps:**
- Label
- Input slot
- Error messages
- Help text

**Note:** This is huge for form consistency.

---

## 🪟 Overlay Components

### `overlay/modal.blade.php`

**Purpose:** Reusable modal component

**Features:**
- Alpine open/close functionality
- Slot-based content
- Fully reusable

---

### `overlay/confirm.blade.php`

**Purpose:** Confirmation dialog

**Features:**
- Built on top of modal component
- Emits confirm / cancel events

---

## Component Organization

Components are organized by category:
- **Feedback:** User notifications and loading states
- **Layout:** Structural components for page organization
- **Form:** Input and interaction components
- **Overlay:** Modal dialogs and confirmations
