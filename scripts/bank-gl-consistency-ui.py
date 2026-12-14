from pathlib import Path
p=Path(__file__).resolve().parent.parent/'faros-app/resources/views/workspace/pages/bank-summary.blade.php'
s=p.read_text(encoding='utf8')
s=s.replace('<h2>Bank-to-GL Difference</h2>','<h2>Selisih Mutasi Neto Bank–GL</h2>')
s=s.replace("'cutoff'=>$bd['comparison']['window'][1]","'cutoff'=>$cutoff")
s=s.replace("<p>Mutasi neto {{ $bwindow($bd['comparison']['window']) }}</p>","<p>Mutasi neto {{ $bwindow($bd['comparison']['window']) }}</p><small>Rekening {{ $account->bank_code }} · ••••{{ $account->last_four }} · {{ $bd['currency'] }}; bukan selisih saldo akhir</small>")
p.write_text(s,encoding='utf8')
p=p.parent/'bank-balance-overview.blade.php';s=p.read_text(encoding='utf8')
s=s.replace('<tr data-balance-account="{{ $row[\'id\'] }}">','<tr data-balance-account="{{ $row[\'id\'] }}" data-balance-statement="{{ $row[\'statement_id\']??\'\' }}">')
p.write_text(s,encoding='utf8')
