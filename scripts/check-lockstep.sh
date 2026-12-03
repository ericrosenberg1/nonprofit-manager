#!/usr/bin/env bash
#
# Nonprofit Manager ships as one product across three repos and three release
# channels. Nothing used to check that they agreed, and they silently drifted:
# a version bump that skipped the licensing changelog erased 2026.09.9 from the
# notes customers read in their update screen.
#
# This is that check. Run by .githooks/pre-push in each repo, or by hand:
#   scripts/check-lockstep.sh
#
# It compares the working tree of each checkout. FREE_DIR, PRO_DIR, and
# SITE_DIR pick the checkouts. An unset variable falls back to the sibling path
# (Pro next to free, the site inside free), then to the standard checkout on
# Eric's Mac (~/Code/nonprofit-manager, ~/Code/nonprofit-manager-pro,
# ~/Code/nonprofit-manager/nonprofit-manager-site), so a push from a worktree
# under ~/Code/npm-wt/ still checks all three. A repo it can't find is a FAIL.
# On a machine with only one repo, NPM_ALLOW_MISSING_REPOS=1 turns that FAIL
# into a skip. A variable that names a folder with no repo always fails.

set -uo pipefail

# git exports GIT_DIR (and friends) to a pre-push hook, and with GIT_DIR set every
# `git -C <other repo>` below would read the pushing repo instead.
unset $(git rev-parse --local-env-vars 2>/dev/null)

fail=0
note() { printf '  %s\n' "$*"; }
ok()   { printf '  ok    %s\n' "$*"; }
bad()  { printf '  FAIL  %s\n' "$*"; fail=1; }

# locate <marker file> <variable value> <candidate>...
# Prints the variable's folder when set (or nothing if it lacks the marker),
# otherwise the first candidate that holds the marker file.
locate() {
  local marker="$1" given="$2" d
  shift 2
  if [ -n "$given" ]; then
    [ -f "$given/$marker" ] && (cd "$given" && pwd)
    return
  fi
  for d in "$@"; do
    if [ -n "$d" ] && [ -f "$d/$marker" ]; then (cd "$d" && pwd); return; fi
  done
}
# main_of <dir>: the main checkout behind a worktree, from git's common dir.
main_of() {
  local c
  c=$(git -C "$1" rev-parse --path-format=absolute --git-common-dir 2>/dev/null) || return 0
  [ "$(basename "$c")" = ".git" ] && dirname "$c"
}
# missing <label> <variable name>: a repo that isn't here fails, unless allowed.
missing() {
  if [ "${NPM_ALLOW_MISSING_REPOS:-}" = "1" ]; then
    note "skip: $1 not found (NPM_ALLOW_MISSING_REPOS=1)"
  else
    bad "$1 not found. Set $2 to its checkout, or NPM_ALLOW_MISSING_REPOS=1 on a machine without it"
  fi
}
# where <label> <dir>: name the checkout and commit we compare, and say when
# it is behind its upstream, since a stale sibling fails the check.
where() {
  local behind up
  up=$(git -C "$2" rev-parse --abbrev-ref '@{upstream}' 2>/dev/null)
  behind=$([ -n "$up" ] && git -C "$2" rev-list --count "HEAD..$up" 2>/dev/null)
  printf '  using %-5s %s (%s %s%s)\n' "$1" "$2" "$(git -C "$2" rev-parse --abbrev-ref HEAD 2>/dev/null)" \
    "$(git -C "$2" rev-parse --short HEAD 2>/dev/null)" "${behind:+, $behind behind $up}"
  if [ -n "$behind" ] && [ "$behind" -gt 0 ]; then
    echo "  WARN  that $1 checkout is $behind commits behind $up, so its version may be old."
    echo "        Pull it, or set $3 to a current worktree of $1."
  fi
}

