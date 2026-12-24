<details class="wb-score-breakdown" data-score-breakdown>
<summary>Rincian skor {{ $displayScore }}/100{{ $showReferencePreview ? ' sementara' : '' }}</summary>
@if(!empty($p['confidence']['components']))
<table aria-label="Komponen skor rekomendasi SAP"><thead><tr><th>Komponen</th><th>Bobot</th><th>Poin</th></tr></thead><tbody>
@foreach(['amount'=>'Nominal tersisa sama persis','reference'=>'Referensi bank cocok dengan SAP','relationship'=>'Hubungan payment–jurnal terverifikasi','date'=>'Jarak tanggal dan cut-off','business_partner'=>'Mitra bisnis dari bukti bank'] as $scoreKey=>$scoreLabel)
<tr data-score-component="{{ $scoreKey }}"><td>{{ $scoreKey === 'reference' ? ($showReferencePreview ? 'Referensi (poin sementara)' : (($p['reference_verification']['waived'] ?? false) ? 'Referensi (pengecualian sementara)' : $scoreLabel)) : $scoreLabel }}</td><td>{{ $workbench['scoreWeights'][$scoreKey] }}</td><td>{{ $scoreKey === 'reference' && $showReferencePreview ? $referenceWeight : $p['confidence']['components'][$scoreKey] }}</td></tr>
@endforeach
</tbody><tfoot>
@if($showReferencePreview)
<tr><th>Total poin sementara</th><th>{{ array_sum($workbench['scoreWeights']) }}</th><th>{{ $displayScore }}</th></tr>
@endif
<tr><th>Total poin tersimpan</th><th>{{ array_sum($workbench['scoreWeights']) }}</th><th>{{ $p['confidence']['score'] }}</th></tr>
</tfoot></table>
@if($showReferencePreview)<p data-reference-score-preview>Bobot referensi ditampilkan penuh untuk sementara. Pemeriksaan kecocokan dan kelayakan tetap mengikuti bukti tersimpan.</p>@endif
@if($p['reference_verification']['waived']??false)<p data-reference-waived><strong>Referensi dipenuhi melalui pengecualian sementara pada pencarian ini.</strong> Kecocokan referensi asli belum terbukti; poin diberikan penuh sesuai kebijakan sosialisasi, bukan karena referensi bank telah cocok dengan SAP.</p>@endif
<p>Selisih tanggal: {{ $p['date_distance'] }} hari. Poin tanggal = pembulatan ke bawah dari bobot tanggal × (8 − selisih hari) ÷ 8, jika jarak maksimal 7 hari dan kedua tanggal tidak melewati cut-off.</p>
<p>Bobot mengikuti aturan yang dikunci saat pencarian ini dijalankan.
@if($p['business_partner_verification']['matched']??false)
    Nama atau kode pihak pada mutasi cocok dengan satu mitra bisnis SAP. Poin mitra diberikan berdasarkan bukti teks rekening koran; bukan verifikasi kepemilikan rekening pihak tersebut.
    {{ match($p['business_partner_verification']['method']??null) { 'exact_native_code'=>'Kode mitra cocok sebagai kode utuh.', 'unique_terminal_name_prefix'=>'Nama terpotong pada akhir keterangan bank cocok secara unik dengan awalan nama SAP.', default=>'Nama lengkap cocok setelah penyesuaian tanda baca, huruf dan penulisan badan usaha.' } }}
@else
    Poin mitra bisnis tetap 0 karena nama/kode pihak pada bukti bank belum cocok secara unik dengan pihak pada kandidat SAP.
@endif</p>
@if(in_array($p['business_partner_verification']['status']??null,['ambiguous','conflict'],true))<p>Identitas pihak ambigu atau berbeda dari kandidat SAP; kandidat ini memerlukan review.</p>@endif
@if(($p['hard_constraints']['reference_exception_identity_proven']??true) === false)<p>Nominal sama, tetapi pihak atau penerima belum terbukti cocok. Kandidat ini tidak dipasangkan otomatis meskipun skornya tinggi.</p>@endif
@else
<p>Usulan kelompok membutuhkan review manual; tidak memakai skor kandidat tunggal.</p>
@endif
<p>Skor adalah penjumlahan poin aturan untuk mengurutkan rekomendasi, bukan peluang kebenaran. Tidak ada nilai ambang skor untuk approval: semua syarat wajib harus terpenuhi dan pasangan harus unik.</p>
</details>
