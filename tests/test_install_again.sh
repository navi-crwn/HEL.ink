#!/usr/bin/env bash
# install.sh run again over an install: address, port, database, mail and keys stay, unless a flag says otherwise, and no
# empty database is started next to the old one. Runs in a scratch folder with stand-ins for php, composer, node, npm and
# git: nothing is downloaded.
set -eu
root=$(cd "$(dirname "$0")/.." && pwd)
tmp=$(mktemp -d); old=''; trap '[ -z "$old" ] || kill "$old" 2>/dev/null || true; rm -rf "$tmp"' EXIT
real=$(command -v "${PHP_BIN:-php}")   # a real web server, to have a port that answers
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

# Who can reach the built-in server: this computer only, unless the address is this server under the name others use.
serves() { [ "$rc" = 0 ] && grep -q -- "serve --host=$1 --port=$2 " "$tmp/app/start.sh" && grep -q "$3" "$tmp/log" && echo 1 || echo 0; }
fresh; inst --url http://hub.example.test:19102
check "an address in the network with its own port: open to other computers" "$(serves 0.0.0.0 19102 'Other computers can open it too')"
inst
check "again with no flags: still open to them" "$(serves 0.0.0.0 19102 'Other computers can open it too')"
inst --url http://hub.example.test:19105
check "another port in the address moves the server" "$(serves 0.0.0.0 19105 'Other computers can open it too')"
inst --url http://hub.example.test --port 19102
check "without that port in the address a proxy has to answer" "$(serves 127.0.0.1 19102 'pass it on to http://127.0.0.1:19102')"
inst --url https://hub.example.test
check "with https too" "$(serves 127.0.0.1 19102 'pass it on to http://127.0.0.1:19102')"
fresh; inst --url http://localhost:19102
check "localhost stays on this computer" "$(serves 127.0.0.1 19102 'this computer only')"
check "and needs no proxy" "$(if grep -q 'pass it on' "$tmp/log"; then echo 0; else echo 1; fi)"

fresh; inst --port 19101 --admin me@example.test
check "first install" "$(all APP_URL=http://localhost:19101 HUB_PUBLIC_URL=http://localhost:19101 HUB_HOST=localhost SESSION_DOMAIN=null SUPERADMIN_EMAIL=me@example.test "DB_DATABASE=$tmp/app/database/database.sqlite" DB_QUEUE=hub APP_ENV=local MAIL_MAILER=log LOG_LEVEL=debug)"
check "the secrets and the accounts are for the owner of the files only" "$([ "$(mode "$tmp/app/.env")" = 600 ] && [ "$(mode "$tmp/app/database/database.sqlite")" = 600 ] && echo 1 || echo 0)"
check "without captcha keys the check is switched off on purpose" "$(all TURNSTILE_ENABLED=false)"
check "it has a secret" "$(is grep -qE '^HOP_SSO_SECRET=[0-9a-f]{64}$' "$tmp/app/.env")"
sed -i.bak 's#^APP_KEY=.*#APP_KEY=base64:mine#; s#^LINKHOP_URL=.*#LINKHOP_URL=http://localhost:19102#; s#^LINKHOP_ENABLED=.*#LINKHOP_ENABLED=true#' "$tmp/app/.env"; cp "$tmp/app/.env" "$tmp/before"

inst
check "again with no flags: .env stays as it was" "$([ "$rc" = 0 ] && is cmp "$tmp/before" "$tmp/app/.env" || echo 0)"
check "the server and family.list keep the port" "$([ "$(grep -c -- '--port=19101 ' "$tmp/app/start.sh")" = 1 ] && grep -qx "hub 19101 $tmp/app" "$tmp/app/family.list" && echo 1 || echo 0)"

