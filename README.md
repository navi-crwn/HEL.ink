<p align="center">🌐 <b>English</b> · <a href="README.zh-CN.md">简体中文</a> · <a href="README.de.md">Deutsch</a> · <a href="README.id.md">Bahasa Indonesia</a> · <a href="README.ja.md">日本語</a> · <a href="README.pt-BR.md">Português (Brasil)</a> · <a href="README.es.md">Español</a> · <a href="README.fr.md">Français</a> · <a href="README.ru.md">Русский</a></p>

# HEL.ink — The HOP Family Hub & HOP ID

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="MIT license"></a>
  <a href="https://github.com/navi-crwn/HEL.ink/actions/workflows/tests.yml"><img src="https://github.com/navi-crwn/HEL.ink/actions/workflows/tests.yml/badge.svg?branch=main" alt="tests workflow"></a>
</p>

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="docs/readme/hero-en-dark.webp"><img src="docs/readme/hero-en-light.webp" alt="HEL.ink: the central account portal and hub for the HOP family" width="100%"></picture></p>

<p align="center"><b>One HOP account for every app — sign in once and move freely across the ecosystem.</b></p>

<p align="center">
  <a href="https://hel.ink">hel.ink</a> ·
  <a href="https://hub.hel.ink">hub.hel.ink</a> ·
  <a href="#run-your-own">Run your own</a> ·
  <a href="#features">Features</a> ·
  <a href="#faq">FAQ</a> ·
  <a href="#security">Security</a> ·
  <a href="#license">License</a>
</p>

---

Install in one command (it checks your computer first, asks a few questions, and can set up the HOP ID hub for you):

```bash
curl -fsSL https://raw.githubusercontent.com/navi-crwn/HEL.ink/main/install.sh | bash
```

From a clone: `./install.sh` · update: `./update.sh` · remove: `./uninstall.sh`. Add `--yes` to take every default; `--help` lists the options.

Everything at once (the hub plus any of LinkHop, BioHop, NoteHop, PixelHop, FileHop and PayHop, already connected):

```bash
curl -fsSL https://raw.githubusercontent.com/navi-crwn/HEL.ink/main/install-family.sh | bash
```

## What is HEL.ink?

**HEL.ink** is the home and account portal of the **HOP** family of privacy-respecting, self-hostable web applications.

This repository serves as the **ecosystem hub**:
1. **Public home page (`hel.ink`)**: Introduces the family, guides new users, and serves the family's logos and fonts.
2. **HOP ID (`hub.hel.ink`)**: The account portal. Issues signed single sign-on (SSO) tickets for member apps, manages HOP ID user profiles, 2FA, password resets, and session termination.
3. **Shared packages (`hop-auth`, `hop-ui`, `hop-safety`)**: Provides foundational authentication, UI layouts, navigation switchers, and threat scanning across all Laravel-based HOP apps.

<a id="features"></a>

## Features

- **One sign-in (HOP ID)**: one account opens LinkHop, BioHop, PixelHop, NoteHop, FileHop and PayHop, with e-mail or Google. Each app gets a signed ticket that works once and for two minutes. Signing out at the hub ends your sessions in the apps too.
- **App launcher**: the dashboard, the sidebar and the footer list the apps this hub runs.
- **Account security**: passwords are stored as slow hashes (bcrypt, the Laravel default). Two-factor codes with recovery codes, a list of the last five sign-ins, and Cloudflare Turnstile once you set its keys. A new e-mail address has to be confirmed, and the old one can undo the change for 7 days.
- **SSO gate, CSP and shared UI**: Every page is served with a Content-Security-Policy (nonce-based on the app pages), the SSO hand-off is signed and verified by the apps, and dialogs and the language and account menus come from the shared HopUI package.
- **One control standard**: Inputs, selects and buttons share one radius and height (`--hop-ctl-*` tokens), 16 px text and 44 px touch targets on phones, and a static layout under reduced motion.
- **Database**: the hub, LinkHop and BioHop share one MySQL, MariaDB or SQLite database, each with its own migration table (`migrations_hub` for the hub). Every other app has its own SQLite file.
- **Health checks**: the hub checks every app each minute and shows the result at `/status`. After three failures in a row it sends an e-mail or a Telegram message, if you set one up.
- **Family assets**: the marks, the Inter, Instrument Serif and JetBrains Mono fonts and the 3D tiles, with SRI hashes. Your own hub serves them from `/hop-assets/`; on hel.ink they are at `hel.ink/hop-assets/`.
- **API keys**: made at the hub, and one key can work for both LinkHop and PixelHop. You choose what each key may do and how long it works, and revoke it in the same list ([docs/api-keys.md](docs/api-keys.md)).
- **Announcements and feedback**: a notice written at the hub also shows in the apps (feed: `/announcements.json`). The Feedback form at `/feedback` takes an optional screenshot; the reports are read in Imperium.
- **Export and deletion**: people download their account data as JSON and find the exports of the apps on the same page. Deleting an account deletes its data in every app; the hub repeats the message until each app has accepted it. The names of deleted short links and bio pages are held for 90 days.
- **Admin pages**: accounts, announcements and apps, at `/admin`.
- **Free and open source**: MIT license, nine languages.

