#!/bin/sh
# Detect cgroup v2 memory limit first, fall back to cgroup v1, fall back to /proc/meminfo
if [ -f /sys/fs/cgroup/memory.max ] && [ "$(cat /sys/fs/cgroup/memory.max)" != "max" ]; then
    CGROUP_LIMIT_BYTES=$(cat /sys/fs/cgroup/memory.max)
elif [ -f /sys/fs/cgroup/memory/memory.limit_in_bytes ]; then
    CGROUP_LIMIT_BYTES=$(cat /sys/fs/cgroup/memory/memory.limit_in_bytes)
else
    CGROUP_LIMIT_BYTES=0
fi

HOST_MEM_KB=$(grep MemTotal /proc/meminfo | awk '{print $2}')
HOST_MEM_BYTES=$((HOST_MEM_KB * 1024))

# Use whichever is smaller: cgroup limit or host memory (ignore absurd/unset cgroup values)
if [ "$CGROUP_LIMIT_BYTES" -gt 0 ] && [ "$CGROUP_LIMIT_BYTES" -lt "$HOST_MEM_BYTES" ]; then
    export TOTAL_MEMORY_MB=$((CGROUP_LIMIT_BYTES / 1024 / 1024))
else
    export TOTAL_MEMORY_MB=$((HOST_MEM_BYTES / 1024))
fi

echo "Detected effective memory limit: ${TOTAL_MEMORY_MB}MB (cgroup-aware)"

# Pin OpenSearch heap independently of container mem_limit (actual log volume is tiny)
export OPENSEARCH_HEAP_MB=256
echo "Pinned OpenSearch heap: ${OPENSEARCH_HEAP_MB}MB (decoupled from container limit)"

# start.sh recalculates TOTAL_MEMORY_MB from /proc/meminfo and heap as 50% of RAM; patch both
awk -v mb="$TOTAL_MEMORY_MB" -v heap="$OPENSEARCH_HEAP_MB" '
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
{ print }
' /app/start.sh > /tmp/start-patched.sh
chmod +x /tmp/start-patched.sh
exec /tmp/start-patched.sh "$@"
