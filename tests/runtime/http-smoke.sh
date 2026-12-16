#!/usr/bin/env bash
set -euo pipefail
tmp="$(mktemp -d)"
php -d memory_limit=32M -d output_buffering=0 -d zlib.output_compression=0 -S 127.0.0.1:18765 tests/runtime/router.php >"$tmp/server.log" 2>&1 &
pid=$!
trap 'kill "$pid" 2>/dev/null || true; cat "$tmp/server.log"; rm -rf "$tmp"' EXIT
base=http://127.0.0.1:18765
for i in $(seq 1 50); do
  if curl --silent --fail "$base/json" > /dev/null; then break; fi
  sleep 0.1
done
status="$(curl --fail --silent --show-error --max-time 10 -D "$tmp/headers" -o "$tmp/json" -w '%{http_code}' "$base/json")"
test "$status" = 201
grep -qi '^Content-Type: application/vnd.gemvc+json' "$tmp/headers"
php -r '$v=json_decode(file_get_contents($argv[1]),true,64,JSON_THROW_ON_ERROR); if ($v["status"] !== 201 || $v["data"]["id"] !== 42) exit(1);' "$tmp/json"
curl --fail --silent --show-error --max-time 10 "$base/binary" > "$tmp/binary"
printf '\x00\xff\x80' > "$tmp/expected"
cmp "$tmp/binary" "$tmp/expected"
size="$(curl --fail --silent --show-error --max-time 60 -o /dev/null -w '%{size_download}' "$base/stream")"
test "$size" = 104857600
echo "HTTP SAPI smoke passed: 100 MiB streamed under 32 MiB PHP memory limit."
