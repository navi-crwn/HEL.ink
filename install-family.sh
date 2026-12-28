#!/usr/bin/env bash
# HOP family: install the hub (HOP ID) and the apps you choose, connected, in one go. Run it from a clone, or straight from GitHub:
#   curl -fsSL https://raw.githubusercontent.com/navi-crwn/HEL.ink/main/install-family.sh | bash
# Add --yes to take every default. --help lists the options.
APP='the HOP family'; SLUG='hop-family'; REPO='HEL.ink'; PORT_DEFAULT=8000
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
# Install the HOP family on one computer: the HOP ID hub (HEL.ink) and the apps
# you pick, each in its own folder, already connected to the hub. Also adds one
# app later (--add), updates everything (--update) and removes one app (--remove).
# What is installed is listed in family.list in the hub's folder.
# ---------------------------------------------------------------------------
claim_tty "$@"
SELF_DIR="$(cd "$(dirname "${BASH_SOURCE[0]:-$0}")" 2>/dev/null && pwd || pwd)"
export NO_FAMILY=1   # the installers called from here do not offer the checklist themselves
BASE=''; APPS=''; APPS_SET=0; ADMIN=''; MAIL_HOST=''; MAIL_PORT=''; MAIL_USER=''; MAIL_FROM=''; HUB_DIR=''; HUB_PORT=''
MODE=install; TARGET=''
GIT_BASE="${HOP_GIT_BASE:-https://github.com/navi-crwn}"
RUN_MODES='-'; HUB_NOTE=''
ALL_APPS='linkhop biohop pixelhop notehop filehop payhop imperium'
usage() {
  cat <<U
Usage: ./install-family.sh [options]

Installs the HOP ID hub (HEL.ink) and the apps you choose, each in its own folder under one
base folder, already connected to each other. Meant for a first try on one computer, or a small server.
Every HOP app needs the hub; the admin tools of every app are in Imperium, the admin panel.

Options:
  -y, --yes             No questions: use the defaults and the flags below
      --dir DIR         Base folder (default ~/hop-family, or the folder around --hub-dir)
      --apps LIST       Comma list of: linkhop,biohop,pixelhop,notehop,filehop,payhop,imperium
                        "all" for every one, "none" for the hub only (the default with --yes)
      --hub-dir DIR     Use the hub that is already installed in DIR instead of installing one
      --hub-port N      Port of a new hub (default: the first free one from 8000)
      --add APP         Add one app to the family installed here (same as --apps APP with the hub found)
      --remove APP      Remove one app: runs its uninstall.sh and takes it off the hub
      --update          Update the hub and every app listed in family.list
      --admin EMAIL     Owner e-mail (you become the owner when you sign up with it)
      --mail-host H --mail-port N --mail-user U --mail-from ADDR   Outgoing e-mail for the hub (password: HOP_MAIL_PASSWORD)
      --no-star         Do not offer the GitHub star page at the end
      --dry-run         Show the steps without running them
  -h, --help
U
}
# The SMTP password is kept in a plain shell variable, never exported: only the hub installer gets it (see below).
MAIL_SECRET="${HOP_MAIL_PASSWORD:-}"; unset HOP_MAIL_PASSWORD
while [ $# -gt 0 ]; do
  case "$1" in
    --dir|--apps|--admin|--hub-dir|--hub-port|--add|--remove|--mail-*)
      case "${2:-}" in ''|--*) bad "$1 needs a value"; usage; exit 2 ;; esac ;;
  esac
  case "$1" in
    -y|--yes) YES=1 ;; --dry-run) DRY=1 ;; --no-star) STAR=no ;; --star) STAR=yes ;;
    --dir) BASE="$2"; shift ;; --apps) APPS="$2"; APPS_SET=1; shift ;; --admin) ADMIN="$2"; shift ;;
    --hub-dir) HUB_DIR="$2"; shift ;; --hub-port) HUB_PORT="$2"; shift ;;
    --add) MODE=add; TARGET="$2"; shift ;; --remove) MODE=remove; TARGET="$2"; shift ;; --update) MODE=update ;;
    --mail-host) MAIL_HOST="$2"; shift ;; --mail-port) MAIL_PORT="$2"; shift ;; --mail-user) MAIL_USER="$2"; shift ;; --mail-from) MAIL_FROM="$2"; shift ;;
    -h|--help) usage; exit 0 ;;
    *) bad "Unknown option: $1"; usage; exit 2 ;;
  esac; shift
