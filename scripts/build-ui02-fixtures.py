"""Build only versioned synthetic UI-02 resources. No DB, SAP, email, parsing or OCR."""
from pathlib import Path
import csv
import io
import json
import zipfile
from xml.sax.saxutils import escape

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'faros-app/tests/Fixtures/bank-documents/statements'
OUT.mkdir(parents=True, exist_ok=True)
columns = ['Txn Date', 'Reference', 'Narration', 'Withdrawal', 'Deposit', 'Balance']
rows = [
    ['01/10/2026', 'SIM-001', 'TRF ABC', 0, 15000000, 140000000],
    ['02/10/2026', 'SIM-002', 'Supplier', 8000000, 0, 132000000],
    ['03/10/2026', 'SIM-003', 'Biaya', 25000, 0, 131975000],
]
pdf_rows = [
    {'date':'02/10/2026','description':'TRF ABC','debit':0,'credit':15000000,'balance':140000000},
    {'date':'03/10/2026','description':'BIAYA ADM','debit':25000,'credit':0,'balance':139975000},
    {'date':'05/10/2026','description':'TRF XYZ','debit':8000000,'credit':0,'balance':131975000},
]
emails = [
    ('E01','statement@bca.example','Rekening Koran BCA - Oktober 2026','BCA','08 Okt 2026','09:14','Baru', [('A01','RekKor_BCA_Okt2026.pdf','PDF','DOC1','pdf'),('A02','Summary_Transaksi_Okt2026.xlsx','XLSX',None,'xlsx'),('A03','Fee_Charge_Okt2026.pdf','PDF','DOC2',None)]),
    ('E02','statement@mandiri.example','E-Statement Mandiri - Oktober 2026','Mandiri','08 Okt 2026','08:56','Perlu Review',[('A04','Mutasi_MDR_Okt2026.xlsx','XLSX',None,None)]),
    ('E03','bank@bni.example','Rekening BNI - Oktober 2026','BNI','07 Okt 2026','15:23','Baru',[('A05','Rekening_BNI_Okt2026.csv','CSV',None,'csv')]),
    ('E04','statement@bri.example','E-Statement BRI - Oktober 2026','BRI','07 Okt 2026','10:52','Perlu Review',[('A06','BRI_Oktober.pdf','PDF',None,None)]),
    ('E05','banking@bank-example.invalid','Rekening Koran BCA - Tambahan','BCA','06 Okt 2026','11:09','Baru',[('A07','BCA_Tambahan.pdf','PDF',None,None)]),
    ('E06','statement@cimb.example','Account Statement - Oktober','CIMB','06 Okt 2026','09:37','Imported',[('A08','CIMB_Oktober.xlsx','XLSX',None,None)]),
    ('E07','bank@mega.example','E-Statement Bank Mega - Oktober','Mega','05 Okt 2026','15:10','Imported',[('A09','Mega_Oktober.pdf','PDF',None,None)]),
    ('E08','payment@permata.example','Account Statement - Oktober','Permata','05 Okt 2026','14:02','Perlu Review',[('A10','Permata_Oktober.csv','CSV',None,None)]),
]
messages = []
for eid,sender,subject,bank,date,time,status,attachments in emails:
    messages.append({'id':eid,'sender':sender,'subject':subject,'bank':bank,'received_date':date,'received_time':time,'status':status,'attachments':[{'id':aid,'name':name,'format':fmt,'document':doc,'sample':sample} for aid,name,fmt,doc,sample in attachments]})
data = {
    'fixture_type':'synthetic_statement_ui_only','as_of':'2026-11-16',
    'source_provenance':{
        'original_examples':'demo/public/app.js renderIntake: three sender/file examples, PDF125m opening and three rows,131.975m closing,98% illustrative confidence; structured mapping rows.',
        'additional_metadata':'Five additional inbox rows, attachment associations, times, SIM references and review annotations are synthetic presentation metadata inspired by image03; not fetched email or OCR output.',
        'documents':'Local PDF and workbook are generated synthetic files, not original bank evidence. PDF and structured sheets are separate examples; their dates/order differ in the original demo.',
    },
    'messages':messages,
    'documents':{
        'DOC1':{'bank':'BCA - Bank Central Asia (contoh)','account':'•••• 1234 (sintetis)','account_name':'Perusahaan contoh','period':'01–31 Oktober 2026','opening':125000000,'closing':131975000,'confidence':98,'needs_review':True,'rows':pdf_rows,'issues':[{'title':'Deskripsi perlu pemeriksaan','detail':'Skor kolom contoh 92%; tidak berasal dari OCR yang dijalankan.','tone':'amber'},{'title':'Bukti sumber belum diverifikasi','detail':'PDF ini sintetis. Identitas, duplikasi dan kelengkapan belum diperiksa backend.','tone':'red'}]},
        'DOC2':{'bank':None,'account':None,'account_name':None,'period':None,'opening':None,'closing':None,'confidence':None,'needs_review':True,'rows':[],'issues':[{'title':'Hasil pembacaan belum tersedia','detail':'Tidak ada PDF/hasil parser untuk lampiran ini; jangan gunakan data lampiran sebelumnya.','tone':'amber'}]},
    },
    'structured':{'columns':columns,'sheets':[{'id':'transaksi','name':'Transaksi','rows':rows},{'id':'biaya','name':'Biaya (contoh terpisah)','rows':[rows[2]]}]},
    'history':[{'file':'BCA_Oktober.pdf','format':'PDF','status':'Validated (ilustrasi)','period':'Oktober 2026'},{'file':'MDR_Oktober.xlsx','format':'XLSX','status':'Review (ilustrasi)','period':'Oktober 2026'}],
}
(ROOT / 'faros-app/tests/Fixtures/ui/statement-preview.json').write_text(json.dumps(data,ensure_ascii=False,indent=2)+'\n',encoding='utf8')
csv_buffer = io.StringIO(newline='')
writer = csv.writer(csv_buffer);writer.writerow(columns);writer.writerows(rows)
(OUT / 'statement-synthetic.csv').write_bytes(csv_buffer.getvalue().encode('utf8'))

