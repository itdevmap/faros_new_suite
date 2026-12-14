from pathlib import Path
root=Path('faros-app')
p=root/'app/Http/Controllers/GlobalSourceController.php'
s=p.read_text(encoding='utf-8'); s=s.replace("['dashboard', 'workspace', 'reports', 'context']", "['dashboard', 'dashboard-bank', 'workspace', 'reports', 'context']"); s=s.replace("'dashboard' => 'dashboard','reports'", "'dashboard-bank' => 'dashboard.bank-consolidation','dashboard' => 'dashboard','reports'"); p.write_text(s,encoding='utf-8')
p=root/'resources/views/workspace/global-source-picker.blade.php'
s=p.read_text(encoding='utf-8'); s=s.replace("{{ request()->routeIs('dashboard')?'dashboard':", "{{ request()->routeIs('dashboard.bank-consolidation')?'dashboard-bank':(request()->routeIs('dashboard')?'dashboard':"); s=s.replace("?'reports':'context')) }}", "?'reports':'context'))) }}"); p.write_text(s,encoding='utf-8')
p=root/'resources/views/layouts/dashboard-v3.blade.php'
s=p.read_text(encoding='utf-8'); marker="        @foreach(config('faros.modules') as $key=>$item)"
insert='''        @if(app(\\App\\Services\\Reporting\\BankBalanceConsolidation::class)->allowed(auth()->user()))
        <div class="v3-dashboard-subnav"><a href="{{ route('dashboard',['mode'=>'operational']) }}" data-premium-nav>Dashboard 1 · Keuangan</a><a href="{{ route('dashboard.bank-consolidation') }}" data-premium-nav @if(request()->routeIs('dashboard.bank-consolidation')) aria-current="page" @endif>Dashboard 2 · Konsolidasi Saldo Bank</a></div>
        @endif
'''
assert marker in s;s=s.replace(marker,insert+marker,1)
s=s.replace("        @include('workspace.global-source-picker')", """        @include('workspace.global-source-picker')
        @if($dashboard2??false)<form method="get" action="{{ route('dashboard.bank-consolidation') }}" class="d2-header-period"><label>Cut-off <input aria-label="Cut-off Dashboard 2" type="date" name="cutoff" value="{{ $input['cutoff'] }}" max="{{ now('Asia/Jakarta')->toDateString() }}"></label><input type="hidden" name="currency" value="{{ $currency }}"><button type="submit" class="v3-global-apply">Terapkan</button></form>@endif""")
# Submenu styling globally scoped, no changes to existing page content or dashboard route.
s=s.replace('<aside id="v3-sidebar"', '<style>.v3-dashboard-subnav{padding:2px 8px 7px 38px;display:grid;gap:4px}.v3-dashboard-subnav a{color:#d5f5e4;font-size:10px;text-decoration:none;line-height:1.4}.v3-dashboard-subnav a[aria-current]{color:#fff;font-weight:700}</style>\n<aside id="v3-sidebar"',1)
p.write_text(s,encoding='utf-8')
