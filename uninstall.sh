#!/usr/bin/env bash
# HEL.ink: uninstall. Run it in the folder where HEL.ink is installed. --help lists the options.
APP='HEL.ink'; SLUG='hel-ink'; REPO='HEL.ink'; PORT_DEFAULT=8000
# ---------------------------------------------------------------------------
# Shared helpers (the same in every HOP installer). Plain bash 3.2+, no extras.
# ---------------------------------------------------------------------------
set -eu
set -o pipefail

if [ -t 1 ]; then
  B=$'\033[1m'; D=$'\033[2m'; R=$'\033[31m'; G=$'\033[32m'; Y=$'\033[33m'; C=$'\033[36m'; Z=$'\033[0m'
else
  B=''; D=''; R=''; G=''; Y=''; C=''; Z=''
fi
say()  { printf '%s\n' "$*"; }
hdr()  { printf '\n%s== %s ==%s\n' "$B" "$*" "$Z"; }
ok()   { printf ' %s✓%s %s\n' "$G" "$Z" "$*"; }
warn() { printf ' %s!%s %s\n' "$Y" "$Z" "$*" >&2; }
bad()  { printf ' %s✗%s %s\n' "$R" "$Z" "$*" >&2; }
die()  { bad "$*"; exit 1; }
have() { command -v "$1" >/dev/null 2>&1; }
# PHP_BIN: the interpreter for php, artisan and composer. Set it in the environment to override;
# otherwise php8.3 when it is installed (the version production runs), else php.
if [ -z "${PHP_BIN:-}" ]; then if have php8.3; then PHP_BIN=php8.3; else PHP_BIN=php; fi; fi
# composer_run ARGS...: composer under PHP_BIN (a phar or a script with a php shebang); other launchers run as they are.
composer_run() {
  local c; c="$(command -v composer)" || return 127
  if head -n 1 "$c" 2>/dev/null | grep php >/dev/null; then "$PHP_BIN" "$c" "$@"; else "$c" "$@"; fi
}

YES=0; DRY=0; STAR=ask; INTERACTIVE=0
[ -t 0 ] && INTERACTIVE=1
# Run through "curl ... | bash": stdin is the script, so ask on the terminal instead.
claim_tty() {
  [ "$INTERACTIVE" = 1 ] && return 0
  case " $* " in *" --yes "*|*" -y "*) return 0 ;; esac
  if (: </dev/tty) 2>/dev/null; then exec </dev/tty; INTERACTIVE=1; fi
}

# ask VAR "Question" "default": skips the question when VAR is already set
# (by a flag or the environment), and takes the default with --yes.
ask() {
  local var="$1" q="$2" def="${3-}" cur reply
  eval "cur=\${$var-}"
  [ -n "$cur" ] && return 0
  if [ "$YES" = 1 ] || [ "$INTERACTIVE" = 0 ]; then eval "$var=\$def"; return 0; fi
  if [ -n "$def" ]; then printf ' %s?%s %s %s[%s]%s ' "$C" "$Z" "$q" "$D" "$def" "$Z"; else printf ' %s?%s %s ' "$C" "$Z" "$q"; fi
  IFS= read -r reply || reply=''
  eval "$var=\${reply:-\$def}"
}
# ask_secret VAR "Question": no echo; empty means "generate" or "skip" for the caller.
ask_secret() {
  local var="$1" q="$2" cur reply
  eval "cur=\${$var-}"
  [ -n "$cur" ] && return 0
  if [ "$YES" = 1 ] || [ "$INTERACTIVE" = 0 ]; then eval "$var=''"; return 0; fi
  printf ' %s?%s %s ' "$C" "$Z" "$q"
  IFS= read -rs reply || reply=''; printf '\n'
  eval "$var=\$reply"
}
# choose VAR "Question" default opt...: the answer is one of the options.
choose() {
  local var="$1" q="$2" def="$3" cur a ok_=0; shift 3
  eval "cur=\${$var-}"
  if [ -n "$cur" ]; then for a in "$@"; do [ "$a" = "$cur" ] && ok_=1; done; [ $ok_ = 1 ] && return 0; die "--$var: '$cur' is not one of: $*"; fi
  if [ "$YES" = 1 ] || [ "$INTERACTIVE" = 0 ]; then eval "$var=\$def"; return 0; fi
  while :; do
    ask _pick "$q ($*)" "$def"; a="$_pick"; _pick=''
    for ok_ in "$@"; do [ "$ok_" = "$a" ] && { eval "$var=\$a"; return 0; }; done
    warn "Please type one of: $*"
  done
}
# confirm "Question" y|n: true when the answer is yes.
confirm() {
  local q="$1" def="${2:-y}" reply hint='[Y/n]'
  [ "$def" = n ] && hint='[y/N]'
  if [ "$YES" = 1 ] || [ "$INTERACTIVE" = 0 ]; then [ "$def" = y ]; return; fi
  printf ' %s?%s %s %s%s%s ' "$C" "$Z" "$q" "$D" "$hint" "$Z"
  IFS= read -r reply || reply=''
  case "${reply:-$def}" in y|Y|yes|YES|Yes) return 0 ;; *) return 1 ;; esac
}
# proceed "Question": like confirm (default no), but --yes means yes. For steps the person asked for by name.
proceed() { [ "$YES" = 1 ] && return 0; confirm "$1" n; }
rand_hex() { if have openssl; then openssl rand -hex "$1"; else od -An -N"$1" -tx1 /dev/urandom | tr -d ' \n'; fi; }

