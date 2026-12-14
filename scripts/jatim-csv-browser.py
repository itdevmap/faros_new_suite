"""Read-only actual Jatim history and confirmed mapping via existing owned login transport."""
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
source=(ROOT/'scripts/intake-recovery-browser.py').read_text(encoding='utf8')
source=source.replace('docs/evidence/intake-recovery/2026-12-11/browser','docs/evidence/panin-validation/2026-12-11/browser')
source=source.replace('tab=Riwayat&mode=operational&environment=Production','tab=Riwayat&mode=operational&environment=Production&q=6f42fb5c')
source=source.replace('length>=2','length>=1')
source=source.replace('document.body.textContent.includes("90a5e2a8")&&document.body.textContent.includes("fc2ce206")','document.body.textContent.includes("6f42fb5c")')
source=source.replace("check('actual_parser_outcomes_visible',any('completed' in r['parser'] for r in result['rows']) and any('failed' in r['parser'] for r in result['rows']))", "check('jatim_current_parser_completed',all('completed' in r['parser'] for r in result['rows']))\n check('jatim21_actual_validation100',cdp.js('(()=>{const r=document.querySelector(\"[data-scan-row]\");return r.querySelector(\"[data-parse-count]\").textContent.includes(\"21/21\") && r.querySelector(\"[data-validation-count]\").textContent.includes(\"13/13\") && r.querySelector(\"[data-validation-percent]\").textContent.includes(\"100%\")})()'))")
source=source.replace(" check('no_javascript_exceptions',not ERRORS)",""" cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
 cdp.js('document.querySelector("[data-scan-row]").scrollIntoView({block:"start"});window.scrollBy(0,-100);true');time.sleep(.3)
 shot=cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False});(OUT/'history-details.png').write_bytes(base64.b64decode(shot['data']))
 cdp.call('Page.navigate',{'url':URL+'/workspace/statements?tab=Spreadsheet%20Mapping&mode=operational&environment=Production&import_id=6f42fb5c-9ca0-4925-b5da-8f17fdfd2f96'})
 wait('!!document.getElementsByName("mapping[date_order]")[0] && document.querySelector("#premium-shell")?.dataset.ready==="true"')
 check('jatim_confirmed_date_order_persists',cdp.js('document.getElementsByName("mapping[date_order]")[0].value==="dmy"'))
 check('inventory_link_available',cdp.js('!![...document.querySelectorAll("a")].find(a=>a.textContent.includes("Inventaris Accepted"))'))
 check('no_javascript_exceptions',not ERRORS)""")
exec(compile(source,'<owned-jatim-csv-browser>','exec'),globals())
