#!/usr/bin/env bash
# update.sh: a failed update prints commands that really put the old database back. uninstall.sh --purge: the data is gone, the
# files of the program stay. Runs in a scratch clone with stand-ins for composer, npm and artisan; the SQLite file is real.
set -eu
root=$(cd "$(dirname "$0")/.." && pwd)
php=${PHP_BIN:-php}; php=$(command -v "$php")
tmp=$(cd "$(mktemp -d)" && pwd -P); app="$tmp/my 50% hub's"; old=''; trap '[ -z "$old" ] || kill "$old" 2>/dev/null || true; rm -rf "$tmp"' EXIT
bad=0
check() { if [ "$2" = 1 ]; then echo "ok   $1"; else echo "FAIL $1"; sed 's/^/     /' "$tmp/log"; bad=1; fi; }
stub() { printf '#!/bin/sh\n%s\n' "$2" >"$tmp/bin/$1"; chmod +x "$tmp/bin/$1"; }
g() { git -c user.name=t -c user.email=t@example.test -c init.defaultBranch=main "$@"; }
rows() { "$php" -r '$p = new PDO("sqlite:".$argv[1]); echo implode(",", $p->query("SELECT name FROM sqlite_master WHERE type=\"table\" ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN)), ":", $p->query("SELECT count(*) FROM users")->fetchColumn();' "$1"; }

mkdir -p "$tmp/bin" "$tmp/origin/storage/app/public" "$tmp/origin/storage/logs" "$tmp/origin/database"
# php stands in for artisan: "migrate" changes the database and then fails, everything else is fine.
stub php 'case "$1 ${2:-}" in
  "artisan migrate") [ -z "${MIGRATES:-}" ] || exit 0; "'"$php"'" -r '"'"'$p = new PDO("sqlite:database/database.sqlite"); $p->exec("PRAGMA journal_mode=WAL; CREATE TABLE newer(id); DELETE FROM users");'"'"'; exit 1 ;;
  "artisan "*) exit 0 ;;
esac
exec "'"$php"'" "$@"'
stub composer :; stub npm :
cp "$root/update.sh" "$root/uninstall.sh" "$tmp/origin/"; : >"$tmp/origin/artisan"
printf '*\n!public/\n!.gitignore\n' >"$tmp/origin/storage/app/.gitignore"; printf '*\n!.gitignore\n' | tee "$tmp/origin/storage/app/public/.gitignore" >"$tmp/origin/storage/logs/.gitignore"
printf '/.env*\n/backups/\n/database/*.sqlite*\n/family.list\n' >"$tmp/origin/.gitignore"; : >"$tmp/origin/database/keep"
(cd "$tmp/origin" && g init -q && g add -A && g commit -qm one)
g clone -q "$tmp/origin" "$app"; cd "$app"
(cd "$tmp/origin" && : >two && g add two && g commit -qm two)
printf 'APP_NAME="My hub"\nDB_CONNECTION=sqlite\nDB_DATABASE="%s/database/database.sqlite"\nDB_QUEUE=hub\n' "$app" >.env
"$php" -r '$p = new PDO("sqlite:database/database.sqlite"); $p->exec("CREATE TABLE users(id); INSERT INTO users VALUES (1),(2)");'
before=$(rows database/database.sqlite); chmod 644 database/database.sqlite
mode() { stat -c %a "$1" 2>/dev/null || stat -f %Lp "$1"; }

