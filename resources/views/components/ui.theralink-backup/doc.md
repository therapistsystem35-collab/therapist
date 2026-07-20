# UI Components Documentation

This document provides an overview of reusable UI components in the system.

---

## 📢 Feedback Components

### `feedback/toast.blade.php`

**Purpose:** Shows success / error messages

**Features:**
- Triggered by Livewire browser events
- Alpine-powered
- Global (included once in layout)

---

### `feedback/loader.blade.php`

**Purpose:** Spinner only

**Features:**
- No logic
- Used with `wire:loading`

---

### `feedback/empty-state.blade.php`

**Purpose:** Displays empty state messages

**Props:**
- `title` (required)
- `description` (required)
- `icon` (optional)
- `action` (optional)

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
