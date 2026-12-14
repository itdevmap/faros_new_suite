from pathlib import Path
p=Path('faros-app/resources/views/workspace/pages/bank-consolidation.blade.php');s=p.read_text(encoding='utf-8');start=s.index('<details class="d2-filter-drawer"');end=s.index('</form></details>',start)+len('</form></details>');drawer=s[start:end];s=s[:start]+s[end:];marker='</div></header>\n<p class="d2-table-note">';assert marker in s;s=s.replace(marker,'</div></header>\n'+drawer+'\n<p class="d2-table-note">',1);p.write_text(s,encoding='utf-8')
p=Path('faros-app/public/css/bank-consolidation.css');s=p.read_text();s+='''
.d2-company-panel>.d2-filter-drawer{padding:0 13px;margin:0 0 3px}.d2-card header{padding-top:8px;padding-bottom:8px}.d2-followups a{padding:7px 2px}.d2-donut-panel{padding-bottom:10px}.d2-right .d2-table-note{line-height:1.35;font-size:9px;padding-bottom:7px}.d2-right{gap:10px}
''';p.write_text(s)
