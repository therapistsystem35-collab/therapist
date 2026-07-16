#!/bin/sh
# Fly/Compose start wrapper for LogBull.
# 1) Compute TOTAL_MEMORY_MB correctly (bytes→MiB; never treat /proc MemTotal KB as MB).
# 2) Patch upstream start.sh so Postgres shared_buffers is written BEFORE postgres starts
#    (upstream configures resources only after a successful start — too late when conf is bad).

if [ -f /sys/fs/cgroup/memory.max ]; then
    RAW_MAX=$(cat /sys/fs/cgroup/memory.max)
    if [ "$RAW_MAX" != "max" ] && [ -n "$RAW_MAX" ]; then
        CGROUP_LIMIT_BYTES=$RAW_MAX
    else
        CGROUP_LIMIT_BYTES=0
    fi
elif [ -f /sys/fs/cgroup/memory/memory.limit_in_bytes ]; then
    CGROUP_LIMIT_BYTES=$(cat /sys/fs/cgroup/memory/memory.limit_in_bytes)
else
    CGROUP_LIMIT_BYTES=0
fi

HOST_MEM_KB=$(grep MemTotal /proc/meminfo | awk '{print $2}')
HOST_MEM_BYTES=$((HOST_MEM_KB * 1024))
HOST_MEM_MB=$((HOST_MEM_KB / 1024))

MAX_REASONABLE_BYTES=$((64 * 1024 * 1024 * 1024)) # 64 GiB
if [ "$CGROUP_LIMIT_BYTES" -gt 0 ] \
    && [ "$CGROUP_LIMIT_BYTES" -lt "$HOST_MEM_BYTES" ] \
    && [ "$CGROUP_LIMIT_BYTES" -lt "$MAX_REASONABLE_BYTES" ]; then
    export TOTAL_MEMORY_MB=$((CGROUP_LIMIT_BYTES / 1024 / 1024))
else
    export TOTAL_MEMORY_MB=$HOST_MEM_MB
fi

if [ "$TOTAL_MEMORY_MB" -lt 256 ]; then
    export TOTAL_MEMORY_MB=256
fi
if [ "$TOTAL_MEMORY_MB" -gt 8192 ]; then
    export TOTAL_MEMORY_MB=8192
fi

echo "Detected effective memory limit: ${TOTAL_MEMORY_MB}MB (cgroup-aware)"

export OPENSEARCH_HEAP_MB=256
echo "Pinned OpenSearch heap: ${OPENSEARCH_HEAP_MB}MB (decoupled from container limit)"

# Pre-compute Postgres knobs for injection before "Starting PostgreSQL..."
PG_MEMORY_MB=$((TOTAL_MEMORY_MB / 4))
if [ "$PG_MEMORY_MB" -lt 128 ]; then
    PG_MEMORY_MB=128
fi
if [ "$PG_MEMORY_MB" -gt 512 ]; then
    PG_MEMORY_MB=512
fi
PG_SHARED_BUFFERS_MB=$((PG_MEMORY_MB / 4))
if [ "$PG_SHARED_BUFFERS_MB" -lt 64 ]; then
    PG_SHARED_BUFFERS_MB=64
fi
if [ "$PG_SHARED_BUFFERS_MB" -gt 128 ]; then
    PG_SHARED_BUFFERS_MB=128
fi

echo "Pre-configured PostgreSQL: PG_MEMORY=${PG_MEMORY_MB}MB shared_buffers=${PG_SHARED_BUFFERS_MB}MB"

awk -v mb="$TOTAL_MEMORY_MB" -v heap="$OPENSEARCH_HEAP_MB" \
    -v pg_mem="$PG_MEMORY_MB" -v pg_sb="$PG_SHARED_BUFFERS_MB" '
BEGIN {
    injected = 0
}
/^# Start PostgreSQL in background/ && injected == 0 {
    print "# --- theralink: force sane shared_buffers BEFORE postgres starts ---"
    print "CPU_COUNT=$(nproc)"
    print "PG_MEMORY_MB=" pg_mem
    print "PG_SHARED_BUFFERS_MB=" pg_sb
    print "PG_MAX_CONNECTIONS=$((100 + (CPU_COUNT * 2)))"
    print "if [ $PG_MAX_CONNECTIONS -gt 300 ]; then PG_MAX_CONNECTIONS=300; fi"
    print "CONF=/logbull-data/pgdata/postgresql.conf"
    print "if [ -f \"$CONF\" ]; then"
    print "  grep -vE \"^(shared_buffers|max_connections|effective_cache_size|maintenance_work_mem|wal_buffers)[[:space:]]*=\" \"$CONF\" > /tmp/postgresql.conf.cleaned"
    print "  mv /tmp/postgresql.conf.cleaned \"$CONF\""
    print "  echo \"shared_buffers = ${PG_SHARED_BUFFERS_MB}MB\" >> \"$CONF\""
    print "  echo \"max_connections = ${PG_MAX_CONNECTIONS}\" >> \"$CONF\""
    print "  echo \"effective_cache_size = ${PG_MEMORY_MB}MB\" >> \"$CONF\""
    print "  echo \"maintenance_work_mem = $((PG_MEMORY_MB / 16))MB\" >> \"$CONF\""
    print "  echo \"wal_buffers = 16MB\" >> \"$CONF\""
    print "  echo \"theralink: applied Postgres memory caps before start\""
    print "fi"
    print "# --- end theralink inject ---"
    injected = 1
}
/TOTAL_MEMORY_KB=\$\(grep MemTotal/ {
    print "TOTAL_MEMORY_KB=" mb * 1024 " # cgroup-aware"
    next
}
/OPENSEARCH_HEAP_MB=\$\(\(TOTAL_MEMORY_MB \/ 2\)\)/ {
    print "OPENSEARCH_HEAP_MB=" heap " # pinned heap (decoupled from container limit)"
    next
}
/if \[ \$OPENSEARCH_HEAP_MB -lt 512 \]; then/ {
    print "if false; then # skip 512MB minimum; heap pinned at " heap "MB"
    next
}
/for i in \{1\.\.120\}; do/ {
    # OpenSearch cold-start on 1GB Fly VMs can exceed upstream 240s budget
    print "for i in {1..300}; do # theralink: extended OpenSearch wait"
    next
}
/if \[ \$i -eq 120 \]; then/ {
    print "if [ $i -eq 300 ]; then # theralink: match extended wait"
    next
}
/Waiting for OpenSearch\.\.\. \(\$i\/120\)/ {
    print "echo \"Waiting for OpenSearch... ($i/300)\""
    next
}
{ print }
' /app/start.sh > /tmp/start-patched.sh
chmod +x /tmp/start-patched.sh
exec /tmp/start-patched.sh "$@"
