# Theme Documentation

## Design Philosophy

Since this is a medical / therapist system, your theme must communicate:

**calm • trust • clarity • stability**

### ❌ Avoid

- Neon colors
- Heavy gradients
- Over-rounded elements
- Strong shadows

---

## Theme Decisions Checklist

These decisions should be made once and documented clearly.

### 1. Brand Colors (MAX 2)

**Example:**
- **Primary** → calm green or blue
- **Secondary** → neutral accent

**Rule:** No more than 2 brand colors

---

### 2. Semantic Colors (Mandatory)

These are NOT design choices, they are UX rules:

| Token    | Meaning              |
|----------|----------------------|
| `success`| saved, approved      |
| `warning`| attention            |
| `danger` | delete, error        |
| `info`   | neutral feedback     |

---

### 3. Surfaces

**Decide:**
- Page background
- Card background
- Border color

**Note:** Panels live and die by surface clarity.

---

### 4. Typography (Simple!)

**Choose ONE font:**
- Inter
- Source Sans
- IBM Plex Sans

**Decide:**
- Base font size (usually 14–16px)
- Line-height (relaxed)

---

### 5. Radius System (Keep it Boring)

For doctor apps:

- **small** → inputs
- **medium** → cards
- **large** → modals

**Rule:** No circles. No pills everywhere.

---

### 6. Shadow System (Minimal)

- Small shadow for cards
- No shadow stacking
- No glow effects

---

## What NOT to Put in Your Theme ❌

Do NOT put:

- Component styles
- Layout rules
- Flex/grid decisions
- Spacing utilities per component

**Those belong in components, not theme.**

---

## How Components Should Consume the Theme

### Example: Button Component

```blade
<button
  class="bg-primary text-white rounded-md px-4 py-2
         hover:bg-primary/90
         disabled:opacity-50"
>
  {{ $slot }}
</button>
```

### 📌 Notice:

- ✅ No hex colors
- ✅ No magic values
- ✅ All from theme tokens

---

## Filament Theme — IMPORTANT NOTE

Filament has its own theme system.

**👉 DO NOT try to unify public theme + Filament deeply.**

### Best Practice:

- Keep colors similar
- Let Filament handle admin styling
- Align only brand colors

---

## Final Mental Model

Lock this understanding:

| File/System        | Purpose                    |
|--------------------|----------------------------|
| `theme.css`        | Design decisions           |
| `tailwind.config`  | Mapping                    |
| UI components      | Usage                      |
| Livewire           | Behavior                   |
| Filament           | Admin UI                   |

---

## Summary

The theme system is the foundation of visual consistency. It defines design tokens that components consume, ensuring a cohesive, professional appearance that communicates trust and clarity—essential for a medical application.