# version_month <dir> <file> <version>
# A version is YYYY.MM.N: the month we set it, and N restarts at 1 each month. On
# 2026-12-02 we shipped 2026.11.32 and Eric corrected it: that release should have
# been 2026.12.1. So a version whose month differs from the month of the commit that
# set it fails, and so does an N above 1 with no earlier tag in that month. An
# uncommitted bump counts as set today (NPM_TODAY=YYYY-MM-DD overrides today in tests).
MONTH_RULE_EXEMPT="2026.11.32"
version_month() {
  local dir="$1" file="$2" ver="$3" y m n set_on set_y set_m want earlier t tn
  if [ "$ver" = "$MONTH_RULE_EXEMPT" ]; then
    note "version month: $ver shipped before this rule. The next release is 2026.12.1 or that month's .1"
    return
  fi
  if ! [[ "$ver" =~ ^([0-9]{4})\.([0-9]{1,2})\.([0-9]+)(\.[0-9]+)?$ ]]; then
    bad "version $ver is not YYYY.MM.N"
    return
  fi
  y="${BASH_REMATCH[1]}" m="$((10#${BASH_REMATCH[2]}))" n="$((10#${BASH_REMATCH[3]}))"
  set_on=$(git -C "$dir" log -1 --format=%cs -G"Version:[[:space:]]*${ver//./\\.}[[:space:]]*\$" -- "$file" 2>/dev/null)
  if [ -z "$set_on" ] || ! git -C "$dir" diff --quiet HEAD -- "$file" 2>/dev/null; then
    set_on="${NPM_TODAY:-$(date +%Y-%m-%d)}"
  fi
  set_y="${set_on:0:4}" set_m="$((10#${set_on:5:2}))"
  want=$(printf '%04d.%02d' "$set_y" "$set_m")
  if [ "$y" != "$set_y" ] || [ "$m" != "$set_m" ]; then
    bad "version $ver names another month. We set it on $set_on, so it is $want.N, and the first release of a month is $want.1"
    return
  fi
  if [ "$n" -gt 1 ] && git -C "$dir" rev-parse --git-dir >/dev/null 2>&1; then
    earlier=""
    for t in $(git -C "$dir" tag -l "v$y.$m.*" "v$y.$(printf '%02d' "$m").*" 2>/dev/null); do
      tn="${t##*.}"
      [[ "$tn" =~ ^[0-9]+$ ]] && [ "$((10#$tn))" -lt "$n" ] && earlier="$t"
    done
    if [ -z "$earlier" ]; then
      bad "version $ver is the first release tagged in $want, and the first release of a month is $want.1"
      return
    fi
  fi
  ok "version month matches the month we set it ($ver, set $set_on)"
}

given_free="${FREE_DIR:-}" given_pro="${PRO_DIR:-}" given_site="${SITE_DIR:-}"
FREE_DIR="$(locate nonprofit-manager.php "${FREE_DIR:-}" "$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)" "$HOME/Code/nonprofit-manager")"
free_main="$([ -n "$FREE_DIR" ] && main_of "$FREE_DIR")"
PRO_DIR="$(locate nonprofit-manager-pro.php "${PRO_DIR:-}" "${FREE_DIR:+$(dirname "$FREE_DIR")/nonprofit-manager-pro}" "${free_main:+$(dirname "$free_main")/nonprofit-manager-pro}" "$HOME/Code/nonprofit-manager-pro")"
SITE_DIR="$(locate src/pages/api/license/version.ts "${SITE_DIR:-}" "${FREE_DIR:+$FREE_DIR/nonprofit-manager-site}" "${free_main:+$free_main/nonprofit-manager-site}" "$HOME/Code/nonprofit-manager/nonprofit-manager-site")"

echo "==> version lockstep"
[ -n "$given_free" ] && [ -z "$FREE_DIR" ] && bad "FREE_DIR=$given_free holds no nonprofit-manager.php"
[ -n "$given_pro" ] && [ -z "$PRO_DIR" ] && bad "PRO_DIR=$given_pro holds no nonprofit-manager-pro.php"
[ -n "$given_site" ] && [ -z "$SITE_DIR" ] && bad "SITE_DIR=$given_site holds no src/pages/api/license/version.ts"
[ -n "$FREE_DIR" ] && where free "$FREE_DIR" FREE_DIR
[ -n "$PRO_DIR" ] && where Pro "$PRO_DIR" PRO_DIR
[ -n "$SITE_DIR" ] && where site "$SITE_DIR" SITE_DIR

free_ver=""
free_tag=""
if [ -n "$FREE_DIR" ]; then
  free_ver=$(grep -m1 -E '^\s*\*\s*Version:' "$FREE_DIR/nonprofit-manager.php" | sed -E 's/.*Version:[[:space:]]*//' | tr -d '[:space:]')
  free_tag=$(grep -m1 -i 'Stable tag' "$FREE_DIR/readme.txt" | sed -E 's/.*[Ss]table tag:[[:space:]]*//' | tr -d '[:space:]')
  if [ -z "$free_ver" ]; then
    bad "can't read the Version: line in $FREE_DIR/nonprofit-manager.php"
  elif [ "$free_ver" = "$free_tag" ]; then
    ok "free plugin header and readme Stable tag agree ($free_ver)"
    version_month "$FREE_DIR" nonprofit-manager.php "$free_ver"
  else
    bad "free header ($free_ver) != readme Stable tag ($free_tag)"
  fi
