@if($bp)
<small data-bank-business-partner data-partner-type="{{ $bp['type'] ?? 'unknown' }}">{{ app(\App\Services\Reconciliation\BankBusinessPartnerEvidence::class)->label($bp) }}</small>
@if(!empty($bp['code']))<small class="control-caption">Pihak pada dokumen SAP; identitas pihak pada mutasi bank diperiksa terpisah.</small>@endif
@if($bp['name_conflict'] ?? false)<small class="control-caption">Nama berbeda antar dokumen SAP; periksa bukti asal.</small>@endif
@if($bp['type_conflict'] ?? false)<small class="control-caption">Jenis berbeda antar dokumen SAP; periksa bukti asal.</small>@endif
@elseif(!empty($legacyCode))
<small data-bank-business-partner>Kode pada dokumen SAP: {{ $legacyCode }} · jenis belum diverifikasi</small>
@else
<small data-bank-business-partner>Identitas pihak SAP belum terbukti.</small>
@endif