<a id="run-your-own"></a>

## Run your own

Prerequisites: PHP 8.3+, Composer, Node.js 22+, and SQLite or MySQL/MariaDB.

```bash
git clone https://github.com/navi-crwn/HEL.ink.git
cd HEL.ink
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
npm install && npm run build
php artisan serve
```

### Configuration

Open `.env` (detailed in `.env.example`) to configure essential settings:

| Key | Description |
|---|---|
| `APP_URL` | Public front-facing address (`https://hel.ink`) |
| `HUB_HOST` | Hostname for HOP ID sign-in (`hub.hel.ink` on hel.ink) |
| `HOP_SSO_SECRET` | Secret key (32+ random characters) for signing SSO tickets |
| `TURNSTILE_ENABLED` | The check against bots (Cloudflare Turnstile) on sign-in, sign-up, password reset and guest feedback. `true` needs `TURNSTILE_SITE_KEY` and `TURNSTILE_SECRET_KEY`: with `APP_ENV=production` and no keys nobody can sign in. `false` goes without it and keeps the rate limits; `install.sh` writes that when it gets no keys |
| `HOP_FEEDBACK_ENABLED` | `true` (default) shows the Feedback form at `/feedback`; it also needs Imperium registered. `false` switches it off |
| `DB_CONNECTION`, `DB_*` | Database connection settings |
| `DB_MIGRATIONS_TABLE` | Keep set to `migrations_hub` to isolate the hub's migration history |

Run tests:
```bash
php artisan test
```

<a id="faq"></a>

## FAQ

**What is HOP ID?**
HOP ID is the central identity provider for the HOP family. Creating one account lets you sign into LinkHop, BioHop, PixelHop, NoteHop, FileHop, and PayHop.

**Can I run the hub without other apps?**
Yes. The hub alone gives accounts, sign-in and the launcher. It does not work the other way round: every app needs a hub, and its installer sets one up or joins yours.

**How does logout work across apps?**
When you sign out at the hub, it ends your session there and tells every connected app to end yours too.

**Can I host everything on one VPS?**
Yes. The hub, LinkHop and BioHop share one database there; PixelHop, NoteHop, FileHop, PayHop and Imperium each keep their own SQLite file.

<a id="family"></a>

## Self-hosting

