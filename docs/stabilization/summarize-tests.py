"""Record only testcase metadata from a local PHPUnit JUnit artifact."""
import argparse
from collections import Counter
import csv
import json
from pathlib import Path
import xml.etree.ElementTree as ET

parser = argparse.ArgumentParser()
parser.add_argument('junit', type=Path)
parser.add_argument('name', choices=('regression', 'scanner', 'focused', 'compatibility', 'retest', 'ui', 'snapshot', 'verified'))
parser.add_argument('--replace', action='append', default=[], type=Path, help='Rerun artifact with a subset of the same cases.')
args = parser.parse_args()
root = Path(__file__).resolve().parents[2]
output = root / 'docs' / 'stabilization'
def cases(junit):
    for node in ET.parse(junit).iter('testcase'):
        outcome = next((key for key in ('error', 'failure', 'skipped') if node.find(key) is not None), 'pass')
        filename = node.get('file')
        source = None
        if filename:
            try:
                source = Path(filename).relative_to(root).as_posix()
            except ValueError:
                pass
        yield {'class': node.get('class'), 'case': node.get('name'), 'status': outcome,
               'assertions': int(node.get('assertions', '0')), 'seconds': float(node.get('time', '0')),
               'source': source, 'run': junit.name}

results = {(row['class'], row['case']): row for row in cases(args.junit)}
for replace in args.replace:
    for row in cases(replace):
        key = (row['class'], row['case'])
        if key not in results:
            raise SystemExit(f'Rerun testcase {key[0]}::{key[1]} was outside the regression scope.')
        results[key] = row
rows = list(results.values())
if not rows:
    raise SystemExit('The JUnit artifact contains no testcase results.')

with (output / f'{args.name}-cases.csv').open('w', encoding='utf-8', newline='') as stream:
    writer = csv.DictWriter(stream, fieldnames=rows[0].keys())
    writer.writeheader()
    writer.writerows(rows)
summary = {'cases': len(rows), 'assertions': sum(row['assertions'] for row in rows),
           'seconds': round(sum(row['seconds'] for row in rows), 3),
           'counts': dict(Counter(row['status'] for row in rows)),
           'nonpassing': [{k: row[k] for k in ('class', 'case', 'status')} for row in rows if row['status'] != 'pass']}
(output / f'{args.name}-summary.json').write_text(json.dumps(summary, indent=2) + '\n', encoding='utf-8')
print(json.dumps({k: v for k, v in summary.items() if k != 'nonpassing'}))
