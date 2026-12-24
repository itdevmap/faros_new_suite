"""Run final focused DB tests only AFTER the existing broad PHPUnit process exits."""
import ctypes
import json
import os
from pathlib import Path
import subprocess
import sys
import time
from ctypes import wintypes

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/closing/2026-12-17/automatic-01'
kernel = ctypes.windll.kernel32
kernel.OpenProcess.argtypes = [wintypes.DWORD, wintypes.BOOL, wintypes.DWORD]
kernel.OpenProcess.restype = wintypes.HANDLE
kernel.WaitForSingleObject.argtypes = [wintypes.HANDLE, wintypes.DWORD]
kernel.WaitForSingleObject.restype = wintypes.DWORD
kernel.CloseHandle.argtypes = [wintypes.HANDLE]
pid = int(sys.argv[1])
handle = kernel.OpenProcess(0x100000, False, pid)
if (OUT / 'closing-feature-final.xml').exists():
    raise RuntimeError('Final test evidence already exists')


def state(stage, **fields):
    (OUT / 'final-test-runner.json').write_text(json.dumps({'stage': stage, 'at': time.strftime('%Y-%m-%dT%H:%M:%S%z'), **fields}, indent=2), encoding='utf-8')


state('WAITING_FOR_BROAD_REGRESSION', broad_pid=pid, concurrent_db_suites=False)
if handle:
    while kernel.WaitForSingleObject(handle, 0) == 258:
        time.sleep(5)
    kernel.CloseHandle(handle)
state('WAITING_FOR_SCHEMA_READY', concurrent_db_suites=False)
while not (OUT / 'final-testing-schema-ready.json').exists():
    time.sleep(2)
state('FOCUSED_CLOSING_RUNNING', concurrent_db_suites=False)
env = dict(os.environ, FAROS_CLOSING_CAPTURE='1', FAROS_CLOSING_EVIDENCE_SUBDIR='automatic-01/final-fixtures')
with (OUT / 'closing-feature-final.txt').open('wb') as log:
    r = subprocess.run(['php', '-d', 'memory_limit=512M', 'vendor/phpunit/phpunit/phpunit', 'tests/Feature/ClosingReportTest.php', '--colors=never',
                        '--log-junit', str(OUT / 'closing-feature-final.xml')], cwd=ROOT / 'faros-app', env=env, stdout=log, stderr=subprocess.STDOUT)
if r.returncode:
    state('FOCUSED_CLOSING_FAILED', exit_code=r.returncode)
    sys.exit(r.returncode)
state('FINAL_BROWSER_RUNNING')
env = dict(os.environ, FAROS_CLOSING_EVIDENCE_SUBDIR='automatic-01', FAROS_CLOSING_BROWSER_REVISION='final')
with (OUT / 'browser-final-run.txt').open('wb') as log:
    r = subprocess.run([sys.executable, str(ROOT / 'scripts/closing-browser.py')], cwd=ROOT, env=env, stdout=log, stderr=subprocess.STDOUT)
state('FINAL_BROWSER_COMPLETE' if r.returncode == 0 else 'FINAL_BROWSER_FAILED', exit_code=r.returncode)
sys.exit(r.returncode)
