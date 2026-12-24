# SAP and bank provenance

SAP source is the existing MySQL mirror. WeeklyInvoiceCatalog uses account.company_id / sap_data_source_id / environment / source.company_db, latest authenticated published snapshot and completed authenticated AR/AP analysis. It never calls Service Layer for each row or changes an invoice status.

WeeklyBankDetails reuses published BankWorkspaceProjection and BankGlOpeningEvidence for the same bank/date, with current bank permissions. It may request an existing local derived display build; it does not start SAP sync or GL opening collection. Missing GL or incomplete opening stays unknown.

Bank opening uses WeeklyPlanning.balance → CashConsolidation.bankPosition → authenticated approved statement/prefix, preserving historical closing balance and source file. Mutation sum is not substituted for closing balance.

Prepared view scope includes current actor permissions, company/account/source attributes, source snapshots, immutable read generations, workflow/snapshot versions, statement/parser/reconciliation metadata, GL evidence publication, filter/context revision and calculation code/config. Cache is encrypted, actor specific, expires and never authorizes a financial command. No SAP create/update/delete or direct HANA DML exists in this implementation.
