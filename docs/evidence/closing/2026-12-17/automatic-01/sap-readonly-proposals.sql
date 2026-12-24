-- DRAFT ONLY. Not executed or registered in SAP. Separate administrator review required.
-- Resolve in the connected company context; no cross-schema CompanyDB interpolation.
-- Typed/date-range parameters below are proposal placeholders, not a runnable SL contract.

-- Journal origin: required to prove the exclusion of closing entries.
SELECT "TransId", "TransType", "RefDate"
FROM "OJDT"
WHERE "RefDate" >= :startDate AND "RefDate" <= :endDate;

-- Template catalog: discovery only, never official report totals.
SELECT "AbsId", "Name", "DocType"
FROM "OFRT";

-- Formula/category structure: verify template selection independently with Finance.
SELECT "TemplateId", "CatId", "Name", "Levels", "FatherNum", "Active", "HasSons", "VisOrder", "SubSum", "Furmula"
FROM "OFRC"
WHERE "TemplateId" = :templateId;

-- Account assignments and calculation/sign flags; native enums need verified semantics.
SELECT "TemplateId", "CatId", "AcctCode", "VisOrder", "CFWId", "CalcMethod", "Linked", "Sign"
FROM "FRC1"
WHERE "TemplateId" = :templateId;

-- No official report query is invented here. Finance must identify its authoritative report adapter.
