"""Validate this documentation package and its recorded read-only observations.

This is artifact verification, NOT an application/financial/UAT test suite.
"""
import hashlib
import json
import re
from datetime import datetime, timezone
from pathlib import Path
from urllib.parse import unquote

OUT = Path(__file__).resolve().parent
DOC = OUT.parent
ROOT = DOC.parents[1]
checks = []


def check(name, condition, details):
    checks.append({"check": name, "status": "PASS" if condition else "FAIL", "details": details})


def read(name):
    return json.loads((OUT / name).read_text(encoding="utf-8-sig"))


required = [
    "01-existing-system-audit.md", "02-dependency-impact-matrix.md", "03-multi-company-bank-architecture.md",
    "04-csv-import-completeness.md", "05-sap-data-source-mapping.md", "06-smart-matching-engine.md",
    "07-sap-recommendation-engine.md", "08-bank-ar-ap-workflow.md", "09-green-premium-ui-specification.md",
    "10-navigation-and-page-mapping.md", "11-role-approval-matrix.md", "12-snapshot-cutoff-design.md",
    "13-working-capital-integration.md", "14-performance-benchmark-plan.md", "15-regression-test-plan.md",
    "16-implementation-scope.md", "17-test-execution-report.md", "18-rollback-and-deployment.md",
]
check("all_18_required_documents", all((DOC / p).is_file() for p in required), required)
check("review_index_decisions_ownership", all((DOC / p).is_file() for p in ["README.md", "00-user-decisions.md", "PHASE_A_PLAN.md"]), "Review guide, decisions, scope/ownership/acceptance/rollback exist")

# Outputs are valid local link targets before full validation; overwritten below.
for p in ["verification-summary.json", "deliverable-files.json"]:
    if not (OUT / p).exists():
        (OUT / p).write_text("{}\n", encoding="utf-8")

bad = []
link_count = 0
for p in sorted(DOC.rglob("*")):
    if p.suffix not in {".md", ".html"}:
        continue
    txt = p.read_text(encoding="utf-8-sig")
    links = re.findall(r"\]\(([^)\n]+)\)", txt) if p.suffix == ".md" else re.findall(r'(?:href|src)="([^"]+)"', txt)
    for raw in links:
        target = unquote(raw.strip("<>"))
        if target.startswith(("http:", "https:", "mailto:", "#")):
            continue
        target = target.split("#", 1)[0]
        if not target:
            continue
        link_count += 1
        if not (p.parent / target).resolve().exists():
            bad.append({"file": p.relative_to(ROOT).as_posix(), "target": raw})
    if p.suffix == ".md":
        check("balanced_fences:" + p.name, txt.count("```") % 2 == 0, "Markdown fenced blocks paired")
check("local_document_and_image_links", not bad, {"checked": link_count, "broken": bad})

local = read("database-local.json")
testing = read("database-testing.json")
for env, data in [("local", local), ("testing", testing)]:
    check("read_only_db:" + env, data["transaction"] == "READ ONLY; rolled back after SELECT", "Metadata/aggregate observations, not business data mutation")
    check("migration_inventory:" + env, len(data["migrations"]) == 18, "18 applied migrations, no migration executed")
    check("audit_consistent_read:" + env, data["audit_readonly_verification"]["valid"], data["audit_readonly_verification"])
    check("trigger_visibility_caveat:" + env, "not evidence of absence" in data["trigger_visibility_note"], "No TRIGGER privilege: zero visible is not absence proof")

diag = read("parser-diagnostic.json")
c = diag["cases"]
check("diagnostic_no_db_queries", diag["db_queries"] == 0 and diag["pipeline_tested"] is False, "In-process synthetic parser/scorer only; no pipeline pass claim")
check("diagnostic_valid_1000_manual_auto", all(x.get("returned_records") == 1000 and x.get("rows_with_errors") == 0 and x.get("source_validation") is True for x in c[:2]), "Existing parser-only behavior")
check("diagnostic_invalid_manual_retained", c[2].get("returned_records") == 1000 and c[2].get("rows_with_errors") == 10 and c[2].get("source_validation") is False, "990+10 invalid dates retained in manual result; financial validation false")
check("diagnostic_auto_failure_recorded", c[3].get("safe_error_code") == "PARSER_DATE_AMBIGUOUS", "Expected observed V2 GAP, not successful completeness")
check("diagnostic_scorer_window_gap_recorded", c[4]["result"]["score"] == c[5]["result"]["score"] == 70, "Existing scorer does not enforce +/-7: V2 gap remains")
check("diagnostic_temp_input_removed", not (OUT / "synthetic-parser-input.csv").exists(), "Owned synthetic CSV cleaned; no actual file touched")

