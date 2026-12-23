@php
    $moduleName = strtoupper($module);
    $countValue = fn ($count, $unit) => $runs ? $count.' '.$unit : 'Belum tersedia';
    $cards = $defaultCards;
    if ($isPaymentTab) {
        $categories = $summary['payment_categories'];
        $cards = [
            [$tab, $countValue($summary['payments'], 'pembayaran'), 'statement', 'green',
                ($summary['payment_counts']['EXCLUDED'] ?? 0) ? $summary['payment_counts']['EXCLUDED'].' dibatalkan' : null],
            ['Sisa belum dialokasikan', $money($kpiUnapplied), 'coins', 'amber',
                $summary['unapplied'] === null && $kpiUnapplied !== null ? 'Subtotal sisa terverifikasi' : null],
            ['Dialokasikan penuh', $countValue($categories['APPLIED'], 'pembayaran'), 'check', 'green', null],
            ['Dialokasikan sebagian', $countValue($categories['PARTIALLY_APPLIED'], 'pembayaran'), 'coins', 'amber', null],
            ['Belum dialokasikan', $countValue($categories['UNAPPLIED'], 'pembayaran'), 'clock', 'amber', null],
            ['Menunggu verifikasi', $countValue($categories['PENDING_VERIFICATION'], 'pembayaran'), 'shield', 'amber', null],
        ];
    } elseif (in_array($tab, ['Outstanding '.$moduleName, $moduleName.' Aging'], true)) {
        $singleBasis = (bool) $runs && (!$currentBasis || count($portfolioStats['as_of']) === 1);
        $cards = [
            $defaultCards[0],
            $defaultCards[2],
            ['Belum jatuh tempo', $money($singleBasis ? $summary['aging']['not_due'] : null), 'clock', 'green',
                $summary['aging_counts']['not_due'].' invoice'],
            ['Jatuh tempo dalam 7 hari', $money($singleBasis ? $summary['known_due_soon'] : null), 'clock', 'amber',
                $summary['due_soon_count'].' invoice · subtotal diketahui'],
            ['Invoice dalam cakupan', $countValue(array_sum($statusFilterCounts), 'invoice'), 'statement', 'green', null],
            ['Saldo belum terbukti', $countValue($summary['unknown_open'], 'invoice'), 'shield', 'amber', null],
        ];
    }
@endphp
<details class="ar-kpi-disclosure" data-invoice-overview open>
    <summary><span>Ringkasan {{ $moduleName }} <small>{{ $tab }}</small></span><x-ui.icon name="down" :size="16" /></summary>
    <div class="ar-kpis" data-ar-kpis>
        @foreach($cards as $card)
            @php([$title, $value, $icon, $tone, $note, $href] = array_pad($card, 6, null))
            <article class="ar-kpi ar-tone-{{ $tone }}">
                <span class="ar-icon"><x-ui.icon :name="$icon" :size="24" /></span>
                <div><h2>{{ $title }}</h2><strong>{{ $value }}</strong>
                    @if($note !== null && $note !== '')<small>{{ $note }}</small>@endif
                    @if($href)<small><a class="control-link" data-premium-nav href="{{ $href }}">Lihat {{ $summary['unknown_payments'] }} pembayaran</a></small>@endif
                </div>
            </article>
        @endforeach
    </div>
</details>
