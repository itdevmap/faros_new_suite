# UI REFERENCES (OFFICIAL ODOO 19)

Use these URLs to study workflows, not to copy source code or proprietary screens precisely:
- Bank transactions: https://www.odoo.com/documentation/19.0/applications/finance/accounting/bank/transactions.html
- Bank reconciliation: https://www.odoo.com/documentation/19.0/applications/finance/accounting/bank/reconciliation.html
- Reconciliation models: https://www.odoo.com/documentation/19.0/applications/finance/accounting/bank/reconciliation/reconciliation_models.html
- Customer invoices: https://www.odoo.com/documentation/19.0/applications/finance/accounting/customer_invoices.html
- Vendor bills: https://www.odoo.com/documentation/19.0/applications/finance/accounting/vendor_bills.html
- Accounting overview: https://www.odoo.com/documentation/19.0/applications/finance/accounting.html

## PROJECT IMAGE ASSETS — LOCAL URLs

The images are already included in the ZIP. Codex must open these exact relative paths:
- `assets/ui/01-six-modules.png`
- `assets/ui/02-product-blueprint.png`
- `assets/ui/03-email-inbox-import.png`
- `assets/ui/04-ocr-review.png`
- `assets/ui/05-bank-matching.png`
- `assets/ui/06-ar-matching.png`
- `assets/ui/07-bank-ar-ap-odoo-style.png`

When `START_FAROS.ps1` starts the demo at port 8765:
- http://127.0.0.1:8765/assets/ui/01-six-modules.png
- http://127.0.0.1:8765/assets/ui/02-product-blueprint.png
- http://127.0.0.1:8765/assets/ui/03-email-inbox-import.png
- http://127.0.0.1:8765/assets/ui/04-ocr-review.png
- http://127.0.0.1:8765/assets/ui/05-bank-matching.png
- http://127.0.0.1:8765/assets/ui/06-ar-matching.png
- http://127.0.0.1:8765/assets/ui/07-bank-ar-ap-odoo-style.png

`localhost` is **not a public URL** and is reachable only where the demo runs. Do not invent GitHub raw URLs unless repo exists.

## CANONICAL GREEN VISUALS (2026-11-16)
**Authoritative for colors and Working Capital module**, overriding the old navy/blue images:
- `assets/ui/08-working-capital-weekly-budget-light-green.png`
- `assets/ui/09-working-capital-budget-detail-light-green.png`
Local URLs when the demo server runs:
- http://127.0.0.1:8765/assets/ui/08-working-capital-weekly-budget-light-green.png
- http://127.0.0.1:8765/assets/ui/09-working-capital-budget-detail-light-green.png
The old images `01`–`07` are **only for feature layout**. Use the mint theme in `docs/UI_DESIGN_TOKENS.md` across every module, including Bank, AR, AP, OCR and Administration. These are local-only URLs, not public hosting.
