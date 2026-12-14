from pathlib import Path
p=Path('faros-app/resources/views/workspace/pages/bank-consolidation.blade.php');s=p.read_text(encoding='utf-8')
while '@php(' in s:
 start=s.index('@php('); i=start+5; depth=1; quote=None; escape=False
 while depth:
  c=s[i]
  if quote:
   if escape: escape=False
   elif c=='\\':escape=True
   elif c==quote:quote=None
  elif c in ['"',"'"]:quote=c
  elif c=='(':depth+=1
  elif c==')':depth-=1
  i+=1
 s=s[:start]+'<?php '+s[start+5:i-1]+'; ?>'+s[i:]
p.write_text(s,encoding='utf-8')
