"""Run only directly affected suites, sequentially, with per-suite durable evidence."""
from pathlib import Path
import argparse, datetime, json, shutil, subprocess, time, xml.etree.ElementTree as ET
ROOT=Path(__file__).resolve().parent.parent;APP=ROOT/'faros-app'
OUT=ROOT/'docs/evidence/faros-v2-performance/2026-12-12/implementation/regression-final';OUT.mkdir(parents=True,exist_ok=True)
classes=['SapRuntimeHeartbeatTest','SapWorkerLauncherTest','SapWorkerMemoryTest','SapEndpointPolicyTest','ManagedJobLeaseTest','ManagedWorkerSupervisorTest','PerformanceTelemetryTest','SapWorkerControlTest','BankDisplayReadScopeTest','BankGlAsyncDisplayTest','SessionRecoveryTest','SnapshotReadBudgetTest','BankGlAnalysisTest','BankBalanceOverviewTest','BankWorkspaceSummaryTest','BankScopedSourceReadTest','BankGlOpeningEvidenceTest','BankMultipleAllocationTest','BankApprovalHandoffTest','ManualBankCandidateReviewV2Test','BankPhase06Test','SapBankGlTest','SapProductionTest','SapAdaptivePaginationTest','ArSourceCoverageTest','ApSourceCoverageTest','CashConsolidationTest','IntakeWorkerControlTest','IntakeIntegrityPhase08Test','SecurityPhase02Test','SapPhase03Test']
results=[]
parser=argparse.ArgumentParser();parser.add_argument('--only',nargs='+');args=parser.parse_args()
if args.only:
    assert set(args.only)<=set(classes);classes=args.only
    if (OUT/'progress.json').exists():results=json.loads((OUT/'progress.json').read_text(encoding='utf8'))['results']
for name in classes:
    paths=list((APP/'tests').rglob(name+'.php'));assert len(paths)==1,name
    started=time.monotonic();xml=OUT/(name+'.xml')
    command=[shutil.which('php'),'-d','memory_limit=512M','-d','display_errors=1','vendor/phpunit/phpunit/phpunit',str(paths[0].relative_to(APP)),'--colors=never','--log-junit='+str(xml)]
    run=subprocess.run(command,cwd=APP,capture_output=True,text=True,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
    (OUT/(name+'.log')).write_text(run.stdout+'\n'+run.stderr,encoding='utf8')
    item={'class':name,'seconds':round(time.monotonic()-started,3),'exit_code':run.returncode}
    if run.returncode==0:
        cases=list(ET.parse(xml).iter('testcase'));item.update(tests=len(cases),assertions=sum(int(c.attrib.get('assertions',0)) for c in cases))
    results=[r for r in results if r['class']!=name];results.append(item);(OUT/'progress.json').write_text(json.dumps({'at_utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'results':results},indent=2),encoding='utf8')
    print(json.dumps(item),flush=True)
    if run.returncode:raise SystemExit(run.returncode)
print(json.dumps({'completed_suites':len(results),'tests':sum(r['tests'] for r in results),'assertions':sum(r['assertions'] for r in results)}),flush=True)
