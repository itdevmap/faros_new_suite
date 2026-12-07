"""Generate marked synthetic parser fixtures without changing accepted UI fixtures."""
from pathlib import Path
import subprocess
import json
import zipfile
from xml.sax.saxutils import escape

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'faros-app/resources/fixtures/parsing'
OUT.mkdir(parents=True, exist_ok=True)
lines = ['FAROS SYNTHETIC STATEMENT - TEST ONLY', 'Account: QA00001234', 'Currency: IDR',
         'Period Start: 2026-11-01', 'Period End: 2026-11-02', 'Opening Balance: 1000000',
         'Closing Balance: 900000', '2026-11-01 REF01 TEST RECEIPT 0 200000 1200000',
         '2026-11-02 REF02 TEST PAYMENT 300000 0 900000']
(OUT / 'statement-valid.csv').write_text('\n'.join('#' + s for s in lines[:7]) +
    '\nDate,Reference,Description,Debit,Credit,Balance\n2026-11-01,REF01,TEST RECEIPT,0,200000,1200000\n2026-11-02,REF02,TEST PAYMENT,300000,0,900000\n', encoding='utf8')


def pdf(objects, path):
    data = b'%PDF-1.4\n'
    offsets = [0]
    for i, obj in enumerate(objects, 1):
        offsets.append(len(data))
        data += str(i).encode() + b' 0 obj\n' + obj + b'\nendobj\n'
    xref = len(data)
    data += b'xref\n0 ' + str(len(offsets)).encode() + b'\n0000000000 65535 f \n'
    for offset in offsets[1:]:
        data += f'{offset:010d} 00000 n \n'.encode()
    data += b'trailer\n<< /Size ' + str(len(offsets)).encode() + b' /Root 1 0 R >>\nstartxref\n' + str(xref).encode() + b'\n%%EOF\n'
    path.write_bytes(data)


content = ('BT /F1 12 Tf 35 790 Td 23 TL ' + ' '.join('(' + s + ') Tj T*' for s in lines) + ' ET').encode()
pdf([b'<< /Type /Catalog /Pages 2 0 R >>', b'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
     b'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
     b'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
     b'<< /Length ' + str(len(content)).encode() + b' >>\nstream\n' + content + b'\nendstream'], OUT / 'statement-valid.pdf')

# Draw our own synthetic text; no user image is read or edited.
ps = "Add-Type -AssemblyName System.Drawing;"
ps += "$b=[System.Drawing.Bitmap]::new(1800,1000);$g=[System.Drawing.Graphics]::FromImage($b);$g.Clear([System.Drawing.Color]::White);"
ps += "$g.TextRenderingHint=[System.Drawing.Text.TextRenderingHint]::AntiAliasGridFit;$font=[System.Drawing.Font]::new('Consolas',34,[System.Drawing.FontStyle]::Regular,[System.Drawing.GraphicsUnit]::Pixel);"
ps += "$lines=ConvertFrom-Json '" + json.dumps(lines).replace("'", "''") + "';"
ps += "$y=40;foreach($line in $lines){$g.DrawString($line,$font,[System.Drawing.Brushes]::Black,40,$y);$y+=85};"
ps += "$b.Save('" + str(OUT / 'statement-scan.jpg').replace("'", "''") + "',[System.Drawing.Imaging.ImageFormat]::Jpeg);$font.Dispose();$g.Dispose();$b.Dispose();"
result = subprocess.run(['powershell', '-NoProfile', '-NonInteractive', '-Command', ps], capture_output=True, text=True, creationflags=subprocess.CREATE_NO_WINDOW)
if result.returncode:
    raise RuntimeError('Synthetic raster fixture generation failed')
image = (OUT / 'statement-scan.jpg').read_bytes()
paint = b'q 600 0 0 333.333 0 0 cm /Im0 Do Q'
pdf([b'<< /Type /Catalog /Pages 2 0 R >>', b'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
     b'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 600 333.333] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>',
     b'<< /Type /XObject /Subtype /Image /Width 1800 /Height 1000 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' + str(len(image)).encode() + b' >>\nstream\n' + image + b'\nendstream',
     b'<< /Length ' + str(len(paint)).encode() + b' >>\nstream\n' + paint + b'\nendstream'], OUT / 'statement-scan.pdf')

rows = []
for n, text in enumerate(lines[:7], 1):
    rows.append(f'<row r="{n}"><c r="A{n}" t="inlineStr"><is><t>{escape(text)}</t></is></c></row>')
values = [['Date', 'Reference', 'Description', 'Debit', 'Credit', 'Balance'],
          ['2026-11-01', 'REF01', 'TEST RECEIPT', '0', '200000', '1200000'],
          ['2026-11-02', 'REF02', 'TEST PAYMENT', '300000', '0', '900000']]
for n, row in enumerate(values, 8):
    cells = ''.join(f'<c r="{chr(65+i)}{n}" t="inlineStr"><is><t>{escape(v)}</t></is></c>' if i < 3 or n == 8 else f'<c r="{chr(65+i)}{n}"><v>{v}</v></c>' for i, v in enumerate(row))
    rows.append('<row r="' + str(n) + '">' + cells + '</row>')
with zipfile.ZipFile(OUT / 'statement-valid.xlsx', 'w', zipfile.ZIP_DEFLATED) as z:
    z.writestr('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>')
    z.writestr('_rels/.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>')
    z.writestr('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Statement" sheetId="1" r:id="rId1"/></sheets></workbook>')
    z.writestr('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>')
    z.writestr('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' + ''.join(rows) + '</sheetData></worksheet>')
print(json.dumps({'generated': [p.name for p in OUT.iterdir()], 'marked': 'synthetic Testing only'}))