done
case "$BASE" in "~"*) BASE="$HOME${BASE#\~}" ;; esac
case "$HUB_DIR" in "~"*) HUB_DIR="$HOME${HUB_DIR#\~}" ;; esac

app_repo() { case "$1" in linkhop) echo LinkHop ;; biohop) echo BioHop ;; pixelhop) echo PixelHop ;; notehop) echo NoteHop ;; filehop) echo FileHop ;; payhop) echo PayHop ;; imperium) echo Imperium ;; hub) echo HEL.ink ;; esac; }
app_what() { case "$1" in linkhop) echo 'short links and QR codes' ;; biohop) echo 'link-in-bio pages' ;; pixelhop) echo 'image hosting' ;; notehop) echo 'encrypted notes' ;; filehop) echo 'file converter in the browser' ;; payhop) echo 'payment QR and bill splitting' ;; imperium) echo 'admin panel: users, reports, settings of every app' ;; esac; }
app_tech() { case "$1" in linkhop|biohop) echo PHP ;; pixelhop|notehop|imperium) echo Go ;; filehop|payhop) echo 'Go + Node' ;; esac; }
app_port() { case "$1" in linkhop) echo 8001 ;; biohop) echo 8002 ;; pixelhop) echo 8080 ;; notehop) echo 8085 ;; imperium) echo 8090 ;; filehop) echo 8095 ;; payhop) echo 8105 ;; esac; }
is_app() { case " $ALL_APPS " in *" $1 "*) return 0 ;; esac; return 1; }
has_word() { case " $1 " in *" $2 "*) return 0 ;; esac; return 1; }

# A hub that is already here: --hub-dir, else BASE/hub (a family installed before), else nothing.
find_hub() {
  if [ -n "$HUB_DIR" ]; then
    [ -f "$HUB_DIR/artisan" ] && [ -f "$HUB_DIR/.env" ] || die "No installed hub in $HUB_DIR (artisan and .env not both there)."
    return 0
  fi
  local b="${BASE:-$HOME/hop-family}"
  if [ -f "$b/hub/artisan" ] && [ -f "$b/hub/.env" ]; then HUB_DIR="$b/hub"; return 0; fi
  # Run as <hub>/install-family.sh from an installed hub: that hub.
  if [ -f "$SELF_DIR/artisan" ] && [ -f "$SELF_DIR/.env" ] && [ -z "$BASE" ]; then HUB_DIR="$SELF_DIR"; fi
}
# The family list of the hub: "slug port folder" per line.
FAMILY_LIST=''
family_lines() { [ -n "$FAMILY_LIST" ] && [ -f "$FAMILY_LIST" ] && grep -vE '^[[:space:]]*(#|$)' "$FAMILY_LIST" || true; }
installed_apps() { family_lines | awk '$1 != "hub" {print $1}' | tr '\n' ' '; }
family_dir() { family_lines | while read -r s p d; do if [ "$s" = "$1" ]; then printf '%s\n' "$d"; fi; done | sed -n 1p; }   # the folder may have a space in it

# Normalise a list typed by a person or given with --apps: lower case, commas or spaces, names checked,
# "all" and "none" understood, every app once, in install order (LinkHop before BioHop, Imperium last).
normalise_apps() {
  local raw w out='' a
  raw="$(printf '%s' "$1" | tr 'A-Z,' 'a-z ')"
  for w in $raw; do
    case "$w" in
      all|a) out="$ALL_APPS" ;;
      none|n|hub) : ;;
      *) is_app "$w" || die "Unknown app '$w'. Choose from: $(echo "$ALL_APPS" | sed 's/ /, /g') (or all, none)."
         out="$out $w" ;;
    esac
  done
  local sorted=''
  for a in $ALL_APPS; do has_word "$out" "$a" && sorted="$sorted $a"; done
  printf '%s' "${sorted# }"
}

