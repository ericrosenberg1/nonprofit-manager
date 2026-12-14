#!/usr/bin/env bash
# Boot the wp.org preview blueprint in a local Playground and read every screen.
#
#   scripts/check-blueprint.sh            this checkout's plugin (run before a release)
#   scripts/check-blueprint.sh --released the plugin wordpress.org serves today
#
# Needs Node, npx, and a network connection. Takes about two minutes.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
port="${NPMP_BLUEPRINT_PORT:-9461}"
work="$(mktemp -d)"
server=""
cleanup() {
	if [ -n "$server" ]; then
		kill "$server" 2>/dev/null || true
		pkill -P "$server" 2>/dev/null || true
	fi
	rm -rf "$work"
}
trap cleanup EXIT

php "$root/scripts/build-blueprint.php" --print >"$work/blueprint.json"
mount=()
if [ "${1:-}" != "--released" ]; then
	# Committed code only, the same files build.sh ships.
	mkdir "$work/plugin"
	git -C "$root" archive HEAD | tar -x -C "$work/plugin"
	python3 - "$work/blueprint.json" <<'PY'
import json, sys
path = sys.argv[1]
data = json.load(open(path))
for i, step in enumerate(data["steps"]):
    if step["step"] == "installPlugin":
        data["steps"][i] = {"step": "activatePlugin", "pluginPath": "nonprofit-manager/nonprofit-manager.php"}
json.dump(data, open(path, "w"))
PY
	mount=(--mount-before-install="$work/plugin:/wordpress/wp-content/plugins/nonprofit-manager")
fi

npx --yes @wp-playground/cli@latest server --blueprint="$work/blueprint.json" --port="$port" ${mount[@]+"${mount[@]}"} >"$work/server.log" 2>&1 &
server=$!

for _ in $(seq 1 150); do
	grep -q 'Ready!' "$work/server.log" && break
	kill -0 "$server" 2>/dev/null || break
	sleep 2
done
if ! grep -q 'Ready!' "$work/server.log"; then
	cat "$work/server.log"
	echo "FAIL: the blueprint didn't finish"
	exit 1
fi

fail=0
# check <path> <text the screen must show>...
check() {
	local path="$1" code
	shift
	code="$(curl -sL -c "$work/cookies" -b "$work/cookies" -o "$work/page.html" -w '%{http_code}' "http://127.0.0.1:$port/$path")"
	if [ "$code" != 200 ]; then
		echo "FAIL $path answered $code"
		fail=1
		return
	fi
	if grep -qE 'Fatal error|<b>(Warning|Deprecated|Notice)</b>|There has been a critical error|not set up yet|id="loginform"' "$work/page.html"; then
		echo "FAIL $path shows an error"
		fail=1
		return
	fi
	local want
	for want in "$@"; do
		if ! grep -qF -- "$want" "$work/page.html"; then
			echo "FAIL $path is missing: $want"
			fail=1
			return
		fi
	done
	echo "ok   $path"
}

admin='wp-admin/admin.php?page='
check "${admin}npmp_membership" 'Membership Dashboard' 'ada.fenwick@example.org'
check "${admin}npmp_main" 'Welcome to Nonprofit Manager'
check "${admin}npmp_members" 'zelda.kowalczyk@example.org'
check "${admin}npmp_membership_forms" 'Business Friend'
check "${admin}npmp_donations_group" 'greta.nakamura@example.org'
check "${admin}npmp_payment_settings" 'gifts@example.org'
check "${admin}npmp-events" 'Creek Cleanup Saturday'
check "${admin}npmp_newsletter_templates" 'Monthly update'
check "${admin}npmp_newsletter_archive" 'tool library hours'
check "${admin}npmp_newsletter_reports" 'September: the creek crew needs you'
check "${admin}npmp_scheduled_emails" 'Creek Cleanup Saturday'
check "${admin}npmp_social_sharing" 'Share on publish'
check '' 'Next events' 'Creek Cleanup Saturday'
check 'donate/' 'Donate Now'
check 'events-calendar/' 'Creek Cleanup Saturday'
check 'join/' 'Join our Email List'
check 'news/' 'block party dish sign-up'
check 'contact/' 'Send message'

[ "$fail" = 0 ] && echo "blueprint: every screen passed"
exit "$fail"
