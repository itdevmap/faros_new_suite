from pathlib import Path
p=Path('faros-app/resources/views/workspace/global-source-picker.blade.php');s=p.read_text(encoding='utf-8');marker="$globalContext = request()->attributes->get('faros.context');";s=s.replace(marker,"""if ($dashboard2??false) {
    $eligibleDashboardCompanies=app(\\App\\Services\\Reporting\\BankBalanceConsolidation::class)->allowed(auth()->user());
    $globalOptions['companies']=$globalOptions['companies']->whereIn('id',$eligibleDashboardCompanies);
    $globalOptions['sources']=$globalOptions['sources']->whereIn('company_id',$eligibleDashboardCompanies);
}
"""+marker,1);s=s.replace('>Semua yang diizinkan</option>',">{{ ($dashboard2??false)?'Semua ('.$globalOptions['companies']->count().' perusahaan)':'Semua yang diizinkan' }}</option>")
s=s.replace('>FAROS · Testing · semua sumber</option>',">{{ ($dashboard2??false)?'Bank (Saldo & Rekonsiliasi) · Testing':'FAROS · Testing · semua sumber' }}</option>").replace('>FAROS · Production · semua sumber</option>',">{{ ($dashboard2??false)?'Bank (Saldo & Rekonsiliasi) · Production':'FAROS · Production · semua sumber' }}</option>")
s=s.replace('>Terapkan Global</button>',">{{ ($dashboard2??false)?'Tampilan Global':'Terapkan Global' }}</button>");p.write_text(s,encoding='utf-8')
p=Path('faros-app/resources/views/layouts/dashboard-v3.blade.php');s=p.read_text(encoding='utf-8').replace('<div class="v3-top-actions"><span class="v3-sap-state">','<div class="v3-top-actions">@if($dashboard2??false)<span class="d2-last-sync">Terakhir sinkronisasi: {{ !empty($model[\'last_sync\'])?\\Carbon\\CarbonImmutable::parse($model[\'last_sync\'],\'UTC\')->setTimezone(\'Asia/Jakarta\')->format(\'d M Y H:i\').\' WIB\':\'Belum tersedia\' }}</span>@endif<span class="v3-sap-state">',1);p.write_text(s,encoding='utf-8')
p=Path('faros-app/public/css/bank-consolidation.css');s=p.read_text();s+='''
.d2-last-sync{font-size:9px;white-space:nowrap}.v3-bank-consolidation .v3-sap-state{display:none}@media(max-width:1250px){.d2-last-sync{display:none}}@media(min-width:1250px){.v3-bank-consolidation .v3-context-select select{max-width:205px}.v3-bank-consolidation .v3-context-select{padding-left:7px;padding-right:7px}.v3-bank-consolidation .v3-context{gap:5px}}
''';p.write_text(s)