# The checklist: numbers tick and untick, a = all, n = none, Enter = go. Reads the terminal (also under curl | bash).
# Apps already in family.list are shown as installed and cannot be ticked again.
pick_apps() {
  local sel="$1" done_="$2" line w i a mark n
  while :; do
    say ""
    say "  ${B}Which apps do you want next to the hub?${Z}  (every app signs in with the hub's HOP ID)"
    i=0
    for a in $ALL_APPS; do
      i=$((i + 1))
      if has_word "$done_" "$a"; then mark="${G}[✓]${Z}"; n="${D}installed${Z}"
      elif has_word "$sel" "$a"; then mark='[x]'; n=''
      else mark='[ ]'; n=''; fi
      printf '   %s %d %-9s %-52s %s%s%s %s\n' "$mark" "$i" "$(app_repo "$a")" "$(app_what "$a")" "$D" "($(app_tech "$a"))" "$Z" "$n"
    done
    say "  ${D}Type numbers to tick or untick (for example: 3 5), a = all, n = none (hub only), Enter = go on${Z}"
    printf ' %s?%s ' "$C" "$Z"
    IFS= read -r line || line=''
    [ -n "$line" ] || break
    line="$(printf '%s' "$line" | tr ',' ' ')"
    for w in $line; do
      case "$w" in
        a|A|all) sel=''; for a in $ALL_APPS; do has_word "$done_" "$a" || sel="$sel $a"; done ;;
        n|N|none) sel='' ;;
        [1-9])
          a="$(echo "$ALL_APPS" | awk -v n="$w" '{print $n}')"
          if [ -z "$a" ]; then warn "There is no number $w."
          elif has_word "$done_" "$a"; then warn "$(app_repo "$a") is already installed."
          elif has_word "$sel" "$a"; then sel="$(printf ' %s ' "$sel" | sed "s/ $a / /g")"
          else sel="$sel $a"; fi ;;
        *) if is_app "$w"; then if has_word "$sel" "$w"; then sel="$(printf ' %s ' "$sel" | sed "s/ $w / /g")"; else sel="$sel $w"; fi
           else warn "'$w' is not a number from the list."; fi ;;
      esac
    done
  done
  PICKED="$(normalise_apps "$sel")"
}

# pick_port VAR START: the first port from START that is free and not taken by this run or family.list.
# No subshell, so the ports already given out are remembered.
USED=''
pick_port() {
  local p="$2"
  while ! port_free "$p" || has_word "$USED" "$p"; do p=$((p + 1)); done
  USED="$USED $p"
  eval "$1=\$p"
}

# --------------------------------------------------------------------------- --update
if [ "$MODE" = update ]; then
  find_hub; [ -n "$HUB_DIR" ] || die "No hub found. Give its folder with --hub-dir (or --dir with the family's base folder)."
  FAMILY_LIST="$HUB_DIR/family.list"
  hdr "Updating the HOP family in $HUB_DIR"
  family_lines | while read -r s p d; do say "  $(printf '%-9s' "$s") $d"; done
  confirm "Update all of them now? (each one saves a copy of its database first)" y || { say "Nothing was changed."; exit 0; }
  FLAGS=''; [ "$YES" = 1 ] && FLAGS="--yes"; [ "$DRY" = 1 ] && FLAGS="$FLAGS --dry-run"
  FAILED=''
  for s in hub $(installed_apps); do
    d="$(family_dir "$s")"; [ "$s" = hub ] && d="${d:-$HUB_DIR}"
    hdr "$(app_repo "$s")"
    if [ ! -x "$d/update.sh" ]; then warn "No update.sh in $d: skipped"; FAILED="$FAILED $s"; continue; fi
    # shellcheck disable=SC2086
    (cd "$d" && bash ./update.sh $FLAGS) </dev/null || { bad "$(app_repo "$s") did not update (see above)"; FAILED="$FAILED $s"; }
  done
  [ "$DRY" = 1 ] || (cd "$HUB_DIR" && "$PHP_BIN" artisan hop:apps 2>/dev/null) || true
  hdr "Done"
  if [ -n "$FAILED" ]; then bad "Not updated:$FAILED"; exit 1; fi
  ok "Everything is updated. Restart it: stop start-all.sh (Ctrl+C) and run $(q "$HUB_DIR/start-all.sh") again."
  exit 0
fi