routes = read("routes.json")
catalog = (OUT / "phpunit-test-catalog.txt").read_text(encoding="utf-8-sig")
named_tests = sum(s.startswith(" - ") for s in catalog.splitlines())
check("routes_catalogue", len(routes) == 71, {"routes": len(routes), "endpoint_execution": False})
check("test_catalogue_not_execution", named_tests == 458, {"names_variants": named_tests, "suite_executed": False})
topic_text = (DOC / "15-regression-test-plan.md").read_text(encoding="utf-8")
topics = sorted(set(re.findall(r"V2-T\d{2}", topic_text)))
check("master_30_topics_planned", len(topics) == 30, {"topics": topics, "execution_status": "NOT_EXECUTED"})
check("public_health", read("health.json").get("status") == 200, "Anonymous GET /up only; no business health claim")
comparison = read("source-comparison.json")
check("runtime_reference_inventory_unchanged", comparison["differences"] == [], comparison)

decisions = (DOC / "00-user-decisions.md").read_text(encoding="utf-8")
check("all_six_user_decisions", all(s in decisions for s in ["SMA", "±7", "15.000", "10 pengguna", "harian", "bulanan", "batch"]), "User estimates, no benchmark claim")
check("phase_b_gate_retained", "PHASE B NOT STARTED" in (DOC / "16-implementation-scope.md").read_text(encoding="utf-8"), "Concrete B1 scope ready for approval, not already approved")

summary = {
    "generated_at_utc": datetime.now(timezone.utc).isoformat(),
    "display_timezone": "Asia/Jakarta", "phase_a": "AUDIT_DESIGN_DELIVERED",
    "phase_b": "NOT_STARTED_SCOPE_APPROVAL_PENDING",
    "artifact_verification": "PASS" if all(x["status"] == "PASS" for x in checks) else "FAIL",
    "checks": checks, "check_count": len(checks), "numbered_documents": len(required),
    "runtime_files_changed_by_task": 0, "schema_changes": 0, "sap_requests": 0,
    "application_suite_executed": False, "financial_uat_executed": False,
    "benchmark_executed": False, "fresh_authenticated_screenshots": 0,
    "known_gaps_remain": ["CSV auto-failure row inventory", "per-transaction current match status", "payment/JE candidate graph", "reservation-aware auto-match", "Command Center/tasks/coverage/batch", "verified DP/credit/composite history", "15k/10-user performance and real 13-company/60-account UAT"],
    "limitations": ["TRIGGER metadata invisible to runtime", "no new SAP/provider/Production verification", "reference/historical screenshots only", "catalogue and diagnostics are not full financial regression"],
}
(OUT / "verification-summary.json").write_text(json.dumps(summary, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
files = []
for p in sorted(DOC.rglob("*")):
    if p.is_file() and p.name != "deliverable-files.json" and "__pycache__" not in p.parts:
        files.append({"path": p.relative_to(ROOT).as_posix(), "bytes": p.stat().st_size,
                      "sha256": hashlib.sha256(p.read_bytes()).hexdigest()})
(OUT / "deliverable-files.json").write_text(json.dumps({"generated_at_utc": summary["generated_at_utc"], "files": files,
    "other_changed_files": ["docs/DECISION_LOG.md (append only)", "docs/HANDOVER_LOG.md (append only)"],
    "note": "Manifest excludes its own hash. Runtime/reference before/after hashes are separate."}, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
print(json.dumps({"artifact_verification": summary["artifact_verification"], "checks": len(checks), "documents": len(required), "links": link_count, "failed": [x for x in checks if x["status"] == "FAIL"]}, ensure_ascii=False))
raise SystemExit(0 if summary["artifact_verification"] == "PASS" else 1)
