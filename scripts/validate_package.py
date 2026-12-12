from pathlib import Path
import json
root=Path(__file__).resolve().parent.parent
design=root/'faros-app/tests/Fixtures/design'
assert (root/'00_START_HERE/README.md').exists()
assert (root/'docs/prompts/MASTER_CODEX_PROMPT.md').exists()
assert len(list((root/'docs/phases').glob('PHASE_*.md'))) == 13
assert len(list((root/'docs/prompts').glob('PROMPT_PHASE_*.md'))) == 13
assert len(list((root/'assets/ui').glob('*.png'))) >= 6
s=json.loads((design/'data/scenarios.json').read_text(encoding='utf-8'))
assert len(s)==150 and len({x['scenario_id'] for x in s})==150
from collections import Counter
assert Counter(x['module'] for x in s)=={'bank':45,'ar':45,'ap':45,'integration':15}
print('PASS: docs, images, phase prompts, and 150 scenario catalog')

# V0.2 theme and weekly budget checks
assert (root/'docs/UI_DESIGN_TOKENS.md').exists()
assert (root/'docs/architecture/WEEKLY_BUDGET_DESIGN.md').exists()
assert (root/'assets/ui/08-working-capital-weekly-budget-light-green.png').exists()
assert (root/'assets/ui/09-working-capital-budget-detail-light-green.png').exists()
w=json.loads((design/'data/working_capital_weekly_budget.json').read_text(encoding='utf-8'))
assert len(w['weeks']) >= 4
assert w['weeks'][0]['week_id']=='2026-W46' and w['weeks'][0]['actual_ar'] is not None
assert all(x['actual_ar'] is None and x['actual_ap'] is None for x in w['weeks'][1:])
assert all(x['projected_ending_balance']==x['beginning_balance']+x['planned_ar']-x['planned_ap']+x['funding'] for x in w['weeks'])
assert all(x['beginning_balance']==w['weeks'][i-1]['projected_ending_balance'] for i,x in enumerate(w['weeks']) if i>0)
css=(design/'public/style.css').read_text(encoding='utf-8')
assert '--bg:#f1faf4' in css and '--navy:#164b3b' in css
app=(design/'public/app.js').read_text(encoding='utf-8')
for label in ['Budget Mingguan','Budget vs Actual','Funding Holding','Rencana AR','Rencana AP']:
 assert label in app
print('PASS: mint theme, weekly budget fixture, 5-week roll-forward and document references')
