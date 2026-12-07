<?php
return [
    // Explicit Finance configuration; never infer Holding from a company name or illustration.
    'holding_company_ids' => json_decode(env('FAROS_HOLDING_COMPANY_IDS', '[]'), true, flags: JSON_THROW_ON_ERROR),
    'categories' => ['salary'=>'Gaji','tax'=>'Pajak','rent'=>'Sewa','utilities'=>'Utilitas','operational'=>'Operasional','project'=>'Proyek','interest'=>'Bunga','other'=>'Lainnya'],
];
