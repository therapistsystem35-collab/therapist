# Project Structure & Architecture

## Overview

This document defines where files should live, how the system is organized, and how Laravel, Livewire, and Filament work together.

---

## Technology Stack & Responsibilities

### Laravel
- **Role:** Backend framework, routing, middleware, database, authentication
- **Use For:** API endpoints, background jobs, core business logic, data persistence

### Livewire (Volt)
- **Role:** Interactive frontend components with server-side logic
- **Use For:** Public-facing doctor application (patient management, documents, notes)
- **Pattern:** Single-file components using Livewire Volt

### Filament
- **Role:** Admin panel framework
- **Use For:** System administration, tenant management, global configuration
- **Access:** `/admin` route (separate from public app)

---

## Directory Structure

```
therapist-system/
├── app/
│   ├── Actions/              # Reusable action classes
│   │   └── Fortify/          # Authentication actions
│   ├── Filament/             # Filament admin panel
│   │   ├── Resources/        # Admin CRUD resources
│   │   ├── Pages/            # Custom admin pages
│   │   └── Widgets/          # Admin dashboard widgets
│   ├── Http/
│   │   └── Controllers/      # Traditional Laravel controllers (minimal use)
│   ├── Livewire/             # Full Livewire components (if needed)
│   │   └── Actions/          # Livewire-specific actions
│   ├── Models/               # Eloquent models
│   └── Providers/            # Service providers
│       ├── Filament/
│       │   └── AdminPanelProvider.php
│       ├── FortifyServiceProvider.php
│       └── VoltServiceProvider.php
│
├── database/
│   ├── migrations/           # Database schema
│   ├── seeders/              # Database seeders
│   └── factories/            # Model factories
│
├── resources/
│   ├── css/
│   │   ├── app.css           # Main stylesheet
│   │   ├── theme.css         # Theme tokens (CSS variables)
│   │   └── theme_doc.md      # Theme documentation
│   ├── js/
│   │   └── app.js            # Main JavaScript entry
│   └── views/
│       ├── components/       # Blade components
│       │   ├── layouts/      # Layout components
│       │   │   ├── app.blade.php
│       │   │   └── app/
│       │   │       ├── header.blade.php
│       │   │       └── sidebar.blade.php
│       │   └── ui/           # Reusable UI components
│       │       ├── feedback/ # Toast, loader, empty-state
│       │       ├── form/     # Button, field
│       │       ├── layout/   # Card, section, page-header
│       │       └── overlay/  # Modal, confirm
│       ├── livewire/         # Livewire Volt components (public app)
│       │   ├── auth/         # Authentication pages
│       │   └── settings/     # User settings pages
│       └── pages/            # Additional Volt pages (if needed)
│
├── routes/
│   ├── web.php               # Public routes (Laravel + Livewire)
│   ├── settings.php          # Settings routes (Livewire Volt)
│   └── console.php           # Artisan commands
│
└── docs/
    └── bedrock/              # Core documentation
        ├── 01-vision-and-product-scope.md
        └── 02-project-structure-and-architecture.md
```

---

## File Organization Rules

### Models (`app/Models/`)
- One file per model
- Use traits for shared functionality
- Tenant scoping via global scopes or traits
- **Example:** `Patient.php`, `Document.php`, `Note.php`

### Livewire Components (`resources/views/livewire/`)
- **Use Volt (single-file components)** for most cases
- Structure mirrors route structure
- **Example:** `resources/views/livewire/patients/index.blade.php`
- Full Livewire classes only if complex logic needed (`app/Livewire/`)

### Blade Components (`resources/views/components/`)
- **UI Components:** `components/ui/` - Reusable, theme-aware
- **Layout Components:** `components/layouts/` - Page structure
- **Feature Components:** `components/{feature}/` - Domain-specific

### Filament Resources (`app/Filament/Resources/`)
- Auto-discovered from `app/Filament/Resources/`
- One resource per model
- **Example:** `app/Filament/Resources/UserResource.php`

---

## Application Flow

### Public Application (Doctor App)

```
User Request
    ↓
routes/web.php (Laravel routing)
    ↓
Livewire Volt Component (resources/views/livewire/)
    ↓
Uses UI Components (resources/views/components/ui/)
    ↓
Uses Layout (resources/views/components/layouts/app/)
    ↓
Theme Tokens (resources/css/theme.css)
    ↓
Response (HTML + Livewire)
```

**Example Flow:**
1. User visits `/dashboard`
2. Route defined in `routes/web.php` → `view('dashboard')`
3. Dashboard view uses `<x-layouts.app>` component
4. Layout includes sidebar, header, and main content area
5. Content uses Livewire Volt components for interactivity
6. Components use UI components (`<x-ui.form.button>`, `<x-ui.layout.card>`)
7. All styling via theme tokens (no hardcoded colors)

### Admin Panel (Filament)

