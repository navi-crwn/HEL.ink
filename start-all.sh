#!/usr/bin/env bash
# Start the whole HOP family on this computer: the hub and every app listed in family.list
# (one line per piece: app port folder; written by the installers and php artisan hop:app-add).
# The list is read each time, so an app added or removed later is started or left out. Stop all with Ctrl+C.
cd "$(dirname "$0")" || exit 1
[ -f family.list ] || { echo "family.list is missing here: run ./install.sh (or install-family.sh) first." >&2; exit 1; }
trap 'kill 0' INT TERM
n=0
while read -r slug port dir; do
  case "$slug" in ''|'#'*) continue ;; esac
  if [ ! -x "$dir/start.sh" ]; then echo "Skipping $slug: $dir/start.sh not found (not installed any more?)" >&2; continue; fi
  # An older copy that still runs would go on answering, next to a second worker.
  if (exec 3<>"/dev/tcp/127.0.0.1/$port") 2>/dev/null; then echo "Skipping $slug: something already answers on port $port, probably $slug started earlier. Stop that first." >&2; continue; fi
  echo "Starting $slug on port $port ($dir)"
  (cd "$dir" && exec ./start.sh) </dev/null &
  n=$((n + 1))
done < family.list
[ "$n" -gt 0 ] || { echo "Nothing to start." >&2; exit 1; }
wait
