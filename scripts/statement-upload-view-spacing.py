from pathlib import Path
root=Path(__file__).resolve().parent.parent
for name in ['faros-app/resources/views/workspace/pages/statements.blade.php','faros-app/resources/views/workspace/operations/statements.blade.php']:
    p=root/name
    data=p.read_bytes()
    needle=b"@csrf@include('workspace.operations.upload-bank-account')"
    assert needle in data
    p.write_bytes(data.replace(needle,b"@csrf\n@include('workspace.operations.upload-bank-account')\n",1))
