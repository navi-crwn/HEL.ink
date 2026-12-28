<p align="center">🌐 <a href="README.md">English</a> · <a href="README.zh-CN.md">简体中文</a> · <a href="README.de.md">Deutsch</a> · <a href="README.id.md">Bahasa Indonesia</a> · <b>日本語</b> · <a href="README.pt-BR.md">Português (Brasil)</a> · <a href="README.es.md">Español</a> · <a href="README.fr.md">Français</a> · <a href="README.ru.md">Русский</a></p>

# HEL.ink — HEL.ink · HOP ファミリーハブ & HOP ID

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="MIT license"></a>
  <a href="https://github.com/navi-crwn/HEL.ink/actions/workflows/tests.yml"><img src="https://github.com/navi-crwn/HEL.ink/actions/workflows/tests.yml/badge.svg?branch=main" alt="tests workflow"></a>
</p>

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="docs/readme/hero-en-dark.webp"><img src="docs/readme/hero-en-light.webp" alt="HEL.ink · HOP ファミリーハブ" width="100%"></picture></p>

<p align="center"><b>HEL.ink は HOP のアカウントポータルおよびディレクトリです。HOP ID で一度ログインすれば、LinkHop、BioHop、PixelHop、NoteHop、FileHop、PayHop をシームレスに利用できます。</b></p>

<p align="center">
  <a href="https://hel.ink">hel.ink</a> ·
  <a href="https://hub.hel.ink">hub.hel.ink</a> ·
  <a href="#run">セルフホスト</a> ·
  <a href="#features">機能紹介</a> ·
  <a href="#faq">よくある質問</a> ·
  <a href="#family">HOP ファミリー</a>
</p>

---

1 つのコマンドでインストール（まずお使いのコンピューターを確認し、いくつか質問し、HOP ID ハブの設定もできます）：

```bash
curl -fsSL https://raw.githubusercontent.com/navi-crwn/HEL.ink/main/install.sh | bash
```

クローンから: `./install.sh` · 更新: `./update.sh` · 削除: `./uninstall.sh`。`--yes` を付けるとすべて既定値になります。`--help` でオプション一覧を表示します。

## ファミリーハブ & アカウントポータル

LinkHop、BioHop、PixelHop、NoteHop、FileHop、PayHop のための中央アカウントポータル、HOP ID シングルサインオン、ファミリーディレクトリ。

<a id="features"></a>

## 主な機能

- **ひとつのサインイン (HOP ID)**: ひとつのアカウントで LinkHop、BioHop、PixelHop、NoteHop、FileHop、PayHop を使えます。メールアドレスまたは Google でサインインします。各アプリには、2 分間・1 回だけ有効な署名付きチケットが渡されます。ハブでログアウトすると、各アプリのセッションも終了します。
- **アプリランチャー**: ダッシュボード、サイドバー、フッターに、このハブで動いているアプリが表示されます。
- **アカウントのセキュリティ**: パスワードは低速なハッシュ（Laravel の既定である bcrypt）で保存します。リカバリーコード付きの二要素認証、直近 5 回のサインインの一覧、キーを設定した場合の Cloudflare Turnstile に対応しています。新しいメールアドレスは確認が必要で、以前のアドレスから 7 日間は変更を取り消せます。
- **SSO ゲート、CSP、共通 UI**: すべてのページは Content-Security-Policy 付きで配信され（アプリのページでは nonce 方式）、SSO の引き継ぎは署名されてアプリ側で検証され、ダイアログと言語・アカウントメニューは共通パッケージ HopUI から提供されます。
- **統一されたコントロール基準**: 入力欄、セレクト、ボタンは同じ角丸と高さ（`--hop-ctl-*` トークン）を共有し、スマートフォンでは 16 px の文字と 44 px のタッチ領域、モーション低減時は静的なレイアウトになります。
- **データベース**: ハブ、LinkHop、BioHop はひとつの MySQL、MariaDB、または SQLite のデータベースを共有し、それぞれ専用のマイグレーションテーブルを持ちます（ハブは `migrations_hub`）。ほかのアプリはそれぞれ自分の SQLite ファイルを使います。
- **稼働チェック**: ハブは各アプリを毎分確認し、結果を `/status` に表示します。3 回続けて失敗すると、設定してある場合はメールまたは Telegram で知らせます。
- **ファミリー共通の素材**: ロゴ、Inter・Instrument Serif・JetBrains Mono のフォント、3D タイルを SRI ハッシュ付きで提供します。自分のハブでは `/hop-assets/` から、hel.ink では `hel.ink/hop-assets/` から配信されます。
- **API キー**: ハブで作成し、ひとつのキーを LinkHop と PixelHop の両方で使えます。キーごとに権限と有効期間を選び、同じ一覧で取り消せます（[docs/api-keys.md](docs/api-keys.md)、英語）。
- **お知らせとフィードバック**: ハブで書いたお知らせは各アプリにも表示されます（フィード: `/announcements.json`）。`/feedback` のフォームにはスクリーンショットを添付でき、届いた内容は Imperium で読みます。
- **エクスポートと削除**: アカウントのデータを JSON でダウンロードでき、同じページに各アプリのエクスポートへのリンクがあります。アカウントを削除すると、すべてのアプリのデータが削除されます。ハブは各アプリが受け付けるまで通知を繰り返します。削除した短縮リンクとプロフィールページの名前は 90 日間確保されます。
- **管理ページ**: アカウント、お知らせ、アプリを `/admin` で管理します。
- **無料のオープンソース**: MIT ライセンス、9 言語対応。