run() { rc=0; env PATH="$tmp/bin:$PATH" PHP_BIN="$tmp/bin/php" bash "$@" </dev/null >"$tmp/log" 2>&1 || rc=$?; }
mv database/database.sqlite "$tmp/away.sqlite"; run ./update.sh --yes
check "an update without the database file stops, and makes no empty one" "$([ "$rc" = 1 ] && grep -q 'is not there, so nothing was changed' "$tmp/log" && [ ! -e database/database.sqlite ] && [ ! -e two ] && echo 1 || echo 0)"
mv "$tmp/away.sqlite" database/database.sqlite
run ./update.sh --yes
check "an update that stops in the migrations says how to go back" "$([ "$rc" != 0 ] && grep -q 'Put the database back' "$tmp/log" && [ "$(rows database/database.sqlite)" != "$before" ] && echo 1 || echo 0)"
check "an old database file is closed to other users of the computer" "$([ "$(mode database/database.sqlite)" = 640 ] && echo 1 || echo 0)"
grep -E '^ +cd .* && rm -f .*sqlite' "$tmp/log" >"$tmp/restore.sh" || true
(cd / && bash "$tmp/restore.sh") >>"$tmp/log" 2>&1 || true
check "the printed commands put the old database back" "$([ -s "$tmp/restore.sh" ] && [ "$(rows database/database.sqlite)" = "$before" ] && echo 1 || echo 0)"
check "the copy is for the owner of the files only" "$([ "$(mode backups/*.sqlite)" = 600 ] && echo 1 || echo 0)"

# a copy that ran before the update still answers
printf 'php artisan serve --host=127.0.0.1 --port=18935 &\n' >start.sh; mkdir -p "$tmp/empty"
MIGRATES=1 run ./update.sh --yes
check "a good update, and nothing runs: no word about an old copy" "$([ "$rc" = 0 ] && [ -e two ] && ! grep -q 'still answers' "$tmp/log" && echo 1 || echo 0)"
"$php" -S 127.0.0.1:18935 -t "$tmp/empty" >/dev/null 2>&1 & old=$!; for i in 1 2 3 4 5 6 7 8 9 10 11 12; do (exec 3<>/dev/tcp/127.0.0.1/18935) 2>/dev/null && break; sleep 0.25; done
MIGRATES=1 run ./update.sh --yes
check "with an old copy that runs, update.sh says so" "$([ "$rc" = 0 ] && grep -q 'still answers on port 18935, and its queue worker has stopped' "$tmp/log" && echo 1 || echo 0)"
run ./uninstall.sh --dry-run
check "and so does uninstall.sh" "$(grep -q 'Something answers on port 18935' "$tmp/log" && echo 1 || echo 0)"
kill "$old"; old=''

# --- uninstall.sh
filled() { # filled DB_DATABASE [FILE]: an install with data, and the database at FILE
  cd "$tmp"; rm -rf "$app"; g clone -q "$tmp/origin" "$app"; cd "$app"
  mkdir -p storage/app/public/avatars storage/app/private/feedback/2026/01 storage/framework/sessions storage/framework/cache/data/ab vendor backups
  for f in .env.backup-20260101000000 family.list vendor/x start.sh storage/app/public/avatars/1-abcdefghij.jpg storage/app/private/feedback/2026/01/a.jpg storage/logs/laravel-2026-01-01.log \
    storage/framework/sessions/s storage/framework/cache/data/ab/c backups/database-20260101-000000.sqlite backups/hub-db-20260101-000000.sqlite backups/helink-20260101-000000.sql; do echo x >"$f"; done
  printf 'APP_NAME="My hub"\nDB_CONNECTION=sqlite\n%s\n' "$1" >.env
  for f in "${2:-database/database.sqlite}"; do mkdir -p "$(dirname "$f")"; for e in '' -wal -shm; do echo x >"$f$e"; done; done
}
tracked() { [ -z "$(git status --porcelain --untracked-files=no)" ]; }
left() { git ls-files --others; }
clean() { if [ "$rc" = 0 ] && tracked && [ -z "$(left)" ]; then echo 1; else { echo "left:"; left; git status --porcelain; } >>"$tmp/log"; echo 0; fi; }

filled "DB_DATABASE=\"$app/database/database.sqlite\""; before=$(left)
run ./uninstall.sh --yes --dry-run --purge
check "a dry run removes nothing" "$([ "$rc" = 0 ] && [ "$(left)" = "$before" ] && echo 1 || echo 0)"
named=1; for f in .env .env.backup-20260101000000 database/database.sqlite database/database.sqlite-wal storage/app/public/avatars storage/app/private/feedback storage/logs/laravel-2026-01-01.log backups/database-20260101-000000.sqlite; do sed '/Uninstalling/,/This is the hub/!d' "$tmp/log" | grep -qF "    $app/$f" || { named=0; echo "not named: $f" >>"$tmp/log"; }; done
check "what will go is named before the question" "$named"
run ./uninstall.sh --yes
check "without --purge the data stays" "$([ "$rc" = 0 ] && [ ! -e vendor ] && [ "$(left)" = "$(printf '%s\n' "$before" | grep -vE '^(vendor/x|start.sh)$')" ] && echo 1 || echo 0)"
run ./uninstall.sh --yes --purge
check "with --purge the data is gone, and the files of the program are as they were" "$(clean)"
line="$(sed -n 's/.*when you are sure:  //p' "$tmp/log")"
check "the line that deletes the folder can be copied" "$(eval "set -- $line"; [ "$#" = 3 ] && [ "$3" = "$app" ] && echo 1 || echo 0)"
for at in 'DB_DATABASE=' '' 'DB_DATABASE=database/database.sqlite' 'DB_DATABASE=./database/database.sqlite'; do
  filled "$at"; run ./uninstall.sh --yes --purge
  check "the same with \"$at\" in .env" "$(clean)"
done

# what somebody else put there stays, and is listed
filled 'DB_DATABASE='; mkdir -p photos storage/app/public/mine
for f in photos/a.jpg storage/app/thesis.doc storage/app/public/mine/b.jpg backups/holiday.zip storage/logs/notes.txt; do echo x >"$f"; done
run ./uninstall.sh --yes --purge
check "files of somebody else stay" "$([ "$rc" = 0 ] && [ "$(left)" = "$(printf 'backups/holiday.zip\nphotos/a.jpg\nstorage/app/public/mine/b.jpg\nstorage/app/thesis.doc\nstorage/logs/notes.txt')" ] && echo 1 || { left >>"$tmp/log"; echo 0; })"
listed=1; for f in backups/ photos/ storage/app/public/mine/ storage/app/thesis.doc storage/logs/notes.txt; do sed '1,/== Done/d' "$tmp/log" | grep -qF "    $app/$f" || { listed=0; echo "not listed: $f" >>"$tmp/log"; }; done
check "and are listed" "$listed"

disk="$tmp/big disk"
filled "DB_DATABASE=\"$disk/hub.sqlite\"" "$disk/hub.sqlite"; echo x >"$disk/photo.jpg"; run ./uninstall.sh --yes --purge
check "a database in a folder with other files: only the database goes" "$([ "$(clean)" = 1 ] && [ "$(ls -A "$disk")" = photo.jpg ] && echo 1 || echo 0)"
rm "$disk/photo.jpg"; filled "DB_DATABASE=\"$disk/hub.sqlite\"" "$disk/hub.sqlite"; run ./uninstall.sh --yes --purge
check "a folder that held only the database goes with it" "$([ "$(clean)" = 1 ] && [ ! -e "$disk" ] && echo 1 || echo 0)"
filled "DB_DATABASE=\"$disk\"" "$disk/hub.sqlite"; run ./uninstall.sh --yes --purge
check "a setting that names a folder deletes no folder" "$([ "$rc" = 0 ] && [ -e "$disk/hub.sqlite" ] && echo 1 || echo 0)"
filled 'DB_DATABASE='; rm -r storage/app/public; mkdir -p "$disk/avatars"; echo x >"$disk/avatars/family.jpg"; ln -s "$disk" storage/app/public; run ./uninstall.sh --yes --purge
check "a folder behind a link is left alone, and it says so" "$([ "$rc" = 0 ] && [ -e "$disk/avatars/family.jpg" ] && [ -e "$disk/hub.sqlite" ] && grep -qF "    $app/storage/app/public/avatars" "$tmp/log" && echo 1 || echo 0)"
filled 'DB_DATABASE='; HOME="$app" run ./uninstall.sh --yes --purge
check "in the home folder it prints no line that deletes the folder" "$([ "$rc" = 0 ] && ! grep -q 'rm -rf' "$tmp/log" && echo 1 || echo 0)"
exit "$bad"
