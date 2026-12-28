<p align="center">🌐 <a href="README.md">English</a> · <a href="README.zh-CN.md">简体中文</a> · <a href="README.de.md">Deutsch</a> · <a href="README.id.md">Bahasa Indonesia</a> · <a href="README.ja.md">日本語</a> · <a href="README.pt-BR.md">Português (Brasil)</a> · <a href="README.es.md">Español</a> · <b>Français</b> · <a href="README.ru.md">Русский</a></p>

# HEL.ink — HEL.ink · Hub de la famille HOP et HOP ID

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="MIT license"></a>
  <a href="https://github.com/navi-crwn/HEL.ink/actions/workflows/tests.yml"><img src="https://github.com/navi-crwn/HEL.ink/actions/workflows/tests.yml/badge.svg?branch=main" alt="tests workflow"></a>
</p>

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="docs/readme/hero-en-dark.webp"><img src="docs/readme/hero-en-light.webp" alt="HEL.ink · Hub de la famille HOP" width="100%"></picture></p>

<p align="center"><b>HEL.ink est le portail de comptes et le répertoire de la famille HOP. Connectez-vous une fois avec votre HOP ID et passez en toute fluidité entre LinkHop, BioHop, PixelHop, NoteHop, FileHop et PayHop.</b></p>

<p align="center">
  <a href="https://hel.ink">hel.ink</a> ·
  <a href="https://hub.hel.ink">hub.hel.ink</a> ·
  <a href="#run">Auto-hébergement</a> ·
  <a href="#features">Fonctionnalités</a> ·
  <a href="#faq">FAQ</a> ·
  <a href="#family">Famille HOP</a>
</p>

---

Installez en une commande (il vérifie d’abord votre ordinateur, pose quelques questions et peut aussi installer le hub HOP ID pour vous) :

```bash
curl -fsSL https://raw.githubusercontent.com/navi-crwn/HEL.ink/main/install.sh | bash
```

Depuis un clone : `./install.sh` · mise à jour : `./update.sh` · suppression : `./uninstall.sh`. `--yes` prend toutes les valeurs par défaut ; `--help` liste les options.

## Hub familial et portail de comptes

Portail central de comptes, authentification unique HOP ID et répertoire de la famille LinkHop, BioHop, PixelHop, NoteHop, FileHop et PayHop.

<a id="features"></a>

## Fonctionnalités

