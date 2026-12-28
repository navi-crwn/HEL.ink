# Self-hosting the HOP family

Every piece of HOP is in a public repository under [github.com/navi-crwn](https://github.com/navi-crwn). You need no private repository, no access token and no account on hel.ink. Run one app with its hub, or the whole family on your own domain.

The short version for one computer or a small server:

```bash
curl -fsSL https://raw.githubusercontent.com/navi-crwn/HEL.ink/main/install-family.sh | bash
```

It installs the hub and the apps you pick, each in its own folder, already connected. The rest of this page explains what it does, so you can also do it by hand.

## The repositories

| Repository | What it is | Built with |
| --- | --- | --- |
| [navi-crwn/HEL.ink](https://github.com/navi-crwn/HEL.ink) | The hub: HOP ID accounts, sign-in for every app, the launcher, the family assets | PHP 8.3, Laravel, Node 20.19+ for the build |
| [navi-crwn/LinkHop](https://github.com/navi-crwn/LinkHop) | Short links, QR codes, click analytics | PHP 8.3, Laravel, Node |
| [navi-crwn/BioHop](https://github.com/navi-crwn/BioHop) | Link-in-bio pages | PHP 8.3, Laravel, Node |
| [navi-crwn/PixelHop](https://github.com/navi-crwn/PixelHop) | Image hosting | Go 1.27, or Docker, or a release binary |
| [navi-crwn/NoteHop](https://github.com/navi-crwn/NoteHop) | Encrypted notes | Go 1.27, or Docker |
| [navi-crwn/FileHop](https://github.com/navi-crwn/FileHop) | File conversion in the browser | Go 1.27 and Node 20.19+, or Docker |
| [navi-crwn/PayHop](https://github.com/navi-crwn/PayHop) | Payment QR codes and bill splitting in the browser | Go 1.27 and Node 20.19+, or Docker |
| [navi-crwn/Imperium](https://github.com/navi-crwn/Imperium) | The admin panel for the whole family (optional) | Go 1.27 |
| [navi-crwn/hop-auth](https://github.com/navi-crwn/hop-auth), [hop-ui](https://github.com/navi-crwn/hop-ui), [hop-safety](https://github.com/navi-crwn/hop-safety) | Shared PHP packages for the Laravel apps | Composer installs them for you |

## What each app needs

| App | HOP ID hub | Database | Imperium | Accounts |
| --- | --- | --- | --- | --- |
| Hub (HEL.ink) | is the hub | SQLite, MySQL or MariaDB | optional | everybody's; the hub alone gives accounts and the launcher |
| LinkHop | **required** | **the hub's database** | optional, but its admin pages live there | the hub's |
| BioHop | **required** | **the hub's database** | optional, but its admin pages live there | the hub's |
| PixelHop | installed with one | its own SQLite | optional, but its admin pages live there | "Sign in with HOP ID" |
| NoteHop | installed with one | its own SQLite | optional | "Sign in with HOP ID" |
| FileHop | installed with one | its own SQLite | optional | "Sign in with HOP ID"; converting needs no account |
| PayHop | installed with one | its own SQLite | optional | "Sign in with HOP ID"; only saved payment methods and history need it |
| Imperium | **required**: sign-in and the list of apps come from the hub | its own SQLite | is the admin panel | the hub's admins |

A PixelHop, NoteHop, FileHop or PayHop that was installed without a hub earlier keeps running, and `./update.sh` updates it and offers to join one.

The sign-in list in Settings shows where a sign-in came from. The hub reads that from two files on its own server: `storage/app/GeoLite2-City.mmdb` (place) and `storage/app/GeoLite2-ASN.mmdb` (network). LinkHop downloads both every week, so point `GEOLITE_CITY_DB` and `GEOLITE_ASN_DB` in the hub's `.env` at LinkHop's files, or make symbolic links; the hub's user must be able to read them. Without the files the list says "Unknown" and everything else works. The hub sends the address of a sign-in to an outside service only when you switch that service on with its `SEND_VISITOR_IP_TO_…=true` line, the same names as in LinkHop. All are off, a key alone switches nothing on, and the privacy page names each one you switch on.

LinkHop and BioHop share the hub's database: the hub owns the account tables (`users`, `api_tokens`, …), and each app runs only its own migrations, each with its own migrations table (`DB_MIGRATIONS_TABLE`).

API keys are made at the hub. LinkHop reads them in the shared database and PixelHop asks the hub; [api-keys.md](api-keys.md) has the limits you can set and the protocol.

### Shared pieces

- **hop/auth, hop/ui, hop/safety.** LinkHop and BioHop list these public GitHub repositories in `composer.json`, so `composer install` fetches them with no token. The hub carries its own copies under `packages/`.
- **Family assets (fonts, the floating app tiles, app marks).** The hub serves them under `/hop-assets/`. A hub that does not run on hel.ink also uses that copy for its own pages, so they make no request to hel.ink (set `HOP_ASSETS_BASE` in the hub's `.env` to change the address, or to an empty value to load them from hel.ink). The apps link to the copies on `https://hel.ink/hop-assets/` with integrity hashes and also bundle the manifest, so nothing has to be installed for them. If a visitor's browser cannot reach hel.ink, pages still work, with system fonts and without the floating tiles.
- **Imperium.** The admin panel for the whole family: users, content, abuse reports, settings, health and error reports. It can lock, suspend, sign out or delete an account in PixelHop, sign out, reset or delete one in NoteHop, and list every NoteHop account, also those without a HOP ID. It can mark pictures, albums and notes as adult or sensitive, and block a file in PixelHop so it cannot be uploaded again. Its repository also has the backup scripts of the hel.ink server. LinkHop, BioHop and PixelHop moved their admin pages there. Without Imperium their `/admin` shows a page that says so. You can still manage accounts in the hub's own admin pages (`/admin` on the hub) and use each app's command line (`php artisan …`, `pixelhop user add …`, `notehop takedown …`) and signed API. Imperium is only useful together with a hub.

## Install order

1. **The hub.** `install.sh` in HEL.ink, or by hand: `composer install`, `.env`, `php artisan key:generate`, `php artisan migrate`, `npm ci && npm run build`. Then `php artisan hop:owner you@example.org`: that address becomes the owner when it signs up.
2. **The apps.** Each repository has an `install.sh` that can connect to your hub (`--hub existing --hub-url … --hub-secret …`) or install one next to it (`--hub new`).
3. **Register the apps at the hub.** Set each app's address in the hub's `.env` (`LINKHOP_URL`, `BIOHOP_URL`, `PIXELHOP_URL`, `NOTEHOP_URL`, `FILEHOP_URL`, `PAYHOP_URL`), then run `php artisan optimize` and `php artisan db:seed --class='Database\Seeders\HopAppsSeeder' --force` in the hub. That adds a registry row for every app, with the capabilities it needs: account events, its own sign-in form, the admin API for Imperium. It never changes a row that exists. `install-family.sh` does this for you.
4. **Imperium (optional).** See below.

### Who can reach the built-in server

`install.sh` writes a `start.sh` that runs the built-in server. Which computers it answers follows from the address you give:

| `--url` | The server listens on | Who can open it |
| --- | --- | --- |
| none, or `http://localhost:8000` | `127.0.0.1` | this computer |
| `http://hub.home.example:8000` or `http://192.168.1.10:8000` | `0.0.0.0` | every computer that can reach this one on that port, over HTTP without encryption |
| `https://hub.example.org`, or an address without the server's port | `127.0.0.1` | nobody until a web server or proxy passes the address on to `http://127.0.0.1:8000` |

For the second row the name has to lead to this computer (DNS, or your router), and a firewall has to let the port through. Passwords travel unencrypted there, so use it in a network you trust. The apps that `install-family.sh` adds get `http://localhost` addresses and answer on this computer only.

## The minimum settings

Secrets are placeholders here. Make each one with `openssl rand -hex 32`.

**Hub (`.env`)**

```ini
APP_URL=https://hub.example.org
HUB_HOST=hub.example.org
HOP_SSO_SECRET=<32+ random characters, shared with LinkHop and BioHop>
TURNSTILE_ENABLED=false        # no check against bots; true needs TURNSTILE_SITE_KEY and TURNSTILE_SECRET_KEY, or nobody can sign in
DB_CONNECTION=mysql            # or sqlite
DB_MIGRATIONS_TABLE=migrations_hub
LINKHOP_URL=https://link.example.org
BIOHOP_URL=https://bio.example.org
PIXELHOP_URL=https://pixel.example.org
NOTEHOP_URL=https://note.example.org
FILEHOP_URL=https://file.example.org
PAYHOP_URL=https://pay.example.org
HOP_SSO_SECRET_NOTEHOP=<NoteHop's NOTEHOP_SSO_SECRET>
HOP_SSO_SECRET_FILEHOP=<FileHop's FILEHOP_SSO_SECRET>
HOP_SSO_SECRET_PAYHOP=<PayHop's PAYHOP_SSO_SECRET>
# Only with Imperium:
HOP_CONTROL_URL=https://imperium.example.org
HOP_SSO_SECRET_IMPERIUM=<Imperium's HOP_SSO_SECRET>
```

**LinkHop and BioHop (`.env`)**

```ini
APP_URL=https://link.example.org        # BioHop: https://bio.example.org
PUBLIC_URL=https://link.example.org     # where short links and bio pages are reached
HOP_APP=linkhop                         # BioHop: biohop
HOP_HUB_URL=https://hub.example.org
HOP_SSO_SECRET=<the hub's HOP_SSO_SECRET>
DB_*=<the hub's database>
HOP_HUB_APP_KEY=<the hub's APP_KEY>     # reads the app secrets the hub keeps in that database
DB_MIGRATIONS_TABLE=migrations          # BioHop: migrations_bio (the hub keeps migrations_hub)
HOP_TRUSTED_HOSTS=hub.example.org,link.example.org,bio.example.org
HOP_CONTROL_URL=https://imperium.example.org   # only with Imperium
```

`HOP_TRUSTED_HOSTS` matters on your own domain: by default hop/auth trusts only the hel.ink hosts for the sign-out chain.

`HOP_HUB_APP_KEY` is needed when the app's own `APP_KEY` differs from the hub's (every new install). The hub encrypts the app secrets in the shared `apps` table with its key, and without it Imperium's requests to the app are refused. `install.sh` and `update.sh` copy it from the hub's `.env` when the hub is on the same computer.

**PixelHop, NoteHop, FileHop, PayHop (environment)**

```ini
PIXELHOP_BASE_URL=https://pixel.example.org
# with the hub: HELINK_URL=https://hub.example.org and HELINK_SSO_SECRET=<the hub's HOP_SSO_SECRET>
# with Imperium: PIXELHOP_CONTROL_URL=https://imperium.example.org

NOTEHOP_BASE_URL=https://note.example.org
# with the hub: NOTEHOP_SSO_URL=https://hub.example.org, NOTEHOP_SSO_CLIENT=notehop, NOTEHOP_SSO_SECRET=<HOP_SSO_SECRET_NOTEHOP>

FILEHOP_BASE_URL=https://file.example.org
# with the hub: FILEHOP_SSO_URL=https://hub.example.org, FILEHOP_SSO_CLIENT=filehop, FILEHOP_SSO_SECRET=<HOP_SSO_SECRET_FILEHOP>

PAYHOP_BASE_URL=https://pay.example.org
# with the hub: PAYHOP_SSO_URL=https://hub.example.org, PAYHOP_SSO_CLIENT=payhop, PAYHOP_SSO_SECRET=<HOP_SSO_SECRET_PAYHOP>
```

Each app's README and `.env.example` (or `deploy/*.env.example`) list every other setting.

## Imperium

Imperium signs in through HOP ID and reads the list of apps, and their admin secrets, from the hub. Install it after the hub and the apps.

```bash
git clone https://github.com/navi-crwn/Imperium.git && cd Imperium
make build                     # bin/imperium; needs Go 1.27+
```

Its environment:

```ini
IMPERIUM_ADDR=127.0.0.1:8100
IMPERIUM_DB=/var/lib/imperium/imperium.db
IMPERIUM_BASE_URL=https://imperium.example.org
HOP_URL=https://hub.example.org
HOP_SSO_CLIENT=imperium
HOP_SSO_SECRET=<32+ random characters; the hub's HOP_SSO_SECRET_IMPERIUM>
IMPERIUM_REQUIRE_MFA=1         # admins need two-factor sign-in at the hub
```

At the hub, set `HOP_CONTROL_URL` and `HOP_SSO_SECRET_IMPERIUM`, then run the seeder from step 3: it registers Imperium as a hidden app that may call the admin API. In LinkHop and BioHop set `HOP_CONTROL_URL`, in PixelHop `PIXELHOP_CONTROL_URL`, so their `/admin` sends admins to Imperium. Only accounts with an admin role at the hub get in.

The Feedback form at `/feedback` is on by default and only works once Imperium is registered as above, because Imperium is where the reports are read. Set `HOP_FEEDBACK_ENABLED=false` to switch it off: the page then answers not found and the hub shows no link to it. Screenshots are kept on the private disk in `storage/app/private/feedback` (never on a public address); `HOP_FEEDBACK_MAX_MB` (1024 by default) limits that folder, and over it a report is kept without its picture. Back up that folder together with the database if you want to keep screenshots: `scripts/backup.sh` copies only the database. The daily `hop:prune-logs` empties the IP address after 30 days and deletes finished reports after 180 days and any report after 365 days. It also forgets an old e-mail address 7 days after a change and a released username after 90 days.

The name of a deleted short link or bio page is held for 90 days, so nobody else can take over an address that people already know. Its owner can use it again at once. After an account is deleted, its names are closed to everybody for that time. `RETIRED_SLUG_DAYS` changes the period for short links: set the same value in LinkHop and in the hub. For bio pages it is always 90 days.

When an app does not accept a deletion, a suspension or a revoked key, or is switched off at that moment, the hub keeps it and `hop:events-retry` sends it again every day at 04:30. Every ten minutes `hop:events-retry --untried` looks for one that was saved but never reached the queue, for example because the server stopped at that moment. This works the same with every queue driver. Admin → Accounts shows what is waiting, and `hop:watch` prints it. Deleting the app from the hub drops what waits for it. If you removed the data in the app by hand, run `php artisan hop:events-retry --forget=<app>`. The daily `hop:prune-logs` also deletes failed background jobs after 30 days, never an undelivered deletion.

Imperium is a control panel: keep it off the open internet (a VPN such as Tailscale or WireGuard, or an access proxy) and serve it over HTTPS. `deploy/imperium.service` is a hardened systemd unit you can reuse. The other files in `deploy/` and `scripts/` (nginx for `imperium.hel.ink`, the Cloudflare tunnel, `tahap*.sh`, `deploy-*.sh`, `hop-backup.sh`) are the hel.ink production setup: read them as examples, not as an installer.

## Suspending an account from an app

LinkHop and BioHop scan for abuse. When a scan finds an account that has to stop, the app tells the hub, and the hub does what an admin's Suspend does: sessions end, API keys are deleted and every app is told.

```http
POST /api/hop/accounts/suspend
Content-Type: application/json
X-HOP-App: linkhop  (plus X-HOP-Timestamp, X-HOP-Nonce, X-HOP-Signature)

{"sub": "123", "reason": "5 links to blocked sites in a day", "source": "linkhop:abuse-scan"}
```

`sub` is the account id. The answer is `{"ok": true, "data": {"sub": "123", "status": "suspended", "changed": true}}`. The call can be repeated: `changed` is then false and the apps are told again.

| Status | `error` | Meaning |
| --- | --- | --- |
| 403 | `forbidden` | The app is not in `HOP_SUSPEND_APPS` (`linkhop,biohop` by default; empty turns this off). |
| 404 | `unknown_account` | There is no such account. |
| 409 | `protected_account` | The account holds a role or is the owner's. An app never suspends those. |
| 422 | `bad_params` | `sub` or `reason` is missing or wrong. |

When an admin restores the finding in the app, the app asks the hub to lift the suspension. The request is the same, with the admin in a header:

```http
POST /api/hop/accounts/activate
Content-Type: application/json
X-HOP-App: linkhop  (plus X-HOP-Timestamp, X-HOP-Nonce, X-HOP-Signature)
X-HOP-Actor: 7:rani

{"sub": "123", "reason": "false alarm", "source": "linkhop:finding-restored"}
```

The answer is `{"ok": true, "data": {"sub": "123", "status": "active", "changed": true}}`, and every app is told, also when the call is repeated. API keys that the suspension deleted do not come back. The errors 403, 404 and 422 are the same as above; 409 means something else here:

| Status | `error` | Meaning |
| --- | --- | --- |
| 409 | `suspended_by_admin` | An admin suspended the account, or the hub does not know who did. An app only lifts what a scan did; an admin uses Admin → Accounts or Imperium. |

## An app with its own accounts joins the hub

An app that ran on its own (PixelHop, NoteHop) already has accounts. After it joins, people sign in with their HOP ID, and an account is linked when the e-mail addresses match. Before switching, the installer can show who will be linked:

```http
POST /api/apps/{app}/match-emails
Content-Type: application/json
X-HOP-App: {app}  (plus X-HOP-Timestamp, X-HOP-Nonce, X-HOP-Signature)

{"emails": ["rani@example.org", "budi@example.org"]}
```

```json
{"ok": true, "data": {"matched": ["rani@example.org"], "missing": ["budi@example.org"],
  "count": {"sent": 2, "matched": 1, "missing": 1}}}
```

- The request is signed like every HOP App Protocol call, with the app's own secret from the hub (Admin → Apps or `php artisan hop:app-add`). Only the owner of the hub hands out that secret, and `{app}` must be the app that signed. Anything else answers `404 not_configured`.
- `matched` lists the addresses that belong to a HOP ID with a confirmed e-mail. Everything else is in `missing`: no account, or an account whose e-mail is not confirmed. The answer holds nothing but the addresses that were sent, lower-cased and without duplicates or invalid entries.
- Up to 500 addresses per request and 10 requests per minute per app (`429 too_many_requests` with `retry_after` in seconds).
- People in `missing` sign up at the hub with the same e-mail before they sign in to the app again.

## Backups, and going back to one

`update.sh` copies the database to `backups/` before it changes anything (`--no-backup` skips that). The hub, LinkHop and BioHop share one database, so the copy holds all three. Uploads are in `storage/app/public`, the settings in `.env`: neither is in that copy, so back them up yourself.

If an update stops while the migrations run, the site stays in maintenance mode and the script prints the commands for your install. They do this:

- SQLite: remove the `-wal` and `-shm` files next to the database, then copy the file from `backups/` over it.
- MySQL or MariaDB: `php artisan db:wipe --force` empties the database, also of tables the newer version added; then `mysql -h HOST -u USER -p DATABASE < backups/FILE.sql`.

After that, go back to the version the copy was made with (`git reset --hard VERSION`, Composer, npm) and run `php artisan up`. Stop the queue workers while you do it.

`uninstall.sh` keeps your data. `uninstall.sh --purge` deletes `.env` and its copies, uploads, logs, the copies in `backups/` and the SQLite file, and names each of them before it asks. Files of your own next to them stay and are listed at the end, and so does a folder that is a link or on another disk. A MySQL or MariaDB database stays until you drop it.

## Running one app, or the family

- **One app.** Every app needs a hub. `./install.sh` in the app's repository installs one next to it (`--hub new`, the default) or joins a hub you already run (`--hub existing`). Installing an app without a hub is no longer possible.
- **The family.** `install-family.sh` installs the hub and the apps you choose under one folder and writes `start-all.sh`. On a server, put each app behind your web server on its own host name, and use the same `HOP_SSO_SECRET` in the hub, LinkHop and BioHop.
- **Updates.** Each app has `./update.sh`; the hub and the Laravel apps run their migrations on update.
