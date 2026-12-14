"""Render masked technical DocEntry evidence; never aggregate a repeated payment twice."""
import json
from collections import defaultdict
from decimal import Decimal
from pathlib import Path

ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/ar-ap-reading/2026-12-13'
scopes=json.loads((OUT/'final-source-summary.json').read_text())
cases=json.loads((OUT/'detailed-discrepancies.json').read_text())
unmatched=json.loads((OUT/'detailed-unmatched.json').read_text())
assert all(s['authenticated'] and s['current_code'] for s in scopes)
def amount(value):
    if value is None:return 'Belum terbukti'
    whole,_,fraction=format(Decimal(value),'f').partition('.')
    grouped=f'{int(whole):,}'.replace(',','.')
    fraction=fraction.rstrip('0')
    return grouped+(','+fraction if fraction else '')
contexts=defaultdict(set)
for case in cases:
    for conflict in case['conflicts']:
        assert conflict['kind']=='PAYMENT_CAPACITY'
        key=(case['module'],case['source_id'],conflict['source_key'],conflict['allocated_in_control'],conflict['journal_capacity'],conflict['native_applied'],conflict['native_total'])
        contexts[key].add(case['source_key'])
unique_payments={(k[0],k[1],k[2]) for k in contexts}
unmatched_groups=defaultdict(list)
identities=set()
for p in unmatched:
    identity=(p['module'],p['source_id'],p['family'],p['source_key'])
    assert identity not in identities
    identities.add(identity)
    assert p['evidence_status']=='source_verified' and p['sap_status']=='ACTIVE' and p['unapplied'] is not None and Decimal(p['unapplied'])>0
    unmatched_groups[(p['module'],p['source_id'])].append(p)
lines=[
 '# Rincian pemeriksaan selisih dan unmatched AR/AP',
 '',
 'Permintaan13Desember2026; hasil analisis lokal diverifikasi14Desember2026 WIB. Sumber SMA#2 dan PMI#3, Production, IDR, cut-off12Desember2026. Identitas teknis DocEntry saja; nama customer/vendor tidak disalin. Angka berasal dari snapshot tersimpan, bukan pembacaan SAP live.',
 '',
 f'**{len(cases)} invoice ditahan pada {len(unique_payments)} pembayaran unik ({len(contexts)} konteks pemeriksaan).** Jumlah aplikasi tersimpan melebihi kapasitas kas/jurnal yang dapat dibuktikan. Ini dapat membutuhkan bukti rounding, write-off atau Internal Reconciliation; bukan vonis bahwa pembukuan SAP salah. Tidak ada toleransi yang ditambahkan agar invoice menjadi Matched.',
 '',
 'Satu pembayaran dapat terkait banyak invoice. Kapasitas pembayaran dalam tabel berikut **tidak boleh dijumlah per invoice**. Tidak ada total selisih lintas rekening/perusahaan yang dibuat.',
 '',
 '| Sumber | Modul | Pembayaran DocEntry | Invoice DocEntry terkait | Aplikasi kontrol | Kapasitas jurnal | Selisih aplikasi − jurnal | Aplikasi native | Kas native (instrumen) | Selisih native − kas |',
 '|---|---|---|---|---:|---:|---:|---:|---:|---:|',
]
for key,invoices in sorted(contexts.items(),key=lambda x:(x[0][1],x[0][0],x[0][2])):
    module,source,payment,allocated,capacity,native,total=key
    difference=str(Decimal(allocated)-Decimal(capacity)) if capacity is not None else None
    cash_difference=str(Decimal(native)-Decimal(total)) if total is not None else None
    lines.append(f"| {'SMA' if source==2 else 'PMI'} | {module.upper()} | {payment} | {', '.join(sorted(invoices,key=int))} | {amount(allocated)} | {amount(capacity)} | {amount(difference)} | {amount(native)} | {amount(total)} | {amount(cash_difference)} |")
lines += ['', '## Pembayaran unmatched', '', 'Unmatched berikut adalah pembayaran aktif dengan sisa dana native yang terbukti dan belum memiliki aplikasi invoice dalam cakupan ini. Sistem tidak memilih invoice berdasarkan kemiripan nominal saja. Kas yang belum dialokasikan tidak dikurangi ulang dari outstanding invoice SAP.', '', '| Sumber | Modul | Pembayaran unik | Sisa aplikasi terbukti (IDR) |', '|---|---|---:|---:|']
for (module,source),rows in sorted(unmatched_groups.items(),key=lambda x:(x[0][1],x[0][0])):
    total=sum((Decimal(p['unapplied']) for p in rows),Decimal(0))
    lines.append(f"| {'SMA' if source==2 else 'PMI'} | {module.upper()} | {len(rows)} | {amount(str(total))} |")
lines += ['', 'Rincian semua pembayaran tersimpan pada [detailed-unmatched.json](../evidence/ar-ap-reading/2026-12-13/detailed-unmatched.json). Setiap identitas pembayaran dihitung sekali pada sumber dan modulnya. Ini tidak menyatakan total kas bank atau jumlah dana yang sudah boleh dialokasikan tanpa review.', '', '## Invoice menunggu bukti historis', '', '| Sumber | Modul | Matched sumber | Menunggu Data SAP | Selisih | Cancel dikecualikan |', '|---|---|---:|---:|---:|---:|']
for s in scopes:
    c=s['invoice_states']
    lines.append(f"| {'SMA' if s['source_id']==2 else 'PMI'} | {s['module'].upper()} | {c.get('MATCHED',0)} | {c.get('WAITING_SOURCE',0)} | {c.get('DISCREPANCY',0)} | {c.get('EXCLUDED',0)} |")
lines += ['', 'Saldo historis dapat tetap belum terbukti karena cakupan IR, withholding atau bruto uang muka belum cukup. Nilai invoice native dan saldo SAP saat snapshot dibaca terpisah, sehingga kekurangan bukti historis tidak mengosongkan nominal invoice atau menyatakan invoice belum dibayar. Semua empat cakupan memiliki0 saldo native tidak diketahui dan0 saldo dengan aging belum diketahui pada delivery ini.', '', 'Untuk menelusuri: pilih sumber pada header, buka AR/AP → Selisih → Matching Workspace, cari invoice/DocEntry melalui detail sumber. Panel menampilkan kapasitas dan aplikasi yang sama dengan tabel di atas. Matched sumber, approval FAROS dan SAP Internal Reconciliation tetap terpisah.', '', '[Laporan perbaikan dan pengujian](AR_AP_READING_REPAIR_20261213.md) · [Panduan](../guides/AR_AP_READING_AND_REVIEW.md)', '']
(ROOT/'docs/reviews/AR_AP_DISCREPANCIES_20261213.md').write_text('\n'.join(lines),encoding='utf-8')
(OUT/'case-report-summary.json').write_text(json.dumps({'invoice_discrepancies':len(cases),'unique_payments_with_discrepancy':len(unique_payments),'payment_control_contexts':len(contexts),'unmatched_unique_payments':len(identities),'no_repeated_payment_diff_grand_total':True},indent=2))
print(json.dumps({'discrepancy_invoices':len(cases),'unique_conflict_payments':len(unique_payments),'unmatched':len(identities)}))
