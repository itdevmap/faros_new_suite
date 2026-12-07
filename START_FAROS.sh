#!/usr/bin/env sh
set -eu
cd "$(dirname "$0")"
if command -v php >/dev/null 2>&1; then
  echo 'Open http://127.0.0.1:8765 (demo only)'
  php -S 127.0.0.1:8765 -t demo/public demo/public/index.php
elif command -v node >/dev/null 2>&1; then
  echo 'Open http://127.0.0.1:8765 (demo only)'
  node scripts/demo-server.cjs
else
  echo 'Please install PHP or Node.js to view the local demo.' >&2;exit 1
fi
