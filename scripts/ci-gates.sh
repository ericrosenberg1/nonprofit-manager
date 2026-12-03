#!/usr/bin/env bash
# Local gates. Replaces .github/workflows/ci.yml (GitHub Actions retired
# 2026-09-03). Run by .githooks/pre-push, or by hand: scripts/ci-gates.sh
set -euo pipefail
cd "$(dirname "$0")/.."

echo "==> php -l (syntax)"
find . -name "*.php" -not -path "./vendor/*" -not -path "./node_modules/*" -print0 | xargs -0 -n1 php -l

echo "==> unit tests"
ran=0
for t in tests/test-*.php; do
  [ -e "$t" ] || continue
  ran=$((ran + 1))
  php "$t" > /tmp/npmp-free-gate.$$ 2>&1 || { cat /tmp/npmp-free-gate.$$; rm -f /tmp/npmp-free-gate.$$; echo "FAILED: $t"; exit 1; }
  tail -1 /tmp/npmp-free-gate.$$ | sed "s|^|  $(basename "$t"): |"
  rm -f /tmp/npmp-free-gate.$$
done
[ "$ran" -gt 0 ] || { echo "FAILED: no tests/test-*.php found"; exit 1; }
echo "  $ran test files passed"

echo "==> release lockstep"
# This checkout is always the free side, since its tree is the one being
# pushed. PRO_DIR and SITE_DIR pick the others (see check-lockstep.sh).
if [ -n "${FREE_DIR:-}" ] && [ "$(cd "$FREE_DIR" 2>/dev/null && pwd)" != "$PWD" ]; then
  echo "  note: FREE_DIR=$FREE_DIR ignored, the gate checks this checkout ($PWD)"
fi
FREE_DIR="$PWD" scripts/check-lockstep.sh

echo "==> gates passed"