# --------------------------------------------------------------------------- --remove APP
if [ "$MODE" = remove ]; then
  TARGET="$(normalise_apps "$TARGET")"
  case "$TARGET" in ''|*' '*) die "--remove takes one app name." ;; esac
  find_hub; [ -n "$HUB_DIR" ] || die "No hub found. Give its folder with --hub-dir."
  FAMILY_LIST="$HUB_DIR/family.list"
  d="$(family_dir "$TARGET")"
  [ -n "$d" ] || die "$(app_repo "$TARGET") is not in $FAMILY_LIST."
  hdr "Removing $(app_repo "$TARGET") ($d)"
  if [ -x "$d/uninstall.sh" ]; then
    FLAGS=''; [ "$YES" = 1 ] && FLAGS="--yes"; [ "$DRY" = 1 ] && FLAGS="$FLAGS --dry-run"
    # shellcheck disable=SC2086
    (cd "$d" && bash ./uninstall.sh $FLAGS) || die "$(app_repo "$TARGET")'s uninstall.sh stopped (see above)."
  else
    warn "No uninstall.sh in $d."
  fi
  # uninstall.sh normally does this itself; repeating it is harmless.
  [ "$DRY" = 1 ] || (cd "$HUB_DIR" && "$PHP_BIN" artisan hop:app-remove "$TARGET" >/dev/null 2>&1) || true
  ok "$(app_repo "$TARGET") is off the hub and out of start-all.sh. Its folder $d stays: delete it when you are sure."
  exit 0
fi

# --------------------------------------------------------------------------- install / --add
say "${B}HOP family${Z} installer"
say "${D}The hub (HOP ID) plus the apps you choose. Free and open source; nothing is sent anywhere.${Z}"
if [ "$MODE" = add ]; then
  APPS="$TARGET"; APPS_SET=1
  find_hub; [ -n "$HUB_DIR" ] || die "No hub found to add $TARGET to. Give its folder with --hub-dir, or install the family first (without --add)."
fi
[ -n "$HUB_DIR" ] && [ -z "$BASE" ] && BASE="$(dirname "$(cd "$HUB_DIR" 2>/dev/null && pwd || echo "$HUB_DIR")")"
hdr "A few questions (press Enter for the suggestion)"
ask BASE "Base folder for the family?" "$HOME/hop-family"
case "$BASE" in "~"*) BASE="$HOME${BASE#\~}" ;; esac
find_hub   # --hub-dir, or a hub installed here before (BASE/hub)
if [ -n "$HUB_DIR" ]; then
  HUB_DIR="$(cd "$HUB_DIR" && pwd)"
  FAMILY_LIST="$HUB_DIR/family.list"
  # The hub's own line, for a hub installed before family.list existed.
  if [ "$DRY" = 0 ] && ! family_lines | grep '^hub ' >/dev/null; then
    HP="$(get_env "$HUB_DIR/.env" APP_URL | sed -nE 's#^https?://[^/:]+:([0-9]+).*#\1#p')"
    printf '# HOP family on this computer: app port folder.\nhub %s %s\n' "${HP:-8000}" "$HUB_DIR" >>"$FAMILY_LIST"
  fi
fi
DONE="$(installed_apps)"
for p in $(family_lines | awk '{print $2}'); do USED="$USED $p"; done
if [ -n "$HUB_DIR" ]; then ok "Hub: $HUB_DIR ($(get_env "$HUB_DIR/.env" APP_URL))"; [ -n "$DONE" ] && ok "Already installed:$(for a in $DONE; do printf ' %s' "$(app_repo "$a")"; done)"; fi
if [ "$APPS_SET" = 1 ]; then
  APPS="$(normalise_apps "$APPS")"
elif [ "$YES" = 1 ] || [ "$INTERACTIVE" = 0 ]; then
  APPS=''   # no silent "every app": with --yes and no --apps, the hub only
else
  pick_apps "$(normalise_apps 'linkhop biohop')" "$DONE"; APPS="$PICKED"
fi
# Never twice: what family.list already has is skipped.
TODO=''; for a in $APPS; do if has_word "$DONE" "$a"; then warn "$(app_repo "$a") is already installed ($(family_dir "$a")): skipped"; else TODO="$TODO $a"; fi; done
APPS="${TODO# }"
[ -n "$HUB_DIR" ] && [ -z "$APPS" ] && { say "Nothing to add."; exit 0; }
WANT_GO=0; WANT_NODE=0
for a in $APPS; do case "$a" in pixelhop|notehop|imperium) WANT_GO=1 ;; filehop|payhop) WANT_GO=1; WANT_NODE=1 ;; esac; done
if [ -z "$HUB_DIR" ]; then
  ask ADMIN "Your e-mail (you become the owner of the family)?" ""
  if [ -z "$MAIL_HOST" ] && confirm "Set up outgoing e-mail for the hub now? (sign-up confirmation needs it; you can do it later)" n; then ask MAIL_HOST "SMTP host?" ""; fi
  if [ -n "$MAIL_HOST" ]; then
    ask MAIL_PORT "SMTP port?" 587; ask MAIL_USER "SMTP user name?" ""
    [ -n "$MAIL_SECRET" ] || ask_secret MAIL_SECRET "SMTP password (hidden)?"
    ask MAIL_FROM "Send e-mail from which address?" "${ADMIN:-hello@${MAIL_HOST#*.}}"
  fi
