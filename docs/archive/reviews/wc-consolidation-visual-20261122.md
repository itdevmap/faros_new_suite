> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Visual verification — Ringkasan konsolidasi

Primary reference: `docs/ui-reference/faros_working_capital_ringkasan_konsolidasi.png`, 1672×941. All 13 PNG references in `docs/ui-reference` were inspected in a diagnostic contact sheet; existing master Green Premium, WC image06 and weekly-budget images08/09 informed consistency. Existing sidebar, logo, lighthouse, skyline, font stack, source picker and profile remain in place. No new image asset or theme replaces the interface.

## Evidence

- Required full desktop browser screenshot: [faros_ringkasan_konsolidasi_actual.png](../../ui-reference/verification/faros_ringkasan_konsolidasi_actual.png), 1672×941, real authenticated existing account, local retained Testing evidence.
- Reference has no sidebar/topbar. A separate 1940×997 capture preserves them and provides an unscaled workspace crop at (268,56), [content aligned to 1672×941](../../ui-reference/verification/faros_ringkasan_konsolidasi_content_aligned.png). No data or image pixels are fabricated; original wide captures remain in task evidence.
- Responsive originals: `docs/evidence/wc-consolidation/2026-11-22/browser/verified-{1672,1280,1024,390}.png`, mobile lower sections, latest desktop/reference captures and rectangle JSON. Browser cases: `browser/checks.json`.
- Native company/account/date/currency controls, company detail expansion, partial navigation/return, all eight related tabs and unauthorized company response were exercised. Six automated captures have no page-level overflow; desktop/mobile were visually inspected. Large financial tables scroll inside their own regions.

## Composition against reference

The aligned content has KPI y=99, height106; tabs y=220, height48; filters y=277, height39; scope y=325, height36; main panels y=372. These closely follow the reference's KPI y≈99/106, tabs y≈220/49, filters y≈279/38, scope y≈327/35, panels y≈373. Reference coordinates are approximate visual measurements; actual rectangles are browser measurements.

Aligned left panel x20/width1024.09; right x1056.09/width598.91. Composition height242; insight height301.38 after the final table typography adjustment. Left/right panel bottom alignment is retained. Four horizontal mint cards, green active Ringkasan tab, horizontal filters, company table/total, lower incomplete queue, right donut/legend and insight/Top3 reproduce the approved hierarchy. Numeric columns remain readable and mask account numbers. Final table typography/padding was adjusted after the 27 functional checks; latest desktop/reference captures record this presentation-only refinement.

## Honest differences and remaining limits

Actual configuration has 3 authorized active companies / 2 accounts and sparse statement coverage, so the reference's 13-company/60-account fictional figures, nine visible company rows, numerous segments, complete balances/reserve and optimistic insights are not copied. The shorter actual table leaves a deliberate blank area while keeping incomplete-account panel at the lower edge. There is one known bank subtotal and no approved reserve; unknown values and longer truthful completeness messages differ from the reference. Percent contribution is explicitly to the available subtotal.

The existing shell/font/icon/skyline system is retained, so exact raster identity with an illustrative image is neither claimed nor possible. The required full 1672×941 screenshot includes the existing sidebar/topbar; the additional aligned content crop is the fair comparison. No invented pixel-similarity percentage. Windows native image cropping replaced unavailable Pillow; Chrome executed the JS modules directly (standalone Node is not installed).

Initial browser verification exposed a detail-anchor fragment navigation interacting with the shared navigation flow. The local handler now prevents fragment navigation and opens/scrolls/focuses the details directly; shared navigation code was not changed. Initial `checks-failed.json` remains; final 27 checks passed.