- **Une seule connexion (HOP ID)** : un compte ouvre LinkHop, BioHop, PixelHop, NoteHop, FileHop et PayHop, avec une adresse e-mail ou Google. Chaque app reçoit un ticket signé, valable une fois et pendant deux minutes. Se déconnecter du hub ferme aussi vos sessions dans les apps.
- **Lanceur d'applications** : le tableau de bord, la barre latérale et le pied de page affichent les apps de ce hub.
- **Sécurité du compte** : les mots de passe sont stockés sous forme de hachages lents (bcrypt, le réglage par défaut de Laravel). S'y ajoutent les codes à deux facteurs avec codes de récupération, la liste des cinq dernières connexions et Cloudflare Turnstile dès que vous indiquez ses clés. Une nouvelle adresse e-mail doit être confirmée, et l'ancienne peut annuler le changement pendant 7 jours.
- **Passerelle SSO, CSP et UI partagée**: chaque page est servie avec une Content-Security-Policy (avec nonce sur les pages de l'app), le transfert SSO est signé et vérifié par les apps, et les boîtes de dialogue ainsi que les menus de langue et de compte viennent du paquet partagé HopUI.
- **Un standard de contrôles**: champs, sélecteurs et boutons partagent un rayon et une hauteur (jetons `--hop-ctl-*`), texte de 16 px et cibles tactiles de 44 px sur mobile, et une mise en page statique avec mouvement réduit.
- **Base de données** : le hub, LinkHop et BioHop partagent une base MySQL, MariaDB ou SQLite, chacun avec sa propre table de migrations (`migrations_hub` pour le hub). Chaque autre app a son propre fichier SQLite.
- **Contrôles de santé** : le hub vérifie chaque app une fois par minute et affiche le résultat sur `/status`. Après trois échecs de suite, il envoie un e-mail ou un message Telegram, si vous l'avez configuré.
- **Ressources de la famille** : les logos, les polices Inter, Instrument Serif et JetBrains Mono et les tuiles 3D, avec des hachages SRI. Votre propre hub les sert depuis `/hop-assets/` ; sur hel.ink, elles sont à l'adresse `hel.ink/hop-assets/`.
- **Clés d'API** : elles se créent au hub, et une même clé peut servir pour LinkHop et PixelHop. Vous choisissez ce que chaque clé peut faire et sa durée, et vous la révoquez dans la même liste ([docs/api-keys.md](docs/api-keys.md), en anglais).
- **Annonces et commentaires** : une annonce écrite au hub s'affiche aussi dans les apps (flux : `/announcements.json`). Le formulaire `/feedback` accepte une capture d'écran facultative ; les messages se lisent dans Imperium.
- **Export et suppression** : chacun télécharge les données de son compte en JSON et trouve sur la même page les exports des apps. Supprimer un compte efface ses données dans chaque app ; le hub répète le message jusqu'à ce que chacune l'ait accepté. Les noms des liens courts et des pages bio supprimés restent bloqués pendant 90 jours.
- **Pages d'administration** : comptes, annonces et apps, sur `/admin`.
- **Libre et open source** : licence MIT, neuf langues.

<a id="run"></a>

## Hébergez votre propre hub

Le hub s'exécute sur une infrastructure PHP moderne standard.

```bash
git clone https://github.com/navi-crwn/HEL.ink.git
cd HEL.ink
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
npm install && npm run build
php artisan serve
```

<a id="faq"></a>

## Foire aux questions

**Qu'est-ce que HOP ID ?**
HOP ID est le service central d'authentification de la famille HOP. Un seul compte ouvre l'accès à toutes les applications.

**Puis-je utiliser le hub sans les autres applications ?**
Oui. Le hub seul fournit les comptes, la connexion et le lanceur. L'inverse ne marche pas : chaque app a besoin d'un hub, et son installateur en crée un ou rejoint le vôtre.

**Comment fonctionne la déconnexion unique ?**
Vous déconnecter du hub y ferme votre session, et le hub demande à chaque app connectée de fermer aussi la sienne.

**HEL.ink est-il open source ?**
Oui, HEL.ink et toutes les applications publiques de HOP sont publiées sous licence MIT.

<a id="family"></a>

## Auto-hébergement

<!-- self-hosting:start -->
Tout ce dont HEL.ink a besoin se trouve dans des dépôts publics : aucun dépôt privé, aucun jeton et aucun compte hel.ink. Les détails sont dans le guide de la famille : [docs/self-hosting.md](https://github.com/navi-crwn/HEL.ink/blob/main/docs/self-hosting.md) (en anglais).

| Élément | Pour HEL.ink | Rôle |
| --- | --- | --- |
| [HEL.ink](https://github.com/navi-crwn/HEL.ink) (hub, HOP ID) | Ce dépôt | Comptes et connexion pour toutes les apps |
| [hop/auth](https://github.com/navi-crwn/hop-auth), [hop/ui](https://github.com/navi-crwn/hop-ui), [hop/safety](https://github.com/navi-crwn/hop-safety) | Fournis dans `packages/` | Code PHP partagé : connexion, interface, sécurité des liens |
| [Imperium](https://github.com/navi-crwn/Imperium) | Facultatif | Panneau d'administration de toute la famille ; nécessite le hub |
| Polices et tuiles de la famille | Incluses : votre hub les sert depuis son propre `/hop-assets/` | L'apparence commune à toutes les apps |

- **Ordre d'installation** : d'abord ce hub, puis les apps, puis Imperium si vous le voulez. Enregistrez les apps avec `php artisan db:seed --class='Database\Seeders\HopAppsSeeder' --force`. [`install-family.sh`](install-family.sh) fait tout d'un coup.
- **Réglages minimaux** : `APP_URL`, `HUB_HOST`, `HOP_SSO_SECRET`, `DB_*`, `LINKHOP_URL` … `PAYHOP_URL` (une par app); avec Imperium: `HOP_CONTROL_URL`, `HOP_SSO_SECRET_IMPERIUM`.
- **Seul ou en famille** : le hub seul fournit les comptes, la connexion et le lanceur ; le README de chaque app indique ce dont elle a besoin en plus.
- **Sans Imperium** : le hub garde ses propres pages d'administration pour les comptes, les annonces et les apps (`/admin`). Imperium ajoute le contenu, les signalements, les réglages et l'état des apps, les actions sur les comptes dans PixelHop et NoteHop, la liste des comptes NoteHop, les avertissements de contenu et le blocage d'un fichier dans PixelHop.
<!-- self-hosting:end -->

## La famille HOP

HEL.ink est le hub d'une famille d'outils web ouverts qui respectent votre vie privée.

| Application | Adresse en ligne | Code | Ce qu'elle fait |
| --- | --- | --- | --- |
| **HOP ID** | `hel.ink` · `hub.hel.ink` | ce dépôt | Portail de comptes, connexion HOP ID |
| **LinkHop** | `link.hel.ink` · `hel.ink/l/…` | [navi-crwn/LinkHop](https://github.com/navi-crwn/LinkHop) | Raccourcisseur de liens et codes QR |
| **BioHop** | `bio.hel.ink` · `hel.ink/b/…` | [navi-crwn/BioHop](https://github.com/navi-crwn/BioHop) | Pages de liens bio et thèmes |
| **PixelHop** | `pixel.hel.ink` · `p.hel.ink/…` | [navi-crwn/PixelHop](https://github.com/navi-crwn/PixelHop) | Hébergement d'images et médias |
| **NoteHop** | `note.hel.ink` · `n.hel.ink/…` | [navi-crwn/NoteHop](https://github.com/navi-crwn/NoteHop) | Notes privées chiffrées côté client |
| **FileHop** | `file.hel.ink` | [navi-crwn/FileHop](https://github.com/navi-crwn/FileHop) | Conversion de fichiers dans le navigateur, sans envoi |
| **PayHop** | `pay.hel.ink` | [navi-crwn/PayHop](https://github.com/navi-crwn/PayHop) | Créez un QR de paiement et partagez l'addition ; rien ne quitte votre navigateur. |

## Journal des modifications

Les modifications sont listées dans [CHANGELOG.md](CHANGELOG.md).

<a id="security"></a>

## Aide et support

Vous avez trouvé un bogue ou avez besoin d'aide ? Ouvrez un ticket sur <a href="https://github.com/navi-crwn/HEL.ink/issues">GitHub Issues</a> ou soumettez une pull request.

---

<p align="center"><sub>HEL.ink · HOP ID · membre de la famille HOP · <a href="https://hel.ink">hel.ink</a></sub></p>
