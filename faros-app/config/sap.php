<?php

return [
    // Optional disable switches within the active runtime partition.
    'production_enabled' => env('FAROS_SAP_PRODUCTION_ENABLED', true),
    'production_tls_opt_out_enabled' => env('FAROS_SAP_PRODUCTION_TLS_OPT_OUT_ENABLED', true),
    'holding_clearing_accounts' => json_decode(env('FAROS_SAP_HOLDING_CLEARING_JSON', '{}'), true, flags: JSON_THROW_ON_ERROR),
    'bank_counter_categories' => json_decode(env('FAROS_SAP_BANK_COUNTER_CATEGORIES_JSON', '{}'), true, flags: JSON_THROW_ON_ERROR),
    // Optional exact host:port => DNS overrides; otherwise resolve the frontend URL.
    'endpoints' => json_decode(env('FAROS_SAP_ENDPOINTS_JSON', '{}'), true, flags: JSON_THROW_ON_ERROR),
    'ca_file' => env('FAROS_SAP_CA_FILE'),
    'local_currencies' => json_decode(env('FAROS_SAP_LOCAL_CURRENCIES_JSON', '{}'), true, flags: JSON_THROW_ON_ERROR),
    'page_size' => max(1, min(100, (int) env('FAROS_SAP_PAGE_SIZE', 20))),
    'cumulative_period_enabled' => env('FAROS_SAP_CUMULATIVE_PERIOD_ENABLED', true),
    'shared_document_versions' => env('FAROS_SAP_SHARED_DOCUMENT_VERSIONS', true),
    'discovery_card_keywords' => ['Kartu Kredit', 'Credit Card'],
    // Encrypted temporary disk spool, independent of PHP/response memory limits.
    'max_buffer_bytes' => max(16, min(1024, (int) env('FAROS_SAP_MAX_BUFFER_MIB', 256))) * 1024 * 1024,
    'max_pages' => max(1, min(5000, (int) env('FAROS_SAP_MAX_PAGES', 500))),
    'max_records' => max(1, min(250000, (int) env('FAROS_SAP_MAX_RECORDS', 10000))),
    'groups' => ['JournalEntries' => ['JournalEntries'], 'Payments' => ['IncomingPayments', 'VendorPayments'], 'A/R' => ['Invoices', 'CreditNotes'], 'A/P' => ['PurchaseInvoices', 'PurchaseCreditNotes'], 'COA' => ['ChartOfAccounts'], 'Down Payments' => ['DownPayments', 'PurchaseDownPayments'], 'Deposits' => ['Deposits']],
    'objects' => [
        'JournalEntries' => ['key' => 'JdtNum', 'date' => 'ReferenceDate'],
        'IncomingPayments' => ['key' => 'DocEntry', 'date' => 'DocDate'],
        'VendorPayments' => ['key' => 'DocEntry', 'date' => 'DocDate'],
        'Invoices' => ['key' => 'DocEntry', 'date' => 'DocDate'],
        'CreditNotes' => ['key' => 'DocEntry', 'date' => 'DocDate'],
        'PurchaseInvoices' => ['key' => 'DocEntry', 'date' => 'DocDate'],
        'PurchaseCreditNotes' => ['key' => 'DocEntry', 'date' => 'DocDate'],
        'DownPayments' => ['key' => 'DocEntry', 'date' => 'DocDate'],
        'PurchaseDownPayments' => ['key' => 'DocEntry', 'date' => 'DocDate'],
        'Deposits' => ['key' => 'AbsEntry', 'date' => 'DepositDate'],
        'InternalReconciliations' => ['key' => 'ReconNum', 'date' => 'ReconDate'],
        'ChartOfAccounts' => ['key' => 'Code', 'date' => null],
    ],
];
