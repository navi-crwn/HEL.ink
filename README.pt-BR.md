<p align="center">🌐 <a href="README.md">English</a> · <a href="README.zh-CN.md">简体中文</a> · <a href="README.de.md">Deutsch</a> · <a href="README.id.md">Bahasa Indonesia</a> · <a href="README.ja.md">日本語</a> · <b>Português (Brasil)</b> · <a href="README.es.md">Español</a> · <a href="README.fr.md">Français</a> · <a href="README.ru.md">Русский</a></p>

# HEL.ink — HEL.ink · Hub da família HOP e HOP ID

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="MIT license"></a>
  <a href="https://github.com/navi-crwn/HEL.ink/actions/workflows/tests.yml"><img src="https://github.com/navi-crwn/HEL.ink/actions/workflows/tests.yml/badge.svg?branch=main" alt="tests workflow"></a>
</p>

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="docs/readme/hero-en-dark.webp"><img src="docs/readme/hero-en-light.webp" alt="HEL.ink · Hub da família HOP" width="100%"></picture></p>

<p align="center"><b>O HEL.ink é o portal de contas e diretório da família para o HOP. Entre uma vez com seu HOP ID e navegue tranquilamente entre LinkHop, BioHop, PixelHop, NoteHop, FileHop e PayHop.</b></p>

<p align="center">
  <a href="https://hel.ink">hel.ink</a> ·
  <a href="https://hub.hel.ink">hub.hel.ink</a> ·
  <a href="#run">Hospede você mesmo</a> ·
  <a href="#features">Recursos</a> ·
  <a href="#faq">FAQ</a> ·
  <a href="#family">Família HOP</a>
</p>

---

Instale com um comando (ele verifica seu computador primeiro, faz poucas perguntas e pode instalar o hub HOP ID para você):

```bash
curl -fsSL https://raw.githubusercontent.com/navi-crwn/HEL.ink/main/install.sh | bash
```

A partir de um clone: `./install.sh` · atualizar: `./update.sh` · remover: `./uninstall.sh`. Use `--yes` para aceitar todos os padrões; `--help` lista as opções.

## Hub da família e portal de contas

Portal central de contas, logon único HOP ID e diretório da família para LinkHop, BioHop, PixelHop, NoteHop, FileHop e PayHop.

<a id="features"></a>

## Recursos

- **Um só login (HOP ID)**: uma conta abre LinkHop, BioHop, PixelHop, NoteHop, FileHop e PayHop, com e-mail ou Google. Cada app recebe um ticket assinado que vale uma vez e por dois minutos. Sair no hub também encerra suas sessões nos apps.
- **Lançador de apps**: o painel, a barra lateral e o rodapé mostram os apps que este hub usa.
- **Segurança da conta**: as senhas são guardadas como hashes lentos (bcrypt, o padrão do Laravel). Há códigos de dois fatores com códigos de recuperação, uma lista dos últimos cinco logins e o Cloudflare Turnstile quando você informa as chaves. Um endereço de e-mail novo precisa ser confirmado, e o antigo pode desfazer a troca por 7 dias.
- **Porta SSO, CSP e UI compartilhada**: todas as páginas saem com Content-Security-Policy (com nonce nas páginas do app), a passagem SSO é assinada e verificada pelos apps, e os diálogos e os menus de idioma e conta vêm do pacote compartilhado HopUI.
- **Um padrão de controles**: campos, seletores e botões compartilham um raio e uma altura (tokens `--hop-ctl-*`), texto de 16 px e alvos de toque de 44 px no celular, e layout estático com movimento reduzido.
- **Banco de dados**: o hub, o LinkHop e o BioHop compartilham um banco MySQL, MariaDB ou SQLite, cada um com a própria tabela de migrações (`migrations_hub` para o hub). Cada um dos outros apps tem o próprio arquivo SQLite.
- **Verificação de saúde**: o hub verifica cada app uma vez por minuto e mostra o resultado em `/status`. Depois de três falhas seguidas, envia um e-mail ou uma mensagem no Telegram, se você tiver configurado.
- **Recursos da família**: as marcas, as fontes Inter, Instrument Serif e JetBrains Mono e os blocos 3D, com hashes SRI. O seu próprio hub os serve em `/hop-assets/`; no hel.ink eles ficam em `hel.ink/hop-assets/`.
- **Chaves de API**: são criadas no hub, e uma mesma chave pode valer para o LinkHop e o PixelHop. Você escolhe o que cada chave pode fazer e por quanto tempo, e a revoga na mesma lista ([docs/api-keys.md](docs/api-keys.md), em inglês).
- **Anúncios e feedback**: um aviso escrito no hub também aparece nos apps (feed: `/announcements.json`). O formulário em `/feedback` aceita uma captura de tela opcional; os relatos são lidos no Imperium.
- **Exportação e exclusão**: cada pessoa baixa os dados da conta em JSON e encontra na mesma página as exportações dos apps. Excluir uma conta apaga os dados dela em todos os apps; o hub repete o aviso até que cada um o aceite. Os nomes de links curtos e páginas de bio excluídos ficam reservados por 90 dias.
- **Páginas de administração**: contas, anúncios e apps, em `/admin`.
- **Livre e de código aberto**: licença MIT, nove idiomas.