# set_env FILE KEY VALUE: replace "KEY=" or "#KEY=", or append. The new content is written to a
# temporary file next to FILE (same owner and mode, never wider than FILE) and renamed over it, so
# a full disk or an interrupted run cannot leave a cut-off .env behind.
set_env() {
  local f="$1" k="$2" v="$3" tmp pat
  case "$v" in *[[:space:]\#\"\'\$\\]*|'') v="\"$(printf '%s' "$v" | sed 's/[\\"$]/\\&/g')\"" ;; esac
  tmp="$(umask 077; mktemp "$f.XXXXXX")" || return 1
  trap 'rm -f "$tmp"; trap - RETURN' RETURN
  [ ! -e "$f" ] || cp -p "$f" "$tmp" || return 1
  # A line in use comes before one behind a #: that one can be a sentence about the setting.
  pat="^#?[ $(printf '\t')]*${k}="; if grep -q "^${k}=" "$f" 2>/dev/null; then pat="^${k}="; fi
  if grep -qE "$pat" "$f" 2>/dev/null; then
    K="$k" V="$v" P="$pat" awk 'BEGIN{d=0; k=ENVIRON["K"]; v=ENVIRON["V"]; p=ENVIRON["P"]} { if (!d && $0 ~ p) { print k "=" v; d=1 } else print }' "$f" >"$tmp" || return 1
  else
    { cat "$f" 2>/dev/null || true; printf '%s=%s\n' "$k" "$v"; } >"$tmp" || return 1
  fi
  mv -f "$tmp" "$f"
}
# get_env FILE KEY: the value, without the quotes and escapes set_env adds.
get_env() {
  [ -f "$1" ] || return 0
  local raw; raw="$(sed -n "s/^$2=//p" "$1" 2>/dev/null | sed -n 1p)"
  case "$raw" in \"*\") raw="${raw#\"}"; raw="${raw%\"}"; raw="$(printf '%s' "$raw" | sed 's/\\\([\\"$]\)/\1/g')" ;; esac
  printf '%s\n' "$raw"
}
# A path in a line that is printed for copying: quoted, so that a space in it does not cut it in two.
q() { printf '%q' "$1"; }

# In a pipe the last command reads to the end (no grep -q, no head): under pipefail a reader that stops early can make the
# whole line fail. Knock first: without root, lsof does not see the program of another user, such as Docker's.
port_free() {
  if (exec 3<>"/dev/tcp/127.0.0.1/$1") 2>/dev/null; then return 1; fi
  if have lsof; then ! lsof -nP -iTCP:"$1" -sTCP:LISTEN >/dev/null 2>&1
  elif have ss; then ! ss -ltn "sport = :$1" 2>/dev/null | grep LISTEN >/dev/null; fi
}
free_port() { local p="$1"; while ! port_free "$p"; do p=$((p + 1)); done; echo "$p"; }
disk_free_mb() { df -Pm "${1:-.}" 2>/dev/null | awk 'NR==2{print $4}'; }
version_ge() { [ "$(printf '%s\n%s\n' "$2" "$1" | sort -V | sed -n 1p)" = "$2" ]; }  # version_ge HAVE NEED
open_url() { if have open; then open "$1" >/dev/null 2>&1 || true; elif have xdg-open; then xdg-open "$1" >/dev/null 2>&1 || true; else say "   $1"; fi; }

# After a good install: one question, never silent, never repeated, nothing sent anywhere.
star_prompt() {
  local url="https://github.com/navi-crwn/$REPO"
  [ "$STAR" = no ] && { say "   ${D}If you like $APP: $url${Z}"; return 0; }
  if [ "$STAR" = yes ] || confirm "Open the GitHub page of $APP so you can star it?" y; then
    if have gh && gh auth status >/dev/null 2>&1 && confirm "Star it right now with your GitHub login (gh)?" n; then
      gh api -X PUT "user/starred/navi-crwn/$REPO" >/dev/null 2>&1 && ok "Starred. Thank you!" || { warn "Could not star it; opening the page instead."; open_url "$url"; }
    else
      open_url "$url"
    fi
  fi
  say "   ${D}GitHub: $url${Z}"
}

# Run a step, show it, stop with a clear message when it fails.
step() { local msg="$1"; shift; printf ' %s…%s %s\n' "$D" "$Z" "$msg"; if [ "$DRY" = 1 ]; then say "   (dry run)$(printf ' %q' "$@")"; return 0; fi; "$@" || die "Step failed: $msg"; }

common_usage() {
cat <<USAGE
Options:
  -y, --yes             No questions: use the defaults and any flags below
      --dir DIR         Install into DIR (default: this folder, or ~/$SLUG when run from a download)
      --name NAME       Name of your site, shown in the pages
      --url URL         Public address (default http://localhost:PORT)
      --port N          Port for the built-in server (default $PORT_DEFAULT)
      --run MODE        $RUN_MODES
      --hub MODE        existing | new | standalone$HUB_NOTE
      --hub-url URL     Address of the HOP ID hub (with --hub existing)
      --hub-secret S    Shared app secret (or set HOP_SSO_SECRET in the environment)
      --star / --no-star
      --dry-run         Show the steps without running them
  -h, --help
USAGE
}
main() {
# ---------------------------------------------------------------------------
# Uninstall HEL.ink (Laravel). By default only the generated parts go (installed
# packages, built files, start script). Your data goes only if you say so.
# ---------------------------------------------------------------------------
PURGE=0; IS_HUB=1
while [ $# -gt 0 ]; do
  case "$1" in
    -y|--yes) YES=1 ;; --dry-run) DRY=1 ;; --purge) PURGE=1 ;;
    -h|--help) say "Usage: ./uninstall.sh [--purge] [--yes] [--dry-run]"; say "  --purge  also delete .env and its copies, the SQLite file, uploads, logs and backups (asks you to type the site name)"; exit 0 ;;
    *) bad "Unknown option: $1"; exit 2 ;;
  esac; shift
