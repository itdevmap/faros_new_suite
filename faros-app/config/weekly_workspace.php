<?php
return [
    'prepared_display' => env('FAROS_WEEKLY_PREPARED_DISPLAY', !app()->runningUnitTests()),
    // Explicit Finance configuration; never infer Holding from a company name or illustration.
    'holding_company_ids' => json_decode(env('FAROS_HOLDING_COMPANY_IDS', '[]'), true, flags: JSON_THROW_ON_ERROR),
    'receipt_categories' => ['operational_receipt'=>'Penerimaan operasional','rental_receipt'=>'Pendapatan sewa','refund'=>'Refund','other_receipt'=>'Penerimaan lain'],
    'categories' => ['salary'=>'Gaji','tax'=>'Pajak','rent'=>'Sewa','utilities'=>'Utilitas','operational'=>'Operasional','project'=>'Proyek','interest'=>'Bunga','installment'=>'Cicilan bank','leasing'=>'Leasing','capex'=>'CAPEX','other'=>'Lainnya'],
];