```
Admin Request (/admin/*)
    ↓
Filament Panel Provider (app/Providers/Filament/AdminPanelProvider.php)
    ↓
Auto-discovers Resources (app/Filament/Resources/)
    ↓
Filament UI (separate from public theme)
    ↓
Response (Filament-styled admin interface)
```

**Key Points:**
- Filament has its own theme system
- Only align brand colors, don't deeply unify
- Admin panel is separate from public app

---

## When to Use What

### Use Laravel Controllers When:
- Simple, non-interactive pages
- API endpoints
- File downloads/uploads
- Background job triggers

### Use Livewire Volt When:
- ✅ **Default choice** for public app pages
- Interactive forms
- Real-time updates
- Patient management pages
- Document management
- Any page needing server-side interactivity

### Use Full Livewire Classes When:
- Complex component logic
- Shared component state
- Advanced lifecycle hooks
- Reusable across multiple pages

### Use Filament When:
- Admin-only functionality
- System configuration
- Tenant management
- User management (admin side)
- Global settings

### Use Blade Components When:
- Reusable UI elements
- Layout structure
- Static or simple dynamic content
- Theme-aware visual elements

---

## Routing Strategy

### Public Routes (`routes/web.php`)
```php
// Simple views
Route::view('dashboard', 'dashboard')->middleware(['auth']);

// Livewire Volt routes
Volt::route('patients', 'patients.index')->name('patients.index');
Volt::route('patients/{patient}', 'patients.show')->name('patients.show');
```

### Settings Routes (`routes/settings.php`)
```php
// All user settings pages
Volt::route('settings/profile', 'settings.profile');
Volt::route('settings/password', 'settings.password');
```

### Filament Routes
- Auto-registered via `AdminPanelProvider`
- All under `/admin` path
- Auto-discovery of Resources, Pages, Widgets

---

## Data Flow Patterns

### Creating a Patient (Example)

```
1. User clicks "Add Patient" button
   ↓
2. Livewire Volt component (patients/create.blade.php)
   ↓
3. Form submission triggers Livewire action
   ↓
4. Validation & business logic
   ↓
5. Create Patient model (tenant-scoped)
   ↓
6. Dispatch Livewire event
   ↓
7. Show success toast (via UI component)
   ↓
8. Redirect to patient list
```

### Tenant Isolation

- Every model must be tenant-scoped
- Use global scopes or traits
- Filter at query level, not application level
- Example: `Patient::where('tenant_id', auth()->user()->tenant_id)`

---

## Component Hierarchy

```
Layout (app.blade.php)
  ├── Sidebar (app/sidebar.blade.php)
  ├── Header (app/header.blade.php)
  └── Main Content
      ├── Page Header (ui/layout/page-header.blade.php)
      ├── Section (ui/layout/section.blade.php)
      │   └── Card (ui/layout/card.blade.php)
      │       ├── Form Field (ui/form/field.blade.php)
      │       ├── Button (ui/form/button.blade.php)
      │       └── Modal (ui/overlay/modal.blade.php)
      └── Toast (ui/feedback/toast.blade.php) [global]
```

---

## Key Principles

1. **Separation of Concerns**
   - Public app = Livewire Volt
   - Admin panel = Filament
   - Shared = Models, Actions, Services

2. **Theme Consistency**
   - Public app uses `theme.css` tokens
   - Components consume tokens, never hardcoded values
   - Filament uses its own theme (align colors only)

3. **Tenant-First**
   - All data queries must be tenant-scoped
   - Models enforce tenant isolation
   - No cross-tenant data access

4. **Component Reusability**
   - UI components in `components/ui/` are theme-aware
   - Use them everywhere in public app
   - Don't duplicate component logic

5. **File Location Rules**
   - Volt components: `resources/views/livewire/`
   - Blade components: `resources/views/components/`
   - Filament: `app/Filament/`
   - Models: `app/Models/`
   - Actions: `app/Actions/`

---

## Quick Reference

| What | Where | Technology |
|------|-------|------------|
| Patient list page | `resources/views/livewire/patients/index.blade.php` | Livewire Volt |
| Patient model | `app/Models/Patient.php` | Laravel Eloquent |
| Button component | `resources/views/components/ui/form/button.blade.php` | Blade Component |
| Admin user management | `app/Filament/Resources/UserResource.php` | Filament |
| Theme tokens | `resources/css/theme.css` | CSS Variables |
| Public routes | `routes/web.php` | Laravel |
| Settings routes | `routes/settings.php` | Livewire Volt |
| Admin routes | Auto-discovered | Filament |

---

## Summary

- **Public App:** Livewire Volt components in `resources/views/livewire/`
- **Admin Panel:** Filament resources in `app/Filament/Resources/`
- **UI Components:** Reusable Blade components in `resources/views/components/ui/`
- **Theme:** CSS variables in `resources/css/theme.css`
- **Models:** Tenant-scoped Eloquent models in `app/Models/`
- **Routing:** Laravel routes for public, Filament auto-discovery for admin

**Remember:** Keep public app and admin panel separate. They share models and business logic, but have different UIs and routing systems.
