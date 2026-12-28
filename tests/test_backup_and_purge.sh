#!/usr/bin/env bash
# update.sh: a failed update prints commands that really put the old database back. uninstall.sh --purge: the data is gone, the
# files of the program stay. Runs in a scratch clone with stand-ins for composer, npm and artisan; the SQLite file is real.
set -eu
root=$(cd "$(dirname "$0")/.." && pwd)
php=${PHP_BIN:-php}; php=$(command -v "$php")
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
bad=0
check() { if [ "$2" = 1 ]; then echo "ok   $1"; else echo "FAIL $1"; sed 's/^/     /' "$tmp/log"; bad=1; fi; }
stub() { printf '#!/bin/sh\n%s\n' "$2" >"$tmp/bin/$1"; chmod +x "$tmp/bin/$1"; }
g() { git -c user.name=t -c user.email=t@example.test -c init.defaultBranch=main "$@"; }
rows() { "$php" -r '$p = new PDO("sqlite:".$argv[1]); echo implode(",", $p->query("SELECT name FROM sqlite_master WHERE type=\"table\" ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN)), ":", $p->query("SELECT count(*) FROM users")->fetchColumn();' "$1"; }

mkdir -p "$tmp/bin" "$tmp/origin/storage/app/public" "$tmp/origin/storage/logs" "$tmp/origin/database"
# php stands in for artisan: "migrate" changes the database and then fails, everything else is fine.
stub php 'case "$1 ${2:-}" in
  "artisan migrate") "'"$php"'" -r '"'"'$p = new PDO("sqlite:database/database.sqlite"); $p->exec("PRAGMA journal_mode=WAL; CREATE TABLE newer(id); DELETE FROM users");'"'"'; exit 1 ;;
  "artisan "*) exit 0 ;;
esac
exec "'"$php"'" "$@"'
stub composer :; stub npm :
cp "$root/update.sh" "$root/uninstall.sh" "$tmp/origin/"; : >"$tmp/origin/artisan"
printf '*\n!public/\n!.gitignore\n' >"$tmp/origin/storage/app/.gitignore"; printf '*\n!.gitignore\n' | tee "$tmp/origin/storage/app/public/.gitignore" >"$tmp/origin/storage/logs/.gitignore"
printf '/.env*\n/backups/\n/database/*.sqlite*\n/family.list\n' >"$tmp/origin/.gitignore"; : >"$tmp/origin/database/keep"
(cd "$tmp/origin" && g init -q && g add -A && g commit -qm one)
g clone -q "$tmp/origin" "$tmp/app"; cd "$tmp/app"
(cd "$tmp/origin" && : >two && g add two && g commit -qm two)
printf 'APP_NAME="My hub"\nDB_CONNECTION=sqlite\nDB_DATABASE=%s/app/database/database.sqlite\nDB_QUEUE=hub\n' "$tmp" >.env
"$php" -r '$p = new PDO("sqlite:database/database.sqlite"); $p->exec("CREATE TABLE users(id); INSERT INTO users VALUES (1),(2)");'
before=$(rows database/database.sqlite); chmod 644 database/database.sqlite
mode() { stat -c %a "$1" 2>/dev/null || stat -f %Lp "$1"; }

run() { rc=0; env PATH="$tmp/bin:$PATH" PHP_BIN="$tmp/bin/php" bash "$@" </dev/null >"$tmp/log" 2>&1 || rc=$?; }
run ./update.sh --yes
check "an update that stops in the migrations says how to go back" "$([ "$rc" != 0 ] && grep -q 'Put the database back' "$tmp/log" && [ "$(rows database/database.sqlite)" != "$before" ] && echo 1 || echo 0)"
check "an old database file is closed to other users of the computer" "$([ "$(mode database/database.sqlite)" = 640 ] && echo 1 || echo 0)"
grep -E '^ +cd .* && rm -f .*sqlite' "$tmp/log" >"$tmp/restore.sh" || true
(cd / && bash "$tmp/restore.sh")
check "the printed commands put the old database back" "$([ -s "$tmp/restore.sh" ] && [ "$(rows database/database.sqlite)" = "$before" ] && echo 1 || echo 0)"
check "the copy is for the owner of the files only" "$([ "$(mode backups/*.sqlite)" = 600 ] && echo 1 || echo 0)"

mkdir -p storage/app/public/avatars vendor; : >storage/app/public/avatars/1.jpg; : >storage/logs/laravel.log; : >.env.backup-1; : >family.list; : >database/database.sqlite-wal
run ./uninstall.sh --yes --dry-run --purge
check "a dry run removes nothing" "$([ "$rc" = 0 ] && [ -e storage/app/public/avatars/1.jpg ] && [ -e .env ] && [ -d vendor ] && [ -e database/database.sqlite ] && echo 1 || echo 0)"
run ./uninstall.sh --yes
check "without --purge the data stays" "$([ "$rc" = 0 ] && [ ! -e vendor ] && [ -e .env ] && [ -e database/database.sqlite ] && [ -e storage/app/public/avatars/1.jpg ] && [ -d backups ] && echo 1 || echo 0)"
run ./uninstall.sh --yes --purge
left=$(ls -A . storage/app/public storage/logs database | grep -E 'env|sqlite|avatars|laravel|backups|family' || true)
check "with --purge the data is gone" "$([ "$rc" = 0 ] && [ -z "$left" ] && echo 1 || { echo "left: $left" >>"$tmp/log"; echo 0; })"
check "and the files of the program are as they were" "$([ -z "$(git status --porcelain)" ] && echo 1 || { git status --porcelain >>"$tmp/log"; echo 0; })"
exit "$bad"