<a id="run"></a>

## Execute seu próprio hub

O hub roda sobre infraestrutura PHP moderna padrão.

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

## Perguntas frequentes

**O que é o HOP ID?**
O HOP ID é o serviço central de autenticação da família HOP. Uma conta dá acesso a todos os apps.

**Posso rodar o hub sem os outros apps?**
Sim. O hub sozinho já oferece contas, login e o lançador. O contrário não funciona: cada app precisa de um hub, e o instalador dele cria um ou se conecta ao seu.

**Como funciona o logout único?**
Sair do hub encerra sua sessão ali, e o hub avisa cada app conectado para encerrar a dele também.

**O HEL.ink é código aberto?**
Sim, o HEL.ink e todos os apps públicos da HOP são licenciados sob a licença permissiva MIT.

<a id="family"></a>

## A família HOP

O HEL.ink é o hub de uma família de ferramentas web abertas que respeitam sua privacidade.

| Aplicativo | Endereço ativo | Código | O que faz |
| --- | --- | --- | --- |
| **HOP ID** | `hel.ink` · `hub.hel.ink` | este repositório | Portal de contas, login HOP ID |
| **LinkHop** | `link.hel.ink` · `hel.ink/l/…` | [navi-crwn/LinkHop](https://github.com/navi-crwn/LinkHop) | Encurtador de links e códigos QR |
| **BioHop** | `bio.hel.ink` · `hel.ink/b/…` | [navi-crwn/BioHop](https://github.com/navi-crwn/BioHop) | Páginas de link-in-bio e temas |
| **PixelHop** | `pixel.hel.ink` · `p.hel.ink/…` | [navi-crwn/PixelHop](https://github.com/navi-crwn/PixelHop) | Hospedagem de imagens e mídia |
| **NoteHop** | `note.hel.ink` · `n.hel.ink/…` | [navi-crwn/NoteHop](https://github.com/navi-crwn/NoteHop) | Notas privadas com criptografia no cliente |
| **FileHop** | `file.hel.ink` | [navi-crwn/FileHop](https://github.com/navi-crwn/FileHop) | Conversão de arquivos no navegador, sem envio |
| **PayHop** | `pay.hel.ink` | [navi-crwn/PayHop](https://github.com/navi-crwn/PayHop) | Crie um QR de pagamento e divida contas; nada sai do seu navegador. |

## Changelog

As mudanças estão listadas em [CHANGELOG.md](CHANGELOG.md).

<a id="security"></a>

## Hospedagem própria

<!-- self-hosting:start -->
Tudo o que o HEL.ink precisa está em repositórios públicos: nenhum repositório privado, nenhum token e nenhuma conta no hel.ink. Os detalhes estão no guia da família: [docs/self-hosting.md](https://github.com/navi-crwn/HEL.ink/blob/main/docs/self-hosting.md) (em inglês).

| Peça | Para o HEL.ink | O que faz |
| --- | --- | --- |
| [HEL.ink](https://github.com/navi-crwn/HEL.ink) (hub, HOP ID) | Este repositório | Contas e login para todos os apps |
| [hop/auth](https://github.com/navi-crwn/hop-auth), [hop/ui](https://github.com/navi-crwn/hop-ui), [hop/safety](https://github.com/navi-crwn/hop-safety) | Incluídos em `packages/` | Código PHP compartilhado: login, interface, segurança de links |
| [Imperium](https://github.com/navi-crwn/Imperium) | Opcional | Painel de administração de toda a família; precisa do hub |
| Fontes e blocos da família | Incluídos: o seu hub os serve em `/hop-assets/` | A aparência comum a todos os apps |

- **Ordem de instalação**: primeiro este hub, depois os apps e, se quiser, o Imperium. Registre os apps com `php artisan db:seed --class='Database\Seeders\HopAppsSeeder' --force`. O [`install-family.sh`](install-family.sh) faz tudo de uma vez.
- **Configuração mínima**: `APP_URL`, `HUB_HOST`, `HOP_SSO_SECRET`, `DB_*`, `LINKHOP_URL` … `PAYHOP_URL` (um por app); com o Imperium: `HOP_CONTROL_URL`, `HOP_SSO_SECRET_IMPERIUM`.
- **Sozinho ou na família**: o hub sozinho oferece contas, login e o lançador; o README de cada app diz do que mais ele precisa.
- **Sem o Imperium**: o hub mantém suas próprias páginas de administração de contas, anúncios e apps (`/admin`). O Imperium acrescenta o conteúdo, as denúncias, as configurações e a saúde dos apps, ações sobre contas no PixelHop e no NoteHop, a lista de contas do NoteHop, avisos de conteúdo e o bloqueio de um arquivo no PixelHop.
<!-- self-hosting:end -->

## Ajuda e suporte

Encontrou um problema ou precisa de ajuda? Abra uma issue no <a href="https://github.com/navi-crwn/HEL.ink/issues">GitHub Issues</a> ou envie uma pull request.

---

<p align="center"><sub>HEL.ink · HOP ID · parte da família HOP · <a href="https://hel.ink">hel.ink</a></sub></p>
