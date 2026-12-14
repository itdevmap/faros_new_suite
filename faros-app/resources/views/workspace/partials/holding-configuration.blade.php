@if($abilities['admin.companies'])
<link rel="stylesheet" href="{{ asset('css/holding-configuration.css') }}?v={{ filemtime(public_path('css/holding-configuration.css')) }}">
<section id="holding-configuration" aria-labelledby="holding-title" class="control-section">
<x-ui.card title="Penetapan Perusahaan Holding" icon="bank">
    <p id="holding-title">Tentukan perusahaan nyata yang menjadi holding untuk alur Funding Holding di Working Capital.</p>
    <p class="control-feedback">Pilih <strong>Holding</strong> untuk perusahaan penampung dan penyalur dana grup. Pilih <strong>Perusahaan operasional</strong> untuk perusahaan peserta. Penetapan ini tidak menyetujui budget atau memindahkan dana.</p>
    @if(!$holdingCompanyIds)<p role="status" class="control-feedback">Belum ada perusahaan holding aktif. Tetapkan perusahaan yang sesuai di bawah ini.</p>@endif
    <form method="get" action="{{ route('workspace.show','administration') }}" class="control-filter">
        <input type="hidden" name="tab" value="Company Access">
        <label>Cari perusahaan<input type="search" name="q" value="{{ $filters['q']??'' }}" maxlength="100" placeholder="Kode atau nama perusahaan"></label>
        <button type="submit" class="control-button">Cari</button>
    </form>
    <div class="control-scroll"><table class="holding-table">
    <thead><tr><th>Perusahaan</th><th>Status saat ini</th><th>Penetapan</th></tr></thead>
    <tbody>@forelse($holdingCompanies as $holdingCompany)
        <tr><td><strong>{{ $holdingCompany->company_code }}</strong><small>{{ $holdingCompany->company_name }}</small></td>
        <td><span class="control-pill">{{ !$holdingCompany->is_active ? 'Tidak aktif' : (in_array($holdingCompany->id,$holdingCompanyIds,true) ? 'Holding' : 'Perusahaan operasional') }}</span><small>{{ $holdingCompany->is_holding === null ? 'Konfigurasi awal' : 'Ditetapkan Admin' }} · Versi {{ $holdingCompany->holding_version }}</small></td>
        <td><form method="post" action="{{ route('control.companies.holding',$holdingCompany->id) }}" class="control-form" data-pending-form data-holding-company="{{ $holdingCompany->id }}">
            @csrf<input type="hidden" name="version" value="{{ $holdingCompany->holding_version }}">
            <label>Peran {{ $holdingCompany->company_code }}<select name="is_holding" required @disabled(!$holdingCompany->is_active)>
                <option value="0" @selected(!in_array($holdingCompany->id,$holdingCompanyIds,true))>Perusahaan operasional</option>
                <option value="1" @selected(in_array($holdingCompany->id,$holdingCompanyIds,true))>Holding</option>
            </select></label>
            <button type="submit" class="control-button control-primary" @disabled(!$holdingCompany->is_active)>Simpan penetapan</button>
        </form></td></tr>
    @empty<tr><td colspan="3">Daftarkan perusahaan nyata pada Company Registry terlebih dahulu.</td></tr>@endforelse</tbody>
    </table></div>
    <div class="control-pagination">{{ $holdingCompanies->fragment('holding-configuration')->links() }}</div>
    @if(app(\App\Services\AccessControl::class)->companyIds(auth()->user(),'working_capital.view'))
    <p><a class="control-link" data-premium-nav href="{{ route('workspace.show',['module'=>'working-capital','mode'=>'operational','tab'=>'Funding Holding']) }}">Buka Funding Holding →</a></p>
    @endif
</x-ui.card>
</section>
@endif