else
  missing "free plugin" FREE_DIR
fi

pro_ver=""
if [ -n "$PRO_DIR" ]; then
  pro_hdr=$(grep -m1 -E '^\s*\*\s*Version:' "$PRO_DIR/nonprofit-manager-pro.php" | sed -E 's/.*Version:[[:space:]]*//' | tr -d '[:space:]')
  pro_const=$(grep -m1 "define( 'NPMP_PRO_VERSION'" "$PRO_DIR/nonprofit-manager-pro.php" | sed -E "s/.*'NPMP_PRO_VERSION',[[:space:]]*'([^']+)'.*/\1/")
  pro_ver="$pro_hdr"
  if [ -z "$pro_hdr" ]; then
    bad "can't read the Version: line in $PRO_DIR/nonprofit-manager-pro.php"
  elif [ "$pro_hdr" = "$pro_const" ]; then
    ok "Pro header and NPMP_PRO_VERSION agree ($pro_ver)"
  else
    bad "Pro header ($pro_hdr) != NPMP_PRO_VERSION ($pro_const)"
  fi

  # Pro refuses to load against a free plugin older than this floor, so a floor
  # above the shipping free version would disable Pro on a correct install.
  floor=$(grep -m1 "define( 'NPMP_PRO_MIN_FREE_VERSION'" "$PRO_DIR/nonprofit-manager-pro.php" | sed -E "s/.*'NPMP_PRO_MIN_FREE_VERSION',[[:space:]]*'([^']+)'.*/\1/")
  if [ -n "$free_ver" ] && [ -n "$floor" ]; then
    if [ "$(printf '%s\n%s\n' "$floor" "$free_ver" | sort -V | head -1)" = "$floor" ]; then
      ok "Pro's minimum free version ($floor) is satisfied by free $free_ver"
    else
      bad "Pro requires free >= $floor but free is $free_ver, Pro would switch itself off"
    fi
  fi
else
  missing "Pro plugin" PRO_DIR
fi

if [ -n "$free_ver" ] && [ -n "$pro_ver" ]; then
  if [ "$free_ver" = "$pro_ver" ]; then
    ok "free and Pro are in lockstep ($free_ver)"
  else
    bad "free ($free_ver) and Pro ($pro_ver) are NOT in lockstep"
  fi
fi

