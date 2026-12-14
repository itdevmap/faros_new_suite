from pathlib import Path
p=Path('faros-app/resources/views/workspace/pages/bank-consolidation.blade.php');s=p.read_text(encoding='utf-8').replace('<input type="hidden" name="environment"', '@if(!empty($data[\'issue\']))<input type="hidden" name="issue" value="{{ $data[\'issue\'] }}">@endif<input type="hidden" name="environment"',1)
s=s.replace('COA bersama tidak dijumlah ganda.</p>',"COA bersama tidak dijumlah ganda. Selisih hanya dari pasangan lengkap; bukan pengurangan subtotal dengan cakupan berbeda. @if(($group['difference_known']??0)>0) Bank berpasangan {{ $money($group['paired_bank']??null) }} − GL berpasangan {{ $money($group['paired_gl']??null) }} = {{ $money($group['difference']) }}.@endif</p>")
s=s.replace('</ul></div></section>', '</ul></div><p class="d2-table-note">Valid = bank terbukti dan GL sesuai. Bank approved dengan selisih / GL belum lengkap masuk review.</p></section>',1)
s=s.replace("{{ $counts[$key] }} / {{ $n }}", "{{ $model?$counts[$key]:'—' }} / {{ $model?$n:'—' }}")
p.write_text(s,encoding='utf-8')
