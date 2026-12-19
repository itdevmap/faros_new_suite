<?php

return [
    'date_tolerance_days' => 7,
    'max_date_tolerance_days' => 7,
    'max_group_components' => 10,

    'group_strategies' => [
        'sap_breakdown' => 'Rincian komponen dari SAP',
        'bank_fee' => 'Gabungan mutasi pokok dan biaya bank',
        'affiliate_batch' => 'Pembayaran gabungan afiliasi',
        'card_payment_fee' => 'Pembayaran kartu dan biaya bank',
        'reference_group_review' => 'Grup dengan referensi identik untuk review',
    ],
    'group_defaults' => [
        'sap_breakdown' => true,
        'bank_fee' => true,
        'affiliate_batch' => true,
        'card_payment_fee' => true,
        'reference_group_review' => true,
    ],

    // Trusted parsers for common bank and SAP descriptions. Users select
    // strategies in a rule version. A narrative alone never grants eligibility.
    'narrative_formats' => [
        'bank_fee' => '/\b(?:ADMIN(?:ISTRASI)? (?:TRANSFER|BANK)|BIAYA (?:TXN|TRANSFER|ADMIN(?:ISTRASI)?|BANK))\b/',
        'bifast' => '/^BI FAST DB (?:TRANSFER|(?<fee>BIAYA TXN)) (?<destination>KE \d{3} [A-Z][A-Z ]+) KBB$/D',
        'card' => '/\bKK (?:(?<issuerFirst>[A-Z][A-Z0-9]{2,}) (?<lastFourSecond>\d{4})|(?<lastFourFirst>\d{4}) (?<issuerSecond>[A-Z][A-Z0-9]{2,}))\b/',
        'card_fee' => '/\b(?:ADMIN|BIAYA ADMIN)(?: BAYAR)? KK\b/',
        'affiliate_account' => '/^(?:HUTANG|UTANG|PIUTANG) AFILIASI ([A-Z]{2,8})$/D',
        'legal_payee' => '/\b(?:PT|CV) ([A-Z]{3,}(?: [A-Z]{3,}){1,4})$/D',
        'vendor_legal_forms' => '/\b(?:PT|CV|TBK)\b/',
        'affiliate_memo' => '/^([A-Z]{2,8})\s*[-:]\s*\S/i',
        'bank_transfer' => '/\b(?:TRSF|TRF|TRANSFER)\b/',
        'bank_payee' => '/\b%s(?: P| PT| C| CV)?$/D',
    ],
    'ignored_party_tokens' => [
        'TRANSFER', 'OTOMATIS', 'BIAYA', 'ADMIN', 'TRANSAKSI', 'PEMBAYARAN',
        'PELUNASAN', 'DARI', 'TERIMA', 'KARYAWAN',
        'BANK', 'MANDIRI', 'BCA', 'TRSF', 'FAST',
        'JANUARI', 'FEBRUARI', 'MARET', 'APRIL', 'MEI', 'JUNI',
        'JULI', 'AGUSTUS', 'SEPTEMBER', 'OKTOBER', 'NOVEMBER', 'DESEMBER',
    ],
];