# Minimal OOXML workbook: actual structured sample, not a file parsed by this app.
def sheet_xml(values):
    result = []
    for index,row in enumerate([columns]+values,1):
        cells = []
        for col,value in enumerate(row):
            ref=chr(65+col)+str(index)
            cells.append(f'<c r="{ref}"><v>{value}</v></c>' if isinstance(value,int) else f'<c r="{ref}" t="inlineStr"><is><t>{escape(value)}</t></is></c>')
        result.append(f'<row r="{index}">'+''.join(cells)+'</row>')
    return '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'+''.join(result)+'</sheetData></worksheet>'
entries={
 '[Content_Types].xml':'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
 '_rels/.rels':'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
 'xl/workbook.xml':'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Transaksi" sheetId="1" r:id="rId1"/><sheet name="Biaya" sheetId="2" r:id="rId2"/></sheets></workbook>',
 'xl/_rels/workbook.xml.rels':'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/></Relationships>',
 'xl/worksheets/sheet1.xml':sheet_xml(rows),'xl/worksheets/sheet2.xml':sheet_xml([rows[2]]),
}
with zipfile.ZipFile(OUT/'statement-synthetic.xlsx','w',compression=zipfile.ZIP_DEFLATED) as archive:
    for name,text in entries.items():
        info=zipfile.ZipInfo(name,(2026,11,16,0,0,0));info.compress_type=zipfile.ZIP_DEFLATED;archive.writestr(info,text.encode())

# Tiny valid one-page PDF with explicit synthetic watermark and source arithmetic.
lines=[('FAROS - REKENING KORAN CONTOH',18),('SIMULASI LOKAL - BUKAN DOKUMEN BANK ASLI',10),('Bank: BCA (contoh)     Rekening: ****1234',11),('Periode: 01 - 31 Oktober 2026',11),('Saldo awal: Rp 125.000.000',12),('Tanggal      Keterangan      Debit         Kredit        Saldo',9),('02/10/2026   TRF ABC              0     15.000.000    140.000.000',9),('03/10/2026   BIAYA ADM       25.000             0    139.975.000',9),('05/10/2026   TRF XYZ      8.000.000             0    131.975.000',9),('Total debit: Rp 8.025.000 | Kredit: Rp 15.000.000',11),('Saldo akhir: Rp 131.975.000',12),('Sumber: demo/public/app.js - fixture, bukan hasil OCR.',9),('Tidak sah sebagai bukti bank, SAP, impor atau approval.',9)]
stream='0.05 0.32 0.2 rg\n'
y=790
for text,size in lines:
    stream+=f'BT /F1 {size} Tf 35 {y} Td ({text}) Tj ET\n';y-=28 if size>=12 else 23
raw=stream.encode('ascii')
objects=[b'<< /Type /Catalog /Pages 2 0 R >>',b'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',b'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',b'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',b'<< /Length '+str(len(raw)).encode()+b' >>\nstream\n'+raw+b'endstream']
pdf=bytearray(b'%PDF-1.4\n');offsets=[0]
for index,obj in enumerate(objects,1):offsets.append(len(pdf));pdf.extend(f'{index} 0 obj\n'.encode()+obj+b'\nendobj\n')
xref=len(pdf);pdf.extend(f'xref\n0 {len(objects)+1}\n0000000000 65535 f \n'.encode())
for offset in offsets[1:]:pdf.extend(f'{offset:010d} 00000 n \n'.encode())
pdf.extend(f'trailer\n<< /Size {len(objects)+1} /Root 1 0 R >>\nstartxref\n{xref}\n%%EOF\n'.encode());(OUT/'statement-synthetic.pdf').write_bytes(pdf)
# Deterministic vector facsimile from the exact same PDF text source. Native PDF rendering
# is browser-dependent; this readable sample is not a parser/OCR result or original-bank evidence.
y=52;svg=['<svg xmlns="http://www.w3.org/2000/svg" width="595" height="842" viewBox="0 0 595 842"><rect width="595" height="842" fill="white"/>']
for text,size in lines:
    svg.append(f'<text x="35" y="{y}" font-family="Arial,sans-serif" font-size="{size}" fill="#174e34">{escape(text)}</text>');y+=28 if size>=12 else 23
svg.append('</svg>');(OUT/'statement-synthetic.svg').write_text(''.join(svg),encoding='utf8')
print('Built synthetic JSON and private PDF/CSV/XLSX resources. No business integration executed.')