done
SELF_DIR="$(cd "$(dirname "${BASH_SOURCE[0]:-$0}")" && pwd)"
cd "$SELF_DIR"
[ -f artisan ] || die "Run this from the HEL.ink folder (artisan not found here)."
hdr "Uninstalling HEL.ink from $SELF_DIR"

DBC="$(get_env .env DB_CONNECTION)"; DBF="$(get_env .env DB_DATABASE)"
[ "$DBC" != sqlite ] || [ -n "$DBF" ] || DBF="database/database.sqlite"
case "$DBF" in "$SELF_DIR"/*) DBF="${DBF#"$SELF_DIR"/}" ;; esac
# --purge takes what the hub made itself, by name. What somebody else put next to it stays, and so does a folder that is a
# link or a disk of its own; both are listed at the end.
at() { case "$1" in /*) printf '%s' "$1" ;; *) printf '%s/%s' "$SELF_DIR" "${1#./}" ;; esac; }
mount_of() { df -P "$1" 2>/dev/null | awk 'NR==2 { sub(/^.*% +/, ""); print }'; }
HOME_DISK="$(mount_of .)"
# our_own PATH: a real file or folder of this install, not reached through a link and not on another disk.
our_own() {
  local d="$1"
  while [ "$d" != . ]; do [ ! -L "$d" ] || return 1; d="$(dirname "$d")"; done
  [ "$(mount_of "$1")" = "$HOME_DISK" ]
}
GO_FILES=(); GO_DIRS=(); APART=(); DB_GOES=0; DB_LOST=0
if [ "$PURGE" = 1 ]; then
  if [ "$DBC" = sqlite ] && [ "$IS_HUB" = 1 ]; then
    if [ -f "$DBF" ] && [ ! -L "$DBF" ]; then
      DB_GOES=1
      for f in "$DBF" "$DBF-wal" "$DBF-shm" "$DBF-journal"; do [ ! -f "$f" ] || GO_FILES+=("$f"); done
    elif [ -e "$DBF" ]; then APART+=("$(at "$DBF")")
    else DB_LOST=1; fi
  fi
  n='[0-9][0-9]'; day="$n$n$n$n-$n$n$n"
  for f in .env .env.backup-* family.list \
    backups/database-$day.sqlite backups/database-$day.sqlite-wal backups/database-$day.sqlite-shm backups/hub-db-$day.sqlite backups/*-$day.sql \
    storage/app/changelog.json storage/logs/*.log storage/framework/down storage/framework/maintenance.php storage/framework/schedule-* storage/framework/disposable_email_blocklist.conf; do
    if our_own "$f" && [ -f "$f" ]; then GO_FILES+=("$f"); elif [ -e "$f" ]; then APART+=("$(at "$f")"); fi
  done
  for d in storage/app/public/avatars storage/app/private/feedback storage/app/threat-feeds storage/framework/sessions storage/framework/cache storage/framework/views; do
    [ -d "$d" ] || continue
    if our_own "$d"; then GO_DIRS+=("$d"); else APART+=("$(at "$d")"); fi
  done
fi
say "  Will remove:     vendor/  node_modules/  public/build  public/storage (link)  start.sh  cached files"
if [ "$PURGE" = 1 ]; then
  say "  ${R}Will also delete your data:${Z}"
  for f in ${GO_FILES[@]+"${GO_FILES[@]}"}; do say "    $(at "$f")"; done
  for d in ${GO_DIRS[@]+"${GO_DIRS[@]}"}; do say "    $(at "$d")/  (everything in it)"; done
  [ "$DB_GOES" = 0 ] || say "  The database is $(at "$DBF"), with everything LinkHop and BioHop keep in it."
  [ "$DB_LOST" = 0 ] || say "  The database $(at "$DBF") was not found, so it is not deleted. If it is on another disk, connect that disk first."
  case "$DBC" in mysql|mariadb) say "  The database $DBF is not touched: drop it yourself if you want it gone." ;; esac
  if [ "${#APART[@]}" -gt 0 ]; then
    say "  Will keep, because it is a link, a folder or on another disk (look at it yourself):"
    for f in "${APART[@]}"; do say "    $f"; done
  fi
else
  say "  Will keep:       .env  database  uploads  logs  (run with --purge to remove them too)"
fi
PORT="$(sed -n 's/.* serve .*--port=\([0-9]*\).*/\1/p' start.sh 2>/dev/null | sed -n 1p || true)"
if [ -n "$PORT" ] && ! port_free "$PORT"; then warn "Something answers on port $PORT, probably HEL.ink. Stop it first (Ctrl+C in its window, or stop its service)."; fi
if [ "$IS_HUB" = 1 ]; then warn "This is the hub. The other HOP apps sign in through it: they stop working without it."; fi
if [ "$IS_HUB" = 1 ] && [ -f family.list ] && grep -qvE '^[[:space:]]*(#|$|hub )' family.list; then
  warn "These HOP apps on this computer use this hub (family.list):"
  grep -vE '^[[:space:]]*(#|$|hub )' family.list | while read -r s p d; do say "     $s  $d" >&2; done
  say "  ${D}Remove them first with: ./install-family.sh --remove APP (or each app's ./uninstall.sh)${Z}" >&2
