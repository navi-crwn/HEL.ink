<p align="center">🌐 <a href="README.md">English</a> · <a href="README.zh-CN.md">简体中文</a> · <a href="README.de.md">Deutsch</a> · <a href="README.id.md">Bahasa Indonesia</a> · <a href="README.ja.md">日本語</a> · <a href="README.pt-BR.md">Português (Brasil)</a> · <b>Español</b> · <a href="README.fr.md">Français</a> · <a href="README.ru.md">Русский</a></p>

# HEL.ink — HEL.ink · Hub de la familia HOP y HOP ID

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="MIT license"></a>
  <a href="https://github.com/navi-crwn/HEL.ink/actions/workflows/tests.yml"><img src="https://github.com/navi-crwn/HEL.ink/actions/workflows/tests.yml/badge.svg?branch=main" alt="tests workflow"></a>
</p>

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="docs/readme/hero-en-dark.webp"><img src="docs/readme/hero-en-light.webp" alt="HEL.ink · Hub de la familia HOP" width="100%"></picture></p>

<p align="center"><b>HEL.ink es el portal de cuentas y directorio para HOP. Inicia sesión una vez con tu HOP ID y muévete fácilmente entre LinkHop, BioHop, PixelHop, NoteHop, FileHop y PayHop.</b></p>

<p align="center">
  <a href="https://hel.ink">hel.ink</a> ·
  <a href="https://hub.hel.ink">hub.hel.ink</a> ·
  <a href="#run">Instálalo tú mismo</a> ·
  <a href="#features">Características</a> ·
  <a href="#faq">Preguntas frecuentes</a> ·
  <a href="#family">Familia HOP</a>
</p>

---

Instala con un solo comando (primero revisa tu equipo, hace unas pocas preguntas y puede instalar el hub HOP ID por ti):

```bash
curl -fsSL https://raw.githubusercontent.com/navi-crwn/HEL.ink/main/install.sh | bash
```

Desde un clon: `./install.sh` · actualizar: `./update.sh` · quitar: `./uninstall.sh`. Con `--yes` se usan todos los valores por defecto; `--help` lista las opciones.

## Hub de la familia y portal de cuentas

Portal central de cuentas, inicio de sesión único HOP ID y directorio para LinkHop, BioHop, PixelHop, NoteHop, FileHop y PayHop.

<a id="features"></a>

## Características

- **Un solo inicio de sesión (HOP ID)**: una cuenta abre LinkHop, BioHop, PixelHop, NoteHop, FileHop y PayHop, con correo o con Google. Cada app recibe un ticket firmado que sirve una sola vez y durante dos minutos. Al cerrar sesión en el hub terminan también tus sesiones en las apps.
- **Lanzador de aplicaciones**: el panel, la barra lateral y el pie muestran las apps que usa este hub.
- **Seguridad de la cuenta**: las contraseñas se guardan como hashes lentos (bcrypt, el valor por defecto de Laravel). Hay códigos de dos factores con códigos de recuperación, una lista de los cinco últimos inicios de sesión y Cloudflare Turnstile cuando pones sus claves. Una dirección de correo nueva debe confirmarse, y la anterior puede deshacer el cambio durante 7 días.
- **Puerta SSO, CSP y UI compartida**: todas las páginas llevan Content-Security-Policy (con nonce en las páginas de la app), el traspaso SSO va firmado y lo verifican las apps, y los diálogos y los menús de idioma y cuenta vienen del paquete compartido HopUI.
- **Un estándar de controles**: campos, selectores y botones comparten radio y altura (tokens `--hop-ctl-*`), texto de 16 px y objetivos táctiles de 44 px en el móvil, y un diseño estático con movimiento reducido.
- **Base de datos**: el hub, LinkHop y BioHop comparten una base de datos MySQL, MariaDB o SQLite, cada uno con su propia tabla de migraciones (`migrations_hub` para el hub). Cada una de las demás apps tiene su propio archivo SQLite.
- **Comprobación de estado**: el hub revisa cada app una vez por minuto y muestra el resultado en `/status`. Tras tres fallos seguidos envía un correo o un mensaje de Telegram, si lo has configurado.
- **Recursos de la familia**: las marcas, las fuentes Inter, Instrument Serif y JetBrains Mono y los mosaicos 3D, con hashes SRI. Tu propio hub los sirve desde `/hop-assets/`; en hel.ink están en `hel.ink/hop-assets/`.
- **Claves de API**: se crean en el hub, y una misma clave puede servir para LinkHop y PixelHop. Tú eliges qué puede hacer cada clave y cuánto dura, y la revocas en la misma lista ([docs/api-keys.md](docs/api-keys.md), en inglés).
- **Anuncios y comentarios**: un anuncio escrito en el hub aparece también en las apps (feed: `/announcements.json`). El formulario de `/feedback` admite una captura de pantalla opcional; los mensajes se leen en Imperium.
- **Exportación y eliminación**: cada persona descarga los datos de su cuenta en JSON y encuentra en la misma página las exportaciones de las apps. Al eliminar una cuenta se borran sus datos en todas las apps; el hub repite el aviso hasta que cada una lo acepta. Los nombres de los enlaces cortos y páginas bio eliminados quedan reservados 90 días.
- **Páginas de administración**: cuentas, anuncios y apps, en `/admin`.
- **Libre y de código abierto**: licencia MIT, nueve idiomas.