<a id="run"></a>

## 独自の Hub を構築する

Hub は標準的なモダン PHP 環境で動作します。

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

## よくある質問

**HOP ID とは何ですか？**
HOP ID は HOP ファミリーの中央認証サービスです。1 つのアカウントで全アプリにアクセスできます。

**他のアプリなしで Hub を単体実行できますか？**
はい。Hub だけでアカウント、サインイン、ランチャーが使えます。逆はできません。どのアプリにも Hub が必要で、アプリのインストーラーが新しい Hub を用意するか、既存の Hub につなぎます。

**シングルログアウトはどのように機能しますか？**
Hub でログアウトするとそこでのセッションが終了し、Hub が接続中の各アプリにもセッションの終了を伝えます。

**HEL.ink はオープンソースですか？**
はい、HEL.ink およびすべての公開 HOP アプリは MIT ライセンスで提供されています。

<a id="family"></a>

## セルフホスティング

<!-- self-hosting:start -->
HEL.ink に必要なものはすべて公開リポジトリにあります。非公開リポジトリ、トークン、hel.ink のアカウントは不要です。詳しくはファミリーガイド [docs/self-hosting.md](https://github.com/navi-crwn/HEL.ink/blob/main/docs/self-hosting.md)（英語）を参照してください。

| 構成要素 | HEL.ink にとって | 役割 |
| --- | --- | --- |
| [HEL.ink](https://github.com/navi-crwn/HEL.ink) (ハブ、HOP ID) | このリポジトリ | すべてのアプリのアカウントとサインイン |
| [hop/auth](https://github.com/navi-crwn/hop-auth), [hop/ui](https://github.com/navi-crwn/hop-ui), [hop/safety](https://github.com/navi-crwn/hop-safety) | `packages/` に同梱 | 共有 PHP コード：サインイン、UI、リンクの安全性 |
| [Imperium](https://github.com/navi-crwn/Imperium) | 任意 | ファミリー全体の管理パネル。ハブが必要 |
| ファミリーのフォントとタイル | 同梱：自分のハブの `/hop-assets/` から配信 | 全アプリ共通の見た目 |

- **インストール順**：まずこのハブ、次にアプリ、必要なら最後に Imperium。アプリの登録は `php artisan db:seed --class='Database\Seeders\HopAppsSeeder' --force`。[`install-family.sh`](install-family.sh) なら一度にすべて行います。
- **最小限の設定**：`APP_URL`, `HUB_HOST`, `HOP_SSO_SECRET`, `DB_*`, `LINKHOP_URL` … `PAYHOP_URL` (アプリごとに 1 つ); Imperium 利用時: `HOP_CONTROL_URL`, `HOP_SSO_SECRET_IMPERIUM`。
- **単体かファミリーか**：ハブ単体でアカウント、サインイン、ランチャーが使えます。各アプリに他に何が必要かは、それぞれの README にあります。
- **Imperium なしの場合**：ハブにはアカウント、お知らせ、アプリ用の独自の管理ページ（`/admin`）があります。Imperium を使うと、アプリのコンテンツ、通報、設定、稼働状況に加え、PixelHop と NoteHop のアカウント操作、NoteHop のアカウント一覧、コンテンツ警告、PixelHop のファイルのブロックもできます。
<!-- self-hosting:end -->

## HOP ファミリー

HEL.ink はプライバシーを重視したオープンソース Web アプリファミリーの中心です。

| アプリ | 公開アドレス | ソースコード | 役割 |
| --- | --- | --- | --- |
| **HOP ID** | `hel.ink` · `hub.hel.ink` | このリポジトリ | アカウントポータル、HOP ID ログイン |
| **LinkHop** | `link.hel.ink` · `hel.ink/l/…` | [navi-crwn/LinkHop](https://github.com/navi-crwn/LinkHop) | 短縮 URL と QR コード |
| **BioHop** | `bio.hel.ink` · `hel.ink/b/…` | [navi-crwn/BioHop](https://github.com/navi-crwn/BioHop) | リンクインバイオとテーマ |
| **PixelHop** | `pixel.hel.ink` · `p.hel.ink/…` | [navi-crwn/PixelHop](https://github.com/navi-crwn/PixelHop) | 画像およびメディア配信 |
| **NoteHop** | `note.hel.ink` · `n.hel.ink/…` | [navi-crwn/NoteHop](https://github.com/navi-crwn/NoteHop) | クライアント暗号化プライベートノート |
| **FileHop** | `file.hel.ink` | [navi-crwn/FileHop](https://github.com/navi-crwn/FileHop) | ブラウザ内のファイル変換（アップロードなし） |
| **PayHop** | `pay.hel.ink` | [navi-crwn/PayHop](https://github.com/navi-crwn/PayHop) | 支払い用QRコードの作成と割り勘。内容がブラウザの外に出ることはありません。 |

## 変更履歴

変更は [CHANGELOG.md](CHANGELOG.md) に記載しています。

<a id="security"></a>

## ヘルプとサポート

バグの報告やサポートが必要ですか？ 次の場所で Issue を開いてください： <a href="https://github.com/navi-crwn/HEL.ink/issues">GitHub Issues</a> またはプルリクエストを送信してください。

---

<p align="center"><sub>HEL.ink · HOP ID · HOP ファミリーの一員 · <a href="https://hel.ink">hel.ink</a></sub></p>