fi
if [ "$PURGE" = 1 ] && [ "$DBC" = sqlite ] && [ "$IS_HUB" = 0 ]; then warn "The SQLite file is shared with the hub; this app will NOT delete it. Only its own tables stay unused."; fi
proceed "Continue?" || { say "Nothing was changed."; exit 0; }
if [ "$PURGE" = 1 ] && [ "$YES" = 0 ]; then
  NAME="$(get_env .env APP_NAME)"; NAME="${NAME:-HEL.ink}"
  ask CONFIRM_NAME "Type the site name ($NAME) to confirm deleting your data" ""
  [ "$CONFIRM_NAME" = "$NAME" ] || die "Not confirmed: nothing was changed."
fi

rm_() { for p in "$@"; do if [ -e "$p" ] || [ -L "$p" ]; then if [ "$DRY" = 1 ]; then say "   (dry run) rm -rf $p"; else rm -rf "$p" && ok "Removed $p"; fi; fi; done; }
[ "$DRY" = 1 ] || "$PHP_BIN" artisan queue:restart >/dev/null 2>&1 || true
rm_ vendor node_modules public/build public/hot start.sh bootstrap/cache/*.php
if [ -L public/storage ]; then rm_ public/storage; elif [ -e public/storage ]; then warn "Left alone: $SELF_DIR/public/storage is a folder of its own, not the usual link. Look what is in it."; fi
LEFT=''
if [ "$PURGE" = 1 ]; then
  for f in ${GO_FILES[@]+"${GO_FILES[@]}"}; do
    if [ "$DRY" = 1 ]; then say "   (dry run) rm $(q "$f")"; else rm -f "$f" && ok "Removed $f"; fi
  done
  # The .gitignore files in these folders belong to the program: without them update.sh sees a changed copy and stops.
  for d in ${GO_DIRS[@]+"${GO_DIRS[@]}"}; do
    if [ "$DRY" = 1 ]; then say "   (dry run) empty $d"; continue; fi
    find "$d" -xdev -mindepth 1 ! -type d ! -name .gitignore -exec rm -f {} +
    find "$d" -xdev -mindepth 1 -depth -type d -exec rmdir {} + 2>/dev/null || true
    ok "Emptied $d"
  done
  if [ "$DRY" = 0 ]; then
    rmdir backups storage/app/public/avatars storage/app/private/feedback storage/app/threat-feeds 2>/dev/null || true
    # The folder of a database outside this one: only when nothing else is in it.
    if [ "$DB_GOES" = 1 ]; then case "$DBF" in /*) rmdir "$(dirname "$DBF")" 2>/dev/null && ok "Removed the empty folder $(dirname "$DBF")" || true ;; esac; fi
    # What git does not know is not the program's. Without git: the places where the hub keeps its own files.
    if [ -e .git ] && have git; then LEFT="$(git -c core.quotePath=false ls-files --others --directory --no-empty-directory 2>/dev/null || true)"
    else LEFT="$(find .env* backups storage database/*.sqlite* ! -type d ! -name .gitignore ! -name .env.example 2>/dev/null || true)"; fi
  fi
fi
hdr "Done"
if [ "$DRY" = 1 ]; then ok "Dry run finished: nothing was removed"; else ok "HEL.ink was removed from this folder."; fi
if [ -n "$LEFT" ]; then
  say "  Not made by HEL.ink, or a link or a disk of its own, so still there:"
  printf '%s\n' "$LEFT" | sed -n 1,20p | while IFS= read -r f; do say "    $(at "$f")"; done
  n="$(printf '%s\n' "$LEFT" | wc -l)"; [ "$n" -le 20 ] || say "    and $((n - 20)) more"
  say "  Move what you want to keep before you delete the folder."
fi
case "$SELF_DIR" in
  /|"${HOME:-/}") say "  The folder itself ($SELF_DIR) stays." ;;
  *) say "  The folder itself ($SELF_DIR) is still here: delete it yourself when you are sure:  rm -rf $(q "$SELF_DIR")" ;;
esac
say "  Services you created by hand (systemd, supervisor, nginx, cron lines) are not touched: remove those yourself."

}
main "$@"; exit $?
