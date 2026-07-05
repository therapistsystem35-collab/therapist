# Physio panel buttons (reference)

**Source pages:** patient case detail, session detail  
**CSS:** `public/css/filament/Physio/Patient/patientCaseDetail.css`

---

## Text buttons — `pcd-btn`

Base: inline-flex, 12–13px, weight 500, 8px radius, 7×16px padding, 0.15s hover.

| Class | Use |
|-------|-----|
| `pcd-btn--primary` | Main save/submit (`#185fa5` fill, white text) |
| `pcd-btn--primary-sm` | Compact primary (inline rows) |
| `pcd-btn--secondary` + tint | Header/section actions — tinted fill + border |
| `pcd-btn--secondary-blue` | Edit actions (`#207fbf`) |
| `pcd-btn--secondary-red` | Delete actions |
| `pcd-btn--secondary-amber` | Close/archive |
| `pcd-btn--secondary-green` | Reopen/restore |
| `pcd-btn--secondary-sky` | Export/download |
| `pcd-btn--ghost` | Cancel / low emphasis |
| `pcd-btn--danger-solid` | Destructive confirm |
| `pcd-btn--compact` | Tighter padding in table rows |

**Header / section pattern:** stack `pcd-btn--section-edit` on top of a variant.  
**Mobile:** `w-full! md:w-auto!` + `min-h-[44px]` in header actions.

**Markup:**
```html
<button type="button" class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit w-full! md:w-auto!">
  <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
  <span class="pcd-btn__label">Edit Case</span>
</button>
```

Icons are inline SVG via `<x-physio.icon>` — never webfont icons.

---

## Icon-only buttons — `pcd-icon-btn`

32×32px square, 8px radius, bordered. Used in tables.

| Class | Color |
|-------|-------|
| `pcd-icon-btn--edit` | Physio blue |
| `pcd-icon-btn--danger` | Red |
| `pcd-icon-btn--download` | Physio blue |

---

## Modals (exception)

Popup forms/confirms use **`tm-btn`** from `form-modal.css` (`tm-btn--primary`, `tm-btn--cancel`, `tm-btn--danger`) — not `pcd-btn`.

---

## Quick pick

- Page header action → `pcd-btn--secondary-*` + `--section-edit` + icon + `pcd-btn__label`
- Form save → `pcd-btn--primary`
- Cancel → `pcd-btn--ghost`
- Table row action → `pcd-icon-btn--edit` / `--danger`
- Modal footer → `tm-btn`
