# React conversion — current inventory & target stack

**Date:** 2026-10-31  
**Scope:** What the Laravel backend owns today, what the current frontend owns/uses, and what replaces that UI when moving to React (backend stays Laravel).

---

## 1. Backend (keep as-is)

### Stack
- Laravel 12 · PHP ^8.2
- MySQL / DB
- Redis (predis) · queues
- Fortify (`app/Core/Auth`)
- DomPDF · Maatwebsite Excel
- Twilio
- Laravel Reverb
- S3 (Flysystem)
- Pest

### Responsibilities
- Domain business rules — Actions, DTOs, Services, Repositories
- Auth / RBAC — Fortify + `UserRole` enum + Policies + panel middleware
- Clinical encryption · therapist tenant scoping
- Events / Listeners · Jobs · Mail · PDF / Excel exports
- Webhooks · file/export downloads · narrow JSON endpoints
- Models — `fillable`, casts, relations, scopes only
- Observability — `UncaughtExceptionReporter` → `system_errors`

**Rule of thumb:** survives a UI rewrite → stays on Laravel Domain.

---

## 2. Frontend (current — to replace)

### Stack in use
| Tech | Role |
|------|------|
| **Filament v4** | Panel shells (Admin / Physio / Patient / Public), nav, theme, page registration |
| **Livewire 3** | Interactive pages + heavy islands (validate → Action) |
| **Blade** | Markup, auth views, public site |
| **Alpine.js** | Modal open/close (Pattern A), client chrome only |
| **Tailwind CSS 4** | Styling |
| **Vite 7** | Asset build |
| **Chart.js 4.4.1** | Charts |
| **FullCalendar 6** | Appointments calendar |
| **SurveyJS** | Clinical forms |
| **Axios** | HTTP islands / JSON fetches |
| **laralcn** | Sidebar shells |

### Not used
- React · Vue · Volt · Flux · Filament Resources / Widgets · Spatie Permission / Shield

### Responsibilities
- Panel UX — Filament Pages (thin): validate → DTO → Action; authorize; notify
- Heavy interactive slices — Livewire components
- Markup + Pattern A modals — Blade + Alpine (open/close only)
- Tables, filters, calendars, charts, clinical UI (SurveyJS, pain-map)
- Auth UI (`resources/views/auth/*` + login CSS)
- Public marketing / site — Blade + HTTP controllers

**Rule of thumb:** dies with the Blade / panel UI → presentation (moves to React).

---

## 3. Target frontend after React move

React alone is **not** enough. Replace Filament / Livewire / Blade panels / Alpine chrome with:

| Need | Tech |
|------|------|
| UI framework | **React** |
| Routing | **React Router** (or TanStack Router) |
| Data / API | **Axios** or fetch + **TanStack Query** |
| Forms / validation | **React Hook Form** + **Zod** (or similar) |
| Styling | **Tailwind CSS** (keep) |
| Charts | **Chart.js** (e.g. `react-chartjs-2`) |
| Calendar | **FullCalendar** React package |
| Clinical forms | **SurveyJS** React |
| Build | **Vite** |
| Auth vs Laravel | Session cookies/CSRF + Sanctum **or** token API |
| Realtime (if Reverb kept) | Laravel Echo + compatible WS client |

### What goes away from the UI layer
- Filament · Livewire · Blade panel pages · Alpine (for panel chrome) · Pattern A Blade modals

### What stays on Laravel
- Domain, Actions, Policies, jobs, PDF/Excel, Twilio, encryption, etc.
- Plus: expose **JSON APIs** (or choose Inertia hybrid later) so the React app can call the same backend.

### Short answer
**React + router + data layer + Tailwind + Chart.js + FullCalendar + SurveyJS + Vite** — not React alone.
