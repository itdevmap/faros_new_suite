"""Reuse owned read-only login transport, checking the repaired actual history and date selector."""
from pathlib import Path
import os
ROOT=Path(__file__).resolve().parent.parent
source=(ROOT/'scripts/intake-recovery-browser.py').read_text(encoding='utf8')
source=source.replace("docs/evidence/intake-recovery/2026-12-11/browser","docs/evidence/csv-validation-repair/2026-12-11/browser")
content_stage=os.environ.get('FAROS_UI_QA_STAGE')=='bank-csv-content'
confirmed_account4=os.environ.get('FAROS_UI_QA_STAGE') in ('account4-confirmed','bank-csv-content')
if confirmed_account4:
 source=source.replace('csv-validation-repair/2026-12-11/browser','csv-validation-repair/2026-12-11/browser-account4-confirmed')
if content_stage:
 source=source.replace('docs/evidence/csv-validation-repair/2026-12-11/browser-account4-confirmed','docs/evidence/bank-csv-content/2026-12-11/browser')
source=source.replace("check('actual_parser_outcomes_visible',any('completed' in r['parser'] for r in result['rows']) and any('failed' in r['parser'] for r in result['rows']))", "check('both_current_parsers_completed',all('completed' in r['parser'] for r in result['rows']))\n check('account3_actual_validation100',cdp.js('(()=>{const r=[...document.querySelectorAll(\"[data-scan-row]\")].find(r=>r.textContent.includes(\"fc2ce206\"));return r.querySelector(\"[data-parse-percent]\").textContent.includes(\"100%\") && r.querySelector(\"[data-validation-percent]\").textContent.includes(\"100%\")})()'))")
source=source.replace(" for label,w,h in", " check('account4_updated_seven_row_inventory',cdp.js('(()=>{const r=[...document.querySelectorAll(\"[data-scan-row]\")].find(r=>r.textContent.includes(\"90a5e2a8\"));return r.querySelector(\"[data-parse-count]\").textContent.includes(\"7/7\") && r.querySelector(\"[data-validation-count]\").textContent.includes(\"9/13\")})()'))\n for label,w,h in")
source=source.replace(" check('no_javascript_exceptions',not ERRORS)", """ cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
 cdp.js('document.querySelector(\"[data-scan-row]\").scrollIntoView({block:\"start\"});window.scrollBy(0,-80);true');time.sleep(.3)
 shot=cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False});(OUT/'history-details.png').write_bytes(base64.b64decode(shot['data']))
 cdp.call('Page.navigate',{'url':URL+'/workspace/statements?tab=Spreadsheet%20Mapping&mode=operational&environment=Production&import_id=fc2ce206-897e-4abf-a365-4733644ada3d'})
 wait('!!document.getElementsByName(\"mapping[date_order]\")[0] && document.querySelector(\"#premium-shell\")?.dataset.ready===\"true\"')
 check('confirmed_date_order_persists_in_review',cdp.js('document.getElementsByName(\"mapping[date_order]\")[0].value===\"dmy\"'))
 check('auto_and_three_explicit_orders_available',cdp.js('document.getElementsByName(\"mapping[date_order]\")[0].options.length===4'))
 check('new_inventory_link_remains_available',cdp.js('!![...document.querySelectorAll(\"a\")].find(a=>a.textContent.includes(\"Inventaris Accepted\"))'))
 check('no_javascript_exceptions',not ERRORS)""")
source=source.replace("except Exception as error:\n result['failure']", "except Exception as error:\n if cdp:\n  try:result['failure_page']=json.loads(cdp.js('JSON.stringify({path:location.pathname,title:document.title,heading:document.querySelector(\"h1\")?.textContent,selects:[...document.querySelectorAll(\"select\")].map(e=>e.name),shell:document.querySelector(\"#premium-shell\")?.dataset.ready})'))\n  except Exception:pass\n result['failure']")
if confirmed_account4:
 source=source.replace('includes("9/13")','includes("12/13")' if content_stage else 'includes("11/13")')
 source=source.replace(" check('no_javascript_exceptions',not ERRORS)",""" cdp.call('Page.navigate',{'url':URL+'/workspace/statements?tab=Spreadsheet%20Mapping&mode=operational&environment=Production&import_id=90a5e2a8-edb3-4c44-a464-62ba166653bf'})
 wait('!!document.getElementsByName("mapping[date_order]")[0] && document.querySelector("#premium-shell")?.dataset.ready==="true"')
 check('account4_confirmed_date_order_persists',cdp.js('document.getElementsByName("mapping[date_order]")[0].value==="dmy"'))
 check('no_javascript_exceptions',not ERRORS)""")
if content_stage:
 source=source.replace(" for label,w,h in", " check('bank_export_content_valid_period_separate',cdp.js('(()=>{const r=[...document.querySelectorAll(\"[data-scan-row]\")].find(r=>r.textContent.includes(\"90a5e2a8\"));return r.querySelector(\"[data-validation-state]\").textContent.includes(\"Isi transaksi valid; periode ekspor belum tercatat\") && r.querySelector(\"[data-submission-state]\").textContent.includes(\"cakupan periode ekspor belum terkonfirmasi\")})()'))\n for label,w,h in")
exec(compile(source,'<owned-csv-validation-browser>','exec'),globals())
