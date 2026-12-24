# Drill-down interaction

Six KPI buttons and company opening/receipt/payment/ending/free-cash/funding amounts open the right drawer with the row's company. Opening shows six trailing account digits, cut-off, bank balance, provisional candidate, validation/source links, verified GL and difference when available. Missing GL stays unknown with a Bank-to-GL link.

Receipt/payment tabs preserve company/week/currency. Search/category/date drill-down lists only selected planned lines in that scope; line click displays partner, source document, outstanding, partial plan, date, bank, status and notes. SAP links exist only for real document/run identifiers. The existing invoice picker/editor remains the source of additions/removals and partial edits.

The drawer closes without rebuilding the main table. Edits survive local pane changes. Existing save-before-navigation behavior protects changes before switching company/account/module/filter. Desktop uses a right panel; the account editor widens the same panel for dense financial inputs. Mobile retains scrollable tables and complete amounts.

Daily chart date controls and expense composition categories open the same scoped breakdown. Actual verification leads to the existing approved-baseline workflow; no direct "received" flag bypasses evidence.

Final interaction checks: receipt edits open AR, payment edits AP, and the Actual link uses the selected line bank account. Daily date context survives receipt/payment tab changes and can be cleared to the full week. The preview says actual has not been checked in this panel and links to the canonical approved-baseline evidence workflow; it does not infer no actual from an unloaded relation.
