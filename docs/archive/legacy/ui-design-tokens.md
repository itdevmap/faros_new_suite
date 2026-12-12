> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# FAROS Light Green Theme — Canonical UI/UX Standard

**Authority:** user-approved direction requested 2026-11-16; Phase 0 visual verification still pending. Odoo-inspired workflow, not a literal copy.

## Palette (reuse CSS custom properties)
| Token | Hex | Use |
|---|---|---|
| `--color-bg` | `#f1faf4` | Main workspace, light mint background |
| `--color-surface` | `#ffffff` | Tables, panels, dialogs |
| `--color-sidebar` | `#164b3b` | Forest-green navigation |
| `--color-primary` | `#158454` | Active tab, primary CTA, focus/highlight |
| `--color-primary-soft` | `#e8f7ef` | Selected rows and gentle surfaces |
| `--color-border` | `#d5e9df` | Lines |
| `--color-text` | `#17372d` | Body text |
| `--color-muted` | `#5d776c` | Secondary labels |
| `--color-success` | `#12814e` | Validated/Approved |
| `--color-warning` | `#a36a17` | Missing review/action |
| `--color-error` | `#c54652` | Rejected/invalid/critical variance |

## Consistency & interaction rules
- Apply mint background consistently to all modules and routes; Bank/AR/AP/OCR cannot revert to blue defaults.
- Use contrast and labels as well as color for important financial statuses. Business status and approval status must remain separate.
- One module = one navigation item, multiple closely related tasks = tabs.
- Long-running operations require visible spinner, pending/error/success, progress and retry where appropriate; actual asynchronous processing must expose truthful statuses.
- UI must remain keyboard navigable; focus ring `#158454`; responsive tables scroll horizontally where necessary; use server-side paging for large datasets.
- Chart colors may use shades of green and a secondary neutral; warn/negative values must remain distinguishable by text and icons.
- New image references: `assets/ui/08-working-capital-weekly-budget-light-green.png` and `09-working-capital-budget-detail-light-green.png`.

## Codex acceptance checklist
- Screenshot every module with green theme and compare to canonical images.
- No legacy blue-only sidebar, active tabs, or primary buttons.
- State colors consistent; no visual claim of data validity when evidence missing.
- Demo is not proof of Laravel, real SAP, OCR, email or MySQL implementation.