<!-- self-hosting:start -->
Everything HEL.ink needs is in public repositories: no private repository, no token and no hel.ink account. The family guide has the details: [docs/self-hosting.md](https://github.com/navi-crwn/HEL.ink/blob/main/docs/self-hosting.md).

| Piece | For HEL.ink | What it does |
| --- | --- | --- |
| [HEL.ink](https://github.com/navi-crwn/HEL.ink) (hub, HOP ID) | This repository | Accounts and sign-in for every app |
| [hop/auth](https://github.com/navi-crwn/hop-auth), [hop/ui](https://github.com/navi-crwn/hop-ui), [hop/safety](https://github.com/navi-crwn/hop-safety) | Bundled in `packages/` | Shared PHP code: sign-in, interface, link safety |
| [Imperium](https://github.com/navi-crwn/Imperium) | Optional | Admin panel for the whole family; needs the hub |
| Family fonts and tiles | Included: your hub serves them from its own `/hop-assets/` | The look all apps share |

- **Install order**: this hub first, then the apps, then Imperium if you want it. Register the apps with `php artisan db:seed --class='Database\Seeders\HopAppsSeeder' --force`. [`install-family.sh`](install-family.sh) does all of it in one go.
- **Minimum settings**: `APP_URL`, `HUB_HOST`, `HOP_SSO_SECRET`, `DB_*`, `LINKHOP_URL` … `PAYHOP_URL` (one per app); with Imperium: `HOP_CONTROL_URL`, `HOP_SSO_SECRET_IMPERIUM`.
- **Alone or in the family**: the hub alone gives accounts, sign-in and the launcher; each app's README says what else it needs.
- **Without Imperium**: the hub keeps its own admin pages for accounts, announcements and apps (`/admin`). Imperium adds the content, reports, settings and health of the apps, account actions in PixelHop and NoteHop, the list of NoteHop accounts, content warnings, and blocking a file in PixelHop.
<!-- self-hosting:end -->

## The HOP family

HEL.ink is part of the **HOP** family of self-hostable open-source apps behind [hel.ink](https://hel.ink).

<!-- hop-family:start -->
<!-- Generated from HEL.ink resources/hop-assets/apps.source.json; edit there, then run scripts/hop_assets.py build. -->
| App | Address | Repository | What it does |
| --- | --- | --- | --- |
| **HOP ID** | [hel.ink](https://hel.ink) · accounts at `hub.hel.ink` | [navi-crwn/HEL.ink](https://github.com/navi-crwn/HEL.ink) | One account for every HOP app. |
| **LinkHop** | [link.hel.ink](https://link.hel.ink) · `hel.ink/l/…` | [navi-crwn/LinkHop](https://github.com/navi-crwn/LinkHop) | Short links, QR codes and click analytics. |
| **BioHop** | [bio.hel.ink](https://bio.hel.ink) · `hel.ink/b/…` | [navi-crwn/BioHop](https://github.com/navi-crwn/BioHop) | One link-in-bio page for everything you do. |
| **PixelHop** | [pixel.hel.ink](https://pixel.hel.ink) · `p.hel.ink/…` | [navi-crwn/PixelHop](https://github.com/navi-crwn/PixelHop) | Image hosting with albums and direct links. |
| **NoteHop** | [note.hel.ink](https://note.hel.ink) · `n.hel.ink/…` | [navi-crwn/NoteHop](https://github.com/navi-crwn/NoteHop) | Encrypted notes you share with a link. |
| **FileHop** | [file.hel.ink](https://file.hel.ink) | [navi-crwn/FileHop](https://github.com/navi-crwn/FileHop) | Convert files in your browser; nothing is uploaded. |
| **PayHop** | [pay.hel.ink](https://pay.hel.ink) | [navi-crwn/PayHop](https://github.com/navi-crwn/PayHop) | Make a payment QR and split a bill; nothing leaves your browser. |
| **Imperium** | not public-facing: optional, for admins | [navi-crwn/Imperium](https://github.com/navi-crwn/Imperium) | The HOP control panel. |
<!-- hop-family:end -->

## Changelog

Changes are listed in [CHANGELOG.md](CHANGELOG.md). The `/changelog` page of the site shows the releases of every public HOP app, built from each app's CHANGELOG.md by `scripts/build-changelog.py`.

<a id="security"></a>

## Security

Found a vulnerability? Please report it privately through GitHub's security advisories: [github.com/navi-crwn/HEL.ink/security/advisories](https://github.com/navi-crwn/HEL.ink/security/advisories). Do not open public issues for security vulnerabilities. See [SECURITY.md](SECURITY.md) for full details.

<a id="license"></a>

## License

[MIT](LICENSE) — free and open source.

---

<p align="center"><sub>HEL.ink · HOP ID · part of the HOP family · <a href="https://hel.ink">hel.ink</a></sub></p>
