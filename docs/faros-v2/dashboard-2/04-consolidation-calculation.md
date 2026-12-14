# Calculation contract

Cut-off defaults to the latest available approved statement closing date in the authorized active-account scope; otherwise today's Jakarta date with unavailable amounts. User can choose another date. All account monetary calculations use existing Decimal strings (four decimal places). Native currencies have separate groups; there is no assumed FX conversion. Floating ratios are used only to draw charts, never to calculate money.

Verified bank = closing on the exact requested cut-off with canonical source checks and authenticated approved immutable snapshot. Older or valid parsed-but-unapproved source = provisional, displayed separately with its own evidence date. Provisional is not cash certified at cut-off. No source = null, never zero.

GL = existing independently verified opening + signed GL movement through the same balance date. Difference = verified bank − GL. Missing source, missing opening, stale/incomplete SAP, ambiguous/shared COA or date/currency mismatch = null with reason. Shared COA is excluded from account GL/difference subtotals so it cannot count twice; bank evidence remains visible independently.

Group/company totals are explicitly available subtotals. Known-account and known-pair counts accompany amounts. Unknown values are excluded rather than inserted as zero; no known values gives null. A true evidenced zero remains zero. Company with no registered accounts remains visible, with unknown balance.

Each account appears once in one primary category: VALID = exact bank/GL pair and zero difference; REVIEW = exact bank present but GL/pair incomplete or nonzero; PROVISIONAL = latest validated bank amount not certified at requested cut-off; MISSING = no usable amount. Thus the donut is account readiness, not transaction matching. Every transaction may still need finalization even on a balanced account. Bars use account counts for length; displayed money is the available bank balance in that category, not transaction volume. Net differences can offset and are never represented as all-account matching completion.

Filters/search/status narrow visible detail/export; KPI and table footer retain clearly labeled full selected company/currency scope. Table supports company/account expansion, company/count/amount sorting and actual source links. Monthly points with no evidence are gaps; older amounts can appear only as provisional. No interpolated missing month or fabricated baseline.

Paired bank/GL bases are also shown below the footer: paired_bank − paired_gl = paired difference subtotal. This prevents subtracting independently available bank and GL subtotals with unequal account coverage. Priority nonzero-difference and missing-GL links use distinct server-side issue filters, so their counts and displayed detail lists agree.