<a id="run"></a>

## Instala tu propio hub

El hub funciona sobre una infraestructura PHP moderna estándar.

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

## Preguntas frecuentes

**¿Qué es HOP ID?**
HOP ID es el servicio de autenticación central para la familia HOP. Una cuenta sirve para todas las apps.

**¿Puedo usar el hub sin las otras apps?**
Sí. El hub solo ya ofrece cuentas, inicio de sesión y el lanzador. Al revés no funciona: cada app necesita un hub, y su instalador crea uno o se une al tuyo.

**¿Cómo funciona el cierre de sesión único?**
Al cerrar sesión en el hub termina tu sesión ahí, y el hub avisa a cada app conectada para que termine también la suya.

**¿Es HEL.ink de código abierto?**
Sí, HEL.ink y todas las apps públicas de HOP tienen licencia MIT.

<a id="family"></a>

## Autoalojamiento

<!-- self-hosting:start -->
Todo lo que HEL.ink necesita está en repositorios públicos: ningún repositorio privado, ningún token y ninguna cuenta en hel.ink. Los detalles están en la guía de la familia: [docs/self-hosting.md](https://github.com/navi-crwn/HEL.ink/blob/main/docs/self-hosting.md) (en inglés).

| Pieza | Para HEL.ink | Qué hace |
| --- | --- | --- |
| [HEL.ink](https://github.com/navi-crwn/HEL.ink) (hub, HOP ID) | Este repositorio | Cuentas e inicio de sesión para todas las apps |
| [hop/auth](https://github.com/navi-crwn/hop-auth), [hop/ui](https://github.com/navi-crwn/hop-ui), [hop/safety](https://github.com/navi-crwn/hop-safety) | Incluidos en `packages/` | Código PHP compartido: inicio de sesión, interfaz, seguridad de enlaces |
| [Imperium](https://github.com/navi-crwn/Imperium) | Opcional | Panel de administración de toda la familia; necesita el hub |
| Fuentes y mosaicos de la familia | Incluidos: tu hub los sirve desde su propio `/hop-assets/` | El aspecto común de todas las apps |

- **Orden de instalación**: primero este hub, luego las apps y, si lo quieres, Imperium. Registra las apps con `php artisan db:seed --class='Database\Seeders\HopAppsSeeder' --force`. [`install-family.sh`](install-family.sh) lo hace todo de una vez.
- **Ajustes mínimos**: `APP_URL`, `HUB_HOST`, `HOP_SSO_SECRET`, `DB_*`, `LINKHOP_URL` … `PAYHOP_URL` (uno por app); con Imperium: `HOP_CONTROL_URL`, `HOP_SSO_SECRET_IMPERIUM`.
- **Solo o en la familia**: el hub solo ofrece cuentas, inicio de sesión y el lanzador; el README de cada app indica qué más necesita.
- **Sin Imperium**: el hub conserva sus propias páginas de administración de cuentas, anuncios y apps (`/admin`). Imperium añade el contenido, los reportes, los ajustes y el estado de las apps, acciones sobre cuentas en PixelHop y NoteHop, la lista de cuentas de NoteHop, los avisos de contenido y el bloqueo de un archivo en PixelHop.
<!-- self-hosting:end -->

## La familia HOP

HEL.ink es el núcleo de una familia de herramientas web abiertas que respetan tu privacidad.

| Aplicación | Dirección en vivo | Código | Qué hace |
| --- | --- | --- | --- |
| **HOP ID** | `hel.ink` · `hub.hel.ink` | este repositorio | Portal de cuentas, acceso HOP ID |
| **LinkHop** | `link.hel.ink` · `hel.ink/l/…` | [navi-crwn/LinkHop](https://github.com/navi-crwn/LinkHop) | Acortador de URL y códigos QR |
| **BioHop** | `bio.hel.ink` · `hel.ink/b/…` | [navi-crwn/BioHop](https://github.com/navi-crwn/BioHop) | Páginas de link-in-bio y temas |
| **PixelHop** | `pixel.hel.ink` · `p.hel.ink/…` | [navi-crwn/PixelHop](https://github.com/navi-crwn/PixelHop) | Alojamiento de imágenes y archivos |
| **NoteHop** | `note.hel.ink` · `n.hel.ink/…` | [navi-crwn/NoteHop](https://github.com/navi-crwn/NoteHop) | Notas privadas con cifrado en el cliente |
| **FileHop** | `file.hel.ink` | [navi-crwn/FileHop](https://github.com/navi-crwn/FileHop) | Conversión de archivos en el navegador, sin subirlos |
| **PayHop** | `pay.hel.ink` | [navi-crwn/PayHop](https://github.com/navi-crwn/PayHop) | Crea un QR de pago y divide cuentas; nada sale de tu navegador. |

## Registro de cambios

Los cambios se enumeran en [CHANGELOG.md](CHANGELOG.md).

<a id="security"></a>

## Ayuda y soporte

¿Encontraste un error o necesitas ayuda? Abre una incidencia en <a href="https://github.com/navi-crwn/HEL.ink/issues">GitHub Issues</a> o envía un pull request.

---

<p align="center"><sub>HEL.ink · HOP ID · parte de la familia HOP · <a href="https://hel.ink">hel.ink</a></sub></p>
