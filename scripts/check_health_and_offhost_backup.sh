#!/usr/bin/env bash
set -euo pipefail

# Health check & optional off-host backup sync for hrm-data.
# Usage (cron example):
#   HEALTH_URL=https://hrm-data.hartonomotor-group.com/api/health/full \
#   BACKUP_DIR=/home/administrator/backups \
#   OFFHOST_BACKUP_TARGET=user@nas:/backups/hrm-data \
#   bash scripts/check_health_and_offhost_backup.sh

HEALTH_URL="${HEALTH_URL:-https://hrm-data.hartonomotor-group.com/api/health/full}"
MAX_BACKUP_AGE_HOURS="${MAX_BACKUP_AGE_HOURS:-26}"
BACKUP_DIR="${BACKUP_DIR:-}"
OFFHOST_BACKUP_TARGET="${OFFHOST_BACKUP_TARGET:-}"

TMP_JSON="$(mktemp)"
trap 'rm -f "$TMP_JSON"' EXIT

HTTP_CODE="$(curl -sS -o "$TMP_JSON" -w '%{http_code}' --max-time 15 "$HEALTH_URL")"
if [[ "$HTTP_CODE" != "200" ]]; then
    echo "CRITICAL: Health endpoint returned HTTP ${HTTP_CODE} (${HEALTH_URL})" >&2
    exit 1
fi

python3 - "$TMP_JSON" "$MAX_BACKUP_AGE_HOURS" <<'PY'
import datetime, json, sys

path, max_age_hours = sys.argv[1], float(sys.argv[2])
with open(path, encoding="utf-8") as f:
    data = json.load(f)

if data.get("status") != "ok" or data.get("database") != "connected":
    print(f"CRITICAL: Unhealthy status={data.get('status')} database={data.get('database')}", file=sys.stderr)
    sys.exit(1)

if not data.get("archive_frozen", False):
    print("WARNING: archive_frozen is false!", file=sys.stderr)
    sys.exit(2)

last_backup = data.get("last_backup_at")
if not last_backup:
    print("CRITICAL: last_backup_at is missing", file=sys.stderr)
    sys.exit(1)

ts = datetime.datetime.fromisoformat(str(last_backup).replace("Z", "+00:00"))
if ts.tzinfo is None:
    ts = ts.replace(tzinfo=datetime.timezone.utc)
age_hours = (datetime.datetime.now(datetime.timezone.utc) - ts).total_seconds() / 3600.0

if age_hours > max_age_hours:
    print(f"CRITICAL: Latest backup is {age_hours:.1f}h old (limit {max_age_hours}h): {last_backup}", file=sys.stderr)
    sys.exit(1)

print(
    f"OK: db={data.get('database')} frozen={data.get('archive_frozen')} "
    f"histories={data.get('service_history_count')} supersessions={data.get('supersessions_count')} "
    f"backup_age={age_hours:.1f}h"
)
PY

if [[ -n "$OFFHOST_BACKUP_TARGET" && -n "$BACKUP_DIR" ]]; then
    if [[ ! -d "$BACKUP_DIR" ]]; then
        echo "CRITICAL: BACKUP_DIR does not exist: $BACKUP_DIR" >&2
        exit 1
    fi
    LATEST="$(find "$BACKUP_DIR" -maxdepth 1 -type f -name '*.sql.gz' -printf '%T@ %p\n' | sort -nr | head -n1 | cut -d' ' -f2-)"
    if [[ -z "$LATEST" ]]; then
        echo "WARNING: No .sql.gz backup found in $BACKUP_DIR" >&2
        exit 2
    fi
    rsync -az --timeout=120 "$LATEST" "$OFFHOST_BACKUP_TARGET"
    echo "SYNCED: $(basename "$LATEST") -> $OFFHOST_BACKUP_TARGET"
fi