else
  [ -n "$ADMIN" ] || ADMIN="$(get_env "$HUB_DIR/.env" SUPERADMIN_EMAIL)"
fi

hdr "Checking this computer"
PROBLEMS=0
need() { bad "$1"; say "     ${D}$2${Z}"; PROBLEMS=$((PROBLEMS + 1)); }
have git && ok "git" || need "git is not installed" "macOS: xcode-select --install   ·   Debian/Ubuntu: sudo apt install git"
if have "$PHP_BIN" && version_ge "$("$PHP_BIN" -r 'echo PHP_VERSION;')" 8.3; then ok "PHP $("$PHP_BIN" -r 'echo PHP_VERSION;')"; else need "PHP 8.3 or newer is needed (the hub and the Laravel apps)" "macOS: brew install php   ·   Debian/Ubuntu: https://deb.sury.org"; fi
have composer && ok "Composer" || need "Composer is not installed" "https://getcomposer.org/download/"
if have node && version_ge "$(node -v | sed 's/^v//')" 20; then ok "Node $(node -v)"; else need "Node 20 or newer is needed" "https://nodejs.org or: brew install node"; fi
if [ "$WANT_GO" = 1 ]; then have go && ok "Go $(go env GOVERSION | sed 's/^go//')" || need "Go is needed for PixelHop, NoteHop, FileHop, PayHop and Imperium" "https://go.dev/dl (macOS: brew install go)"; fi
if [ "$WANT_NODE" = 1 ]; then have node && have npm && ok "Node $(node -v | sed 's/^v//') (FileHop and PayHop build their browser apps with it)" || need "Node 20.19+ with npm is needed for FileHop and PayHop" "https://nodejs.org"; fi
FREE="$(disk_free_mb "$HOME")"; [ "${FREE:-0}" -ge 4000 ] 2>/dev/null && ok "Disk: ${FREE} MB free" || warn "Less than 4 GB free (${FREE:-?} MB): the family needs about 3 GB"
[ "$PROBLEMS" -gt 0 ] && die "$PROBLEMS thing(s) to fix first (see above). Run this again when done; it is safe to repeat."

NEW_HUB=0
if [ -z "$HUB_DIR" ]; then
  NEW_HUB=1; HUB_DIR="$BASE/hub"; FAMILY_LIST="$HUB_DIR/family.list"
  if [ -n "$HUB_PORT" ]; then USED="$USED $HUB_PORT"; else pick_port HUB_PORT 8000; fi
fi
PORTS=''
for a in $APPS; do pick_port P "$(app_port "$a")"; PORTS="$PORTS $a:$P"; done
port_of() { printf '%s\n' $PORTS | awk -F: -v s="$1" '$1 == s {print $2}'; }

hdr "Summary"
say "  Folder      $BASE"
if [ "$NEW_HUB" = 1 ]; then say "  Hub         $HUB_DIR  (http://localhost:$HUB_PORT)"; else say "  Hub         $HUB_DIR  (installed)"; fi
if [ -z "$APPS" ]; then say "  Apps        none: the hub only (add some later with: $(q "$HUB_DIR/install-family.sh") --add APP)"; fi
for a in $APPS; do say "  $(printf '%-11s' "$(app_repo "$a")") $BASE/$a  (http://localhost:$(port_of "$a"))"; done
say "  Owner       ${ADMIN:-(not set)}"
has_word "$APPS" imperium || say "  ${D}Admin tools (users, reports, settings of every app) are in Imperium, the admin panel: add it any time with --add imperium.${Z}"
confirm "Install now? (a few minutes per app)" y || { say "Nothing was changed."; exit 0; }
[ "$DRY" = 1 ] && say "${Y}Dry run: nothing below is executed.${Z}"