inst --port 19111
check "--port moves the server and its address" "$([ "$(all APP_URL=http://localhost:19111 HUB_PUBLIC_URL=http://localhost:19111 APP_KEY=base64:mine LINKHOP_ENABLED=true)" = 1 ] && grep -q -- '--port=19111 ' "$tmp/app/start.sh" && echo 1 || echo 0)"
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

# the disk with the accounts is not connected: no empty database in its place
fresh; inst --port 19101; sed -i.bak 's#^APP_KEY=.*#APP_KEY=base64:mine#' "$tmp/app/.env"; mv "$tmp/app/database/database.sqlite" "$tmp/away.sqlite"; cp "$tmp/app/.env" "$tmp/before"; inst
check "without the file of the old database: stops, makes no empty one" "$([ "$rc" = 1 ] && grep -q 'that file is not there' "$tmp/log" && [ ! -e "$tmp/app/database/database.sqlite" ] && cmp -s "$tmp/before" "$tmp/app/.env" && echo 1 || echo 0)"

# Lines to copy, for a folder with a space, a quote and a percent sign in its name.
fresh; odd="$tmp/my 50% hub's"; rm -rf "$odd"; cp -R "$tmp/app" "$odd"
inst_odd() { rc=0; (cd "$odd" && env -i HOME="$tmp" PATH="$tmp/bin:$PATH" PHP_BIN=php NO_FAMILY=1 bash ./install.sh --yes --no-star --port 19103 </dev/null) >"$tmp/log" 2>&1 || rc=$?; }
inst_odd
goes_there() { (cd / && eval "$1" && [ "$(pwd -P)" = "$(cd "$odd" && pwd -P)" ]) && echo 1 || echo 0; }
check "the line to start it can be copied" "$([ "$rc" = 0 ] && goes_there "$(sed -n 's/.*Start it:[^c]*\(cd .*\) && .*/\1/p' "$tmp/log")" || echo 0)"
line="$(sed -n 's/.*cron line:.*\* \(cd .*\) && .*/\1/p' "$tmp/log")"   # cron turns \% into % before the shell sees the line
check "so can the cron line" "$(case "$line" in *'\%'*) goes_there "$(printf '%s' "$line" | sed 's/\\%/%/g')" ;; *) echo 0 ;; esac)"
line="$(sed -n 's/.*On this computer:  \(.*\) --add APP.*/\1/p' "$tmp/log")"
check "and the line that adds an app" "$(eval "set -- $line"; [ "$#" = 1 ] && [ "$1" = "$odd/install-family.sh" ] && echo 1 || echo 0)"

# A copy that still runs: start.sh starts nothing next to it, and install.sh says so.
answer() { "$real" -S 127.0.0.1:19103 -t "$tmp/empty" >/dev/null 2>&1 & old=$!; for i in 1 2 3 4 5 6 7 8 9 10 11 12; do (exec 3<>/dev/tcp/127.0.0.1/19103) 2>/dev/null && return; sleep 0.25; done; }
mkdir -p "$tmp/empty"; answer
: >"$tmp/php"; rc=0; (cd / && PATH="$tmp/bin:$PATH" bash "$odd/start.sh") >"$tmp/log" 2>&1 || rc=$?
check "start.sh next to a copy that still runs says so and starts nothing" "$([ "$rc" = 1 ] && grep -q 'already answers on port 19103' "$tmp/log" && [ ! -s "$tmp/php" ] && echo 1 || echo 0)"
inst_odd; check "install.sh next to a copy that still runs says so" "$([ "$rc" = 0 ] && grep -q 'Port 19103 is in use' "$tmp/log" && echo 1 || echo 0)"
# The helpers that the scripts share, with an lsof that does not see the other program (it belongs to another user) and without openssl.
for script in install.sh update.sh uninstall.sh install-family.sh; do
  helper() { (set -eu -o pipefail; have() { [ "$1" = "$with" ]; }; lsof() { return 1; }; ss() { seq 1 50000; echo LISTEN; seq 1 50000; }; eval "$(sed -n "/^$1() {/,/^}/p" "$root/$script" | sed "/^$1() {.*}\$/q")"; "$@"); }
  : >"$tmp/log"
  with=lsof; check "$script: a port that another user's program has is not free" "$(if helper port_free 19103; then echo 0; else echo 1; fi)"
  check "$script: a port that nobody has is free" "$(is helper port_free 19109)"
  with=ss; check "$script: a long answer of ss is read to its end" "$(if helper port_free 19109; then echo 0; else echo 1; fi)"
  with=none; hex="$(helper rand_hex 32)" && r=1 || r=0
  check "$script: a secret without openssl" "$(case "$hex" in *[!0-9a-f]*) echo 0 ;; *) [ "${#hex}" = 64 ] && echo "$r" || echo 0 ;; esac)"
done
cp "$root/start-all.sh" "$tmp/app/"; mkdir -p "$tmp/my links"; printf '#!/bin/sh\necho started >"$(dirname "$0")/ran"\n' >"$tmp/my links/start.sh"; chmod +x "$tmp/my links/start.sh"
printf '# list\nhub 19103 %s\nlinkhop 19104 %s\n' "$odd" "$tmp/my links" >"$tmp/app/family.list"
rc=0; bash "$tmp/app/start-all.sh" >"$tmp/log" 2>&1 </dev/null || rc=$?
check "start-all.sh skips what runs already and starts the rest" "$([ "$rc" = 0 ] && grep -q 'Skipping hub: something already answers' "$tmp/log" && [ -e "$tmp/my links/ran" ] && echo 1 || echo 0)"
kill "$old" 2>/dev/null || true; old=''
: >"$tmp/php"; (cd / && PATH="$tmp/bin:$PATH" bash "$odd/start.sh") >"$tmp/log" 2>&1 || true
check "with the port free, start.sh starts all three" "$([ "$(grep -c '^artisan ' "$tmp/php")" = 3 ] && echo 1 || echo 0)"

# install-family.sh: an app in a folder with a space
cp "$root/install-family.sh" "$tmp/app/"; : >"$tmp/app/.env"; printf '#!/bin/sh\npwd >"%s/where"\n' "$tmp" >"$tmp/my links/uninstall.sh"; chmod +x "$tmp/my links/uninstall.sh"
family() { rc=0; (cd "$tmp" && PATH="$tmp/bin:$PATH" PHP_BIN=php bash "$tmp/app/install-family.sh" "$@" </dev/null) >"$tmp/log" 2>&1 || rc=$?; }
family --yes --dry-run --hub-dir "$tmp/app" --remove linkhop
check "install-family.sh finds an app in a folder with a space" "$([ "$rc" = 0 ] && [ "$(cat "$tmp/where")" = "$(cd "$tmp/my links" && pwd)" ] && echo 1 || echo 0)"
family --hub-dir
check "install-family.sh --hub-dir without a value: says so and stops" "$([ "$rc" = 2 ] && grep -q -- '--hub-dir needs a value' "$tmp/log" && echo 1 || echo 0)"

for o in --port --url --db --mail-host --apps; do
  fresh; inst "$o"
  check "$o without a value: says so and stops" "$([ "$rc" = 2 ] && is grep -q -- "$o needs a value" "$tmp/log" || echo 0)"
done
exit "$bad"
