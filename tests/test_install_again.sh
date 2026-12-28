#!/usr/bin/env bash
# install.sh run again over an install: address, port, database, mail and keys stay, unless a flag says otherwise, and no
# empty database is started next to the old one. Runs in a scratch folder with stand-ins for php, composer, node, npm and
# git: nothing is downloaded.
set -eu
root=$(cd "$(dirname "$0")/.." && pwd)
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
bad=0
check() { if [ "$2" = 1 ]; then echo "ok   $1"; else echo "FAIL $1"; sed 's/^/     /' "$tmp/log"; bad=1; fi; }
is() { if "$@" >/dev/null 2>&1; then echo 1; else echo 0; fi; }
stub() { printf '#!/bin/sh\n%s\n' "$2" >"$tmp/bin/$1"; chmod +x "$tmp/bin/$1"; }

fresh() {
  rm -rf "$tmp/bin" "$tmp/app"; mkdir -p "$tmp/bin" "$tmp/app/database"; rm -f "$tmp/php"
  stub composer :; stub npm :; stub node 'echo v24.0.0'; stub git 'echo v1'
  stub php 'echo "$*" >>"'"$tmp"'/php"; echo "P=${P:-}" >>"'"$tmp"'/php"
case "$*" in
  *PHP_VERSION*) echo 8.4.1 ;;
  -m) for m in mbstring openssl pdo tokenizer xml ctype fileinfo curl dom gd intl iconv pdo_sqlite pdo_mysql; do echo $m; done ;;
esac'
  cp "$root/install.sh" "$root/.env.example" "$tmp/app/"; : >"$tmp/app/artisan"
}
inst() { rc=0; (cd "$tmp/app" && env -i HOME="$tmp" PATH="$tmp/bin:$PATH" PHP_BIN=php NO_FAMILY=1 bash ./install.sh --yes --no-star "$@" </dev/null) >"$tmp/log" 2>&1 || rc=$?; }
has() { grep -qxF "$1" "$tmp/app/.env" && [ "$(grep -c "^${1%%=*}=" "$tmp/app/.env")" = 1 ]; }   # and no second line that says something else
all() { [ "$rc" = 0 ] || { echo 0; return; }; for l in "$@"; do has "$l" || { echo "missing: $l" >>"$tmp/log"; echo 0; return; }; done; echo 1; }
mode() { stat -c %a "$1" 2>/dev/null || stat -f %Lp "$1"; }

fresh; inst --port 18931 --admin me@example.test
check "first install" "$(all APP_URL=http://localhost:18931 HUB_PUBLIC_URL=http://localhost:18931 HUB_HOST=localhost SESSION_DOMAIN=null SUPERADMIN_EMAIL=me@example.test "DB_DATABASE=$tmp/app/database/database.sqlite" DB_QUEUE=hub APP_ENV=local MAIL_MAILER=log LOG_LEVEL=debug)"
check "the secrets and the accounts are for the owner of the files only" "$([ "$(mode "$tmp/app/.env")" = 600 ] && [ "$(mode "$tmp/app/database/database.sqlite")" = 600 ] && echo 1 || echo 0)"
check "without captcha keys the check is switched off on purpose" "$(all TURNSTILE_ENABLED=false)"
check "it has a secret" "$(is grep -qE '^HOP_SSO_SECRET=[0-9a-f]{64}$' "$tmp/app/.env")"
sed -i.bak 's#^APP_KEY=.*#APP_KEY=base64:mine#; s#^LINKHOP_URL=.*#LINKHOP_URL=http://localhost:18932#; s#^LINKHOP_ENABLED=.*#LINKHOP_ENABLED=true#' "$tmp/app/.env"; cp "$tmp/app/.env" "$tmp/before"

inst
check "again with no flags: .env stays as it was" "$([ "$rc" = 0 ] && is cmp "$tmp/before" "$tmp/app/.env" || echo 0)"
check "the server and family.list keep the port" "$([ "$(grep -c -- '--port=18931 ' "$tmp/app/start.sh")" = 1 ] && grep -qx "hub 18931 $tmp/app" "$tmp/app/family.list" && echo 1 || echo 0)"

