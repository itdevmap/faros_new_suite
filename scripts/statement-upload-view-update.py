from pathlib import Path
import re

root = Path(__file__).resolve().parent.parent
for name in ['faros-app/resources/views/workspace/pages/statements.blade.php', 'faros-app/resources/views/workspace/operations/statements.blade.php']:
    p = root / name
    original = p.read_bytes()
    updated, count = re.subn(rb'<label class="ops-field">Akun bank<select.*?</select></label>', b"@include('workspace.operations.upload-bank-account')", original, count=1)
    assert count == 1
    updated, count = re.subn(rb'@if\(\$uploadAccounts->isEmpty\(\)\)<p class="ops-empty">.*?</p>@endif', b'', updated, count=1)
    assert count == 1
    p.write_bytes(updated)
