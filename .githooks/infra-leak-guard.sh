#!/usr/bin/env bash
# Runs infra-leak-guard when it is installed on this machine. The guard and its
# pattern list live outside this public repo on purpose (the patterns name the
# private infrastructure they protect). Point INFRA_LEAK_GUARD at it if it is
# not in the default location. A missing guard blocks the commit or push, and
# NPM_SKIP_LEAK_GUARD=1 lets a machine without it through.
# Usage: infra-leak-guard.sh --pre-commit|--pre-push
set -euo pipefail
guard="${INFRA_LEAK_GUARD:-$HOME/Code/_tools/infra-leak-guard/infra-leak-guard}"
if [ ! -x "$guard" ]; then
  if [ "${NPM_SKIP_LEAK_GUARD:-}" = "1" ]; then
    echo "infra-leak-guard: not installed here, skipped (NPM_SKIP_LEAK_GUARD=1)" >&2
    exit 0
  fi
  echo "infra-leak-guard: not found at $guard. Install it, point INFRA_LEAK_GUARD at it," >&2
  echo "  or set NPM_SKIP_LEAK_GUARD=1 on a machine that never pushes to this repo's origin." >&2
  exit 1
fi
exec "$guard" "$@"
