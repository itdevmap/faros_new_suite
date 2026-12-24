# Daily cash projection

WeeklyCashProjection is a derived read model using Decimal (four places), seven ISO dates and original authenticated plan data.

For each account/day: before-funding closing = previous before-funding balance + selected AR + non-AR receipts − selected AP − non-AP expenses. After-funding closing adds dated approved funding in and subtracts dated approved funding out. Minimum cash is explicit. Free cash = projected closing − minimum cash. A missing opening, plan or reserve remains unknown where required.

Need is the largest positive minimum-cash shortfall across the seven pre-funding days; earliest is the first such day. Surplus is the smallest positive available amount across all days. A positive Sunday cannot erase a Monday deficit. Company/group need preserves individual account shortages; another account's surplus does not execute an internal transfer.

Company/group day totals are strict sums: any unknown member keeps the official total unknown, including companies without accounts. The original weekly forecast is cross-checked. A historical funding schedule without a comparable dated daily result leaves after-funding daily closing unknown rather than contradicting the canonical weekly result.

Live draft preview uses scaled BigInt, refreshes table/KPIs/charts, and is labelled draft. Server recalculation and financial validation remain authoritative. No multi-currency netting or invented FX rates.