inst --port 18941
check "--port moves the server and its address" "$([ "$(all APP_URL=http://localhost:18941 HUB_PUBLIC_URL=http://localhost:18941 APP_KEY=base64:mine LINKHOP_ENABLED=true)" = 1 ] && grep -q -- '--port=18941 ' "$tmp/app/start.sh" && echo 1 || echo 0)"
check "and the apps have to be told" "$(is grep -q 'HOP_HUB_URL' "$tmp/log")"

inst --url https://hub.example.test
check "--url changes the address and what depends on it" "$(all APP_URL=https://hub.example.test HUB_HOST=hub.example.test HUB_PUBLIC_URL=https://hub.example.test SESSION_DOMAIN=hub.example.test APP_ENV=production SESSION_SECURE_COOKIE=true LOG_LEVEL=warning)"
sed -i.bak 's#^HUB_PUBLIC_URL=.*#HUB_PUBLIC_URL=https://home.example.test#' "$tmp/app/.env"; inst --url https://id.example.test
check "another address for the home page stays" "$(all APP_URL=https://id.example.test HUB_PUBLIC_URL=https://home.example.test)"

chmod 666 "$tmp/app/database/database.sqlite"; inst
check "a database file opened for the web server stays open" "$([ "$(mode "$tmp/app/database/database.sqlite")" = 666 ] && echo 1 || echo 0)"
cp "$tmp/app/.env" "$tmp/before"; inst --db-path "$tmp/app/database/other.sqlite"
check "another database file: stops, nothing is made or changed" "$([ "$rc" = 1 ] && [ ! -e "$tmp/app/database/other.sqlite" ] && cmp -s "$tmp/before" "$tmp/app/.env" && grep -q 'nobody would find their account' "$tmp/log" && echo 1 || echo 0)"
inst --db mysql
check "another kind of database: the same" "$([ "$rc" = 1 ] && cmp -s "$tmp/before" "$tmp/app/.env" && echo 1 || echo 0)"

# MariaDB, mail, and a password with characters that need care
fresh; cat >"$tmp/app/.env" <<ENV
APP_NAME="My hub"
APP_KEY=base64:mine
APP_URL=https://hub.example.test
HUB_HOST=hub.example.test
HUB_PUBLIC_HOST=example.test
HUB_PUBLIC_URL=https://example.test
HOP_SSO_SECRET=0123456789012345678901234567890123456789
SUPERADMIN_EMAIL=me@example.test
ADMIN_EMAIL=me@example.test
DB_CONNECTION=mariadb
DB_HOST=db.example.test
DB_PORT=3307
DB_DATABASE=hop
DB_USERNAME=hop
DB_PASSWORD="'p\\\$a\"s\\\\s #1"
DB_QUEUE=mine
MAIL_MAILER=smtp
MAIL_HOST=mail.example.test
MAIL_PORT=2525
MAIL_USERNAME=me
MAIL_PASSWORD=mailpass
MAIL_FROM_ADDRESS=me@example.test
ENV
cp "$tmp/app/.env" "$tmp/before"; inst
check "an install on MariaDB is left as it is" "$([ "$rc" = 0 ] && is cmp "$tmp/before" "$tmp/app/.env" || echo 0)"
check "the database is asked with the password as it is" "$([ "$rc" = 0 ] && grep -qF 'db.example.test 3307 hop hop' "$tmp/php" && grep -qxF "P='p\$a\"s\\s #1" "$tmp/php" && echo 1 || echo 0)"

for o in --port --url --db --mail-host --apps; do
  fresh; inst "$o"
  check "$o without a value: says so and stops" "$([ "$rc" = 2 ] && is grep -q -- "$o needs a value" "$tmp/log" || echo 0)"
done
exit "$bad"