mkdir -p "$BASE" 2>/dev/null || true
clone() { [ -f "$2/.git/HEAD" ] || [ -d "$2/.git" ] || step "Downloading $1" git clone --depth 1 "$GIT_BASE/$1.git" "$2"; }
TOTAL=0; for a in $APPS; do TOTAL=$((TOTAL + 1)); done; [ "$NEW_HUB" = 1 ] && TOTAL=$((TOTAL + 1))
N=0

if [ "$NEW_HUB" = 1 ]; then
  N=$((N + 1)); hdr "$N/$TOTAL: the hub (HOP ID)"
  mailflags=()
  [ -n "$MAIL_HOST" ] && mailflags=(--mail-host "$MAIL_HOST" --mail-port "$MAIL_PORT" --mail-user "$MAIL_USER" --mail-from "$MAIL_FROM")
  clone HEL.ink "$HUB_DIR"
  HOP_MAIL_PASSWORD="$MAIL_SECRET" step "Installing the hub" bash "$HUB_DIR/install.sh" --yes --no-star --dir "$HUB_DIR" --name HOP --url "http://localhost:$HUB_PORT" --port "$HUB_PORT" --db sqlite ${ADMIN:+--admin "$ADMIN"} ${mailflags[@]+"${mailflags[@]}"}
fi
unset MAIL_SECRET

FAILED=''
for a in $APPS; do
  N=$((N + 1)); R="$(app_repo "$a")"; P="$(port_of "$a")"
  hdr "$N/$TOTAL: $R"
  clone "$R" "$BASE/$a"
  OWNER=''; case "$a" in linkhop|biohop) [ -n "$ADMIN" ] && OWNER="$ADMIN" ;; esac   # the Go apps get their owner through the hub
  # --hub existing --hub-dir: the app registers itself at the hub (php artisan hop:app-add) and joins family.list.
  if ! (step "Installing $R" bash "$BASE/$a/install.sh" --yes --no-star --dir "$BASE/$a" --url "http://localhost:$P" --port "$P" --hub existing --hub-dir "$HUB_DIR" ${OWNER:+--admin "$OWNER"}); then
    bad "$R was not installed (see above). The others go on; run this again with --add $a when the cause is fixed."
    FAILED="$FAILED $a"
  fi
done

hdr "Done"
if [ "$DRY" = 1 ]; then ok "Dry run finished: nothing was installed"; else ok "The HOP family is in $BASE (list: $FAMILY_LIST)"; fi
[ -n "$FAILED" ] && bad "Not installed:$(for a in $FAILED; do printf ' %s' "$(app_repo "$a")"; done)"
if [ "$NEW_HUB" = 1 ] && [ "$DRY" = 0 ]; then
  # The old place of start-all.sh, kept for people who learnt it.
  printf '#!/usr/bin/env bash\nexec %q "$@"\n' "$HUB_DIR/start-all.sh" >"$BASE/start-all.sh"; chmod +x "$BASE/start-all.sh"
fi
say ""
say "  ${B}Start everything:${Z}  $(q "$HUB_DIR/start-all.sh")"
say "  ${B}Then open:${Z}"
if [ "$DRY" = 0 ]; then
  family_lines | while read -r s p d; do
    case "$s" in hub) say "    Hub (sign in and account)  $(get_env "$HUB_DIR/.env" APP_URL)" ;; *) say "    $(printf '%-26s' "$(app_repo "$s")") http://localhost:$p" ;; esac
  done
fi
say ""
say "  Sign up at the hub with ${ADMIN:-your e-mail}: the owner e-mail gets the admin role. Every app then signs you in through it."
[ -z "$MAIL_HOST" ] && [ "$NEW_HUB" = 1 ] && say "  ${D}No mail server: confirmation links are written to $HUB_DIR/storage/logs/.${Z}"
say "  Add an app later:     $(q "$HUB_DIR/install-family.sh") --add APP     (or see the hub's Admin → Apps page)"
say "  Update everything:    $(q "$HUB_DIR/install-family.sh") --update"
say "  Remove one app:       $(q "$HUB_DIR/install-family.sh") --remove APP"
say ""
if [ "$DRY" = 0 ] && [ -z "$FAILED" ]; then REPO=HEL.ink; APP='the HOP family'; star_prompt; fi
[ -z "$FAILED" ]

}
main "$@"; exit $?
