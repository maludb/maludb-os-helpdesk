#!/usr/bin/env bash
# Test cases and business processes (db/019, db/020; docs/build-specs/test-cases.md slice 1): tests/tests/run.sh
# A fresh SCRATCH database (helpdesk_dev_tests — never the installed one), the application on :8291, the fake kernel and MaluDB, as slice 3's proof.
set -uo pipefail
ROOT=$(cd "$(dirname "$0")/../.." && pwd)
export HD_DEV_DB=${HD_DEV_DB:-helpdesk_dev_tests} HD_DEV_ENV=${HD_DEV_ENV:-/tmp/helpdesk-dev-tests.env} HD_DEV_STATE=${HD_DEV_STATE:-/tmp/helpdesk-dev-tests-state}
mkdir -p "$HD_DEV_STATE"; rm -f "$HD_DEV_STATE/world.json"
"$ROOT/tests/setup_dev.sh" >/dev/null || { echo "setup failed"; exit 1; }
"$ROOT/tests/phase2/servers.sh" start >/dev/null || { echo "servers failed"; exit 1; }
trap '"$ROOT/tests/phase2/servers.sh" stop; [ -n "${KEEP:-}" ] || sudo -n -u postgres dropdb --if-exists "$HD_DEV_DB"' EXIT
set -a; . "$HD_DEV_ENV"; set +a
export FAKE_KERNEL_STATE="$HD_DEV_STATE/kernel.json" FAKE_MALUDB_LOG="$HD_DEV_STATE/maludb.log"
cd "$ROOT"
php bin/directory_sync.php --full >/dev/null || { echo "the first sync failed"; exit 1; }
status=0
echo "== cases"; php tests/tests/cases.php || status=1
echo "== browser"; node tests/tests/browser.mjs || status=1
echo "== registry"; php bin/build_action_registry.php --check >/dev/null 2>&1 && echo "  ok   the registry matches the manifest" || { echo "  FAIL the registry is stale — run bin/build_action_registry.php"; status=1; }
if grep -qiE "PHP (Warning|Fatal|Parse|Notice|Deprecated)|Uncaught|json error" "$HD_DEV_STATE"/*.log 2>/dev/null; then echo "  FAIL PHP errors in a server log"; grep -hiE "PHP (Warning|Fatal|Parse|Notice|Deprecated)|Uncaught|json error" "$HD_DEV_STATE"/*.log | sort | uniq -c | head -8; status=1; else echo "  ok   no PHP errors in the server logs"; fi
[ $status -eq 0 ] && echo "ALL TEST CASE PROOFS PASSED" || echo "SOME TEST CASE PROOFS FAILED"
exit $status
