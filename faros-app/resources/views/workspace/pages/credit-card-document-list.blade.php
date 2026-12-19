@php
    $inboxFilters = $embedCards ? request()->only(['company_id']) : [];
    $list = ['module'=>'statements', 'tab'=>$tab, 'mode'=>'operational'] + ($embedCards ? ['jenis_dokumen' => 'kartu-kredit'] + $inboxFilters : []);
    $field = fn ($key) => $embedCards ? 'card_filters['.$key.']' : $key;
    $documentUrl = fn ($id) => route('workspace.show', $list + ($embedCards
        ? ['card_filters' => array_replace($filter, ['document' => $id]), 'cards_page' => $documents->currentPage()]
        : ['document' => $id])).'#card-detail';
    $states = \App\Http\Controllers\CreditCardDocumentController::STATUSES;
@endphp
@if($embedCards)
    <details class="statement-inbox-card-filters" @if(array_filter(\Illuminate\Support\Arr::except($filter, 'document'))) open @endif>
        <summary>Filter tagihan</summary>
@endif
    <form method="get" action="{{ route('workspace.show', ['module'=>'statements']) }}" class="control-form">
        <input type="hidden" name="tab" value="{{ $tab }}"><input type="hidden" name="mode" value="operational">
        @if($embedCards)<input type="hidden" name="jenis_dokumen" value="kartu-kredit">@endif
        @foreach($inboxFilters as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <label>Cari<input type="search" name="{{ $field('q') }}" maxlength="80" value="{{ $filter['q'] ?? '' }}"></label>
        <label>Bank<select name="{{ $field('bank_id') }}"><option value="">Semua</option>@foreach($cards->pluck('bank')->unique('id')->sortBy('name') as $bank)<option value="{{ $bank->id }}" @selected(($filter['bank_id'] ?? null) == $bank->id)>{{ $bank->name }}</option>@endforeach</select></label>
        <label>Kartu<select name="{{ $field('card_id') }}"><option value="">Semua</option>@foreach($cards as $card)<option value="{{ $card->id }}" @selected(($filter['card_id'] ?? null) == $card->id)>{{ $card->company->company_code }} · {{ $card->name }} ••••{{ $card->last_four }}</option>@endforeach</select></label>
        <label>Periode<input type="month" name="{{ $field('period') }}" value="{{ $filter['period'] ?? '' }}"></label>
        <label>Status<select name="{{ $field('status') }}"><option value="">Semua</option>@foreach($states as $value => $label)<option value="{{ $value }}" @selected(($filter['status'] ?? null) === $value)>{{ $label }}</option>@endforeach</select></label>
        <button type="submit" class="control-button">Terapkan</button>
    </form>
@if($embedCards)
    </details>
@endif
    <div @class(['control-scroll', 'statement-inbox-list-scroll' => $embedCards]) @if($embedCards) role="region" aria-label="Daftar tagihan kartu kredit" tabindex="0" @endif><table @class(['statement-inbox-list' => $embedCards])>
        <thead><tr><th>Nama Dokumen</th><th>Bank / Kartu</th><th>Periode Tagihan</th><th>Jatuh Tempo</th><th>Total Tagihan</th><th>Status</th>@unless($embedCards)<th>Aksi</th>@endunless</tr></thead>
        <tbody>@forelse($documents as $item)
            <tr>
                <td>
                    @if($embedCards)
                        <a class="control-link" aria-haspopup="dialog" @if($selected?->id === $item->id) data-inbox-trigger="card-detail" aria-current="true" @endif href="{{ $documentUrl($item->id) }}">Tagihan Kartu Kredit</a>
                        <small>{{ strtoupper($item->format) }}</small>
                    @else
                        Tagihan Kartu Kredit ({{ strtoupper($item->format) }})
                    @endif
                </td>
                <td>{{ $item->issuer_code }} · {{ $item->card?->name ?? 'Kartu' }} ••••{{ $item->last_four }}</td>
                <td>{{ $item->period_start ?? '—' }} – {{ $item->period_end ?? '—' }}</td>
                <td>{{ $item->due_at ?? '—' }}</td>
                <td>{{ $item->statement_balance === null ? 'Belum terbaca' : $item->currency_code.' '.$item->statement_balance }}</td>
                <td><span class="control-pill {{ $item->status === 'approved' ? 'yes' : '' }}">{{ $states[$item->status] }}</span></td>
                @unless($embedCards)<td><a class="control-link" data-premium-nav href="{{ $documentUrl($item->id) }}">Lihat</a></td>@endunless
            </tr>
        @empty<tr><td colspan="{{ $embedCards ? 6 : 7 }}" class="ops-empty">{{ array_filter($filter, fn ($value, $key) => $key !== 'document' && $value !== null, ARRAY_FILTER_USE_BOTH) ? 'Belum ada dokumen yang sesuai.' : 'Belum ada dokumen kartu kredit.' }}</td></tr>@endforelse</tbody>
    </table></div>
    @if($embedCards)
        @include('workspace.pages.statement-inbox-pagination', ['pageItems' => $documents])
    @else
        {{ $documents->links() }}
    @endif