VER_TS="$SITE_DIR/src/pages/api/license/version.ts"
# Since 2026-11-12 the release values live in src/lib/pro-releases.ts (current release plus
# earlier ones the server can still hand out). Older checkouts kept them in version.ts.
REL_TS="$SITE_DIR/src/lib/pro-releases.ts"
[ -f "$REL_TS" ] || REL_TS="$VER_TS"
if [ -n "$SITE_DIR" ]; then
  site_ver=$(grep -m1 "^const CURRENT_VERSION" "$REL_TS" | sed -E "s/.*'([^']+)'.*/\1/")
  if [ -n "$pro_ver" ]; then
    if [ "$site_ver" = "$pro_ver" ]; then
      ok "licence server advertises the shipping Pro version ($site_ver)"
    else
      bad "licence server advertises $site_ver but Pro is $pro_ver"
    fi
  fi

  # The bug this script exists for: a bump with no matching changelog entry.
  if [ -n "$site_ver" ]; then
    if grep -q "<h4>$site_ver</h4>" "$VER_TS"; then
      ok "changelog has an entry for $site_ver"
    else
      bad "changelog has NO entry for $site_ver, customers see the previous release's notes"
    fi
  fi

  # Pro 2026.09.22+ installs an update only when the manifest carries a
  # sha256 and an Ed25519 signature from the release key over the version and
  # that sha256. An unsigned or mis-signed release would be refused by every
  # updated site, so check the pair against Pro's own SIGNING_KEY here.
  UPD="$PRO_DIR/includes/license/class-plugin-updater.php"
  site_sha=$(sed -n "s/^const CURRENT_ZIP_SHA256 = '\([^']*\)'.*/\1/p" "$REL_TS")
  site_sig=$(sed -n "s/^const CURRENT_ZIP_SIGNATURE = '\([^']*\)'.*/\1/p" "$REL_TS")
  pubkey=""
  [ -f "$UPD" ] && pubkey=$(sed -n "s/.*const SIGNING_KEY = '\([^']*\)'.*/\1/p" "$UPD" | head -1)
  if [ -n "$site_sig" ] || { [ -n "$pubkey" ] && [ "$(printf '%s\n%s\n' "2026.09.22" "$site_ver" | sort -V | head -1)" = "2026.09.22" ]; }; then
    if [ -z "$pubkey" ]; then
      if [ -n "$PRO_DIR" ]; then
        bad "Pro updater $UPD has no SIGNING_KEY, can't check the release signature"
      else
        note "skip: release signature (no Pro checkout)"
      fi
    elif [ -z "$site_sig" ] || [ -z "$site_sha" ]; then
      bad "licence server advertises $site_ver with no CURRENT_ZIP_SHA256/CURRENT_ZIP_SIGNATURE, updated sites would refuse it (run release.sh --dry-run on the tag to get them)"
    elif php -r '
        $pk = base64_decode( $argv[1], true ); $sig = base64_decode( $argv[2], true );
        $msg = "nonprofit-manager-release-v1\nnonprofit-manager-pro\n" . $argv[3] . "\n" . $argv[4];
        exit( ( $pk && $sig && 32 === strlen( $pk ) && 64 === strlen( $sig ) && sodium_crypto_sign_verify_detached( $sig, $msg, $pk ) ) ? 0 : 1 );
      ' "$pubkey" "$site_sig" "$site_ver" "$site_sha"; then
      ok "release signature verifies for $site_ver"
    else
      bad "release signature for $site_ver does not verify against Pro's SIGNING_KEY"
    fi
  fi

  # The licence server hands a site the newest Pro whose minimum free version it meets, so the
  # minimum it lists for the current release must be the one Pro enforces.
  site_min=$(sed -n "s/^const CURRENT_MIN_FREE_VERSION = '\([^']*\)'.*/\1/p" "$REL_TS")
  if [ "$REL_TS" != "$VER_TS" ] && [ -n "${floor:-}" ]; then
    if [ "$site_min" = "$floor" ]; then
      ok "licence server and Pro agree on the minimum free version ($floor)"
    else
      bad "licence server lists minimum free '$site_min' for $site_ver but Pro enforces $floor"
    fi
  fi

  # Every earlier release the server can still serve must verify too.
  if [ "$REL_TS" != "$VER_TS" ] && [ -n "$pubkey" ] && ! command -v node >/dev/null; then
    bad "node not found, can't read PREVIOUS_PRO_RELEASES to check earlier release signatures"
  elif [ "$REL_TS" != "$VER_TS" ] && [ -n "$pubkey" ]; then
    prev=$(cd "$SITE_DIR" && node --input-type=module -e '
      const m = await import("./src/lib/pro-releases.ts");
      for (const r of m.PREVIOUS_PRO_RELEASES) console.log([r.version, r.sha256, r.signature].join(" "));
    ' 2>/dev/null) || bad "could not read PREVIOUS_PRO_RELEASES from $REL_TS"
    while read -r pv psha psig; do
      [ -n "$pv" ] || continue
      if php -r '
          $pk = base64_decode( $argv[1], true ); $sig = base64_decode( $argv[2], true );
          $msg = "nonprofit-manager-release-v1\nnonprofit-manager-pro\n" . $argv[3] . "\n" . $argv[4];
          exit( ( $pk && $sig && 32 === strlen( $pk ) && 64 === strlen( $sig ) && sodium_crypto_sign_verify_detached( $sig, $msg, $pk ) ) ? 0 : 1 );
        ' "$pubkey" "$psig" "$pv" "$psha"; then
        ok "release signature verifies for earlier release $pv"
      else
        bad "earlier release $pv in PREVIOUS_PRO_RELEASES does not verify against Pro's SIGNING_KEY"
      fi
    done <<< "$prev"
  fi

  # An interpolated heading retitles the last entry on every bump.
  if grep -q '<h4>${CURRENT_VERSION}</h4>' "$VER_TS"; then
    bad 'changelog heading interpolates ${CURRENT_VERSION}, use a literal version'
  else
    ok "changelog headings are literal versions"
  fi
else
  missing "licence server (site repo)" SITE_DIR
fi

if [ "$fail" -eq 0 ]; then
  echo "==> lockstep ok"
else
  echo "==> lockstep FAILED, fix the above before releasing"
  echo "    Each repo is the working tree on its 'using' line. Pull a stale one, or point"
  echo "    FREE_DIR, PRO_DIR, or SITE_DIR at the checkout you mean."
fi
exit "$fail"
