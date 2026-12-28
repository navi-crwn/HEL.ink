<p align="center">🌐 <a href="README.md">English</a> · <b>简体中文</b> · <a href="README.de.md">Deutsch</a> · <a href="README.id.md">Bahasa Indonesia</a> · <a href="README.ja.md">日本語</a> · <a href="README.pt-BR.md">Português (Brasil)</a> · <a href="README.es.md">Español</a> · <a href="README.fr.md">Français</a> · <a href="README.ru.md">Русский</a></p>

# HEL.ink — HEL.ink · HOP 家族中心与 HOP ID

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="MIT license"></a>
  <a href="https://github.com/navi-crwn/HEL.ink/actions/workflows/tests.yml"><img src="https://github.com/navi-crwn/HEL.ink/actions/workflows/tests.yml/badge.svg?branch=main" alt="tests workflow"></a>
</p>

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="docs/readme/hero-en-dark.webp"><img src="docs/readme/hero-en-light.webp" alt="HEL.ink · HOP 家族中心" width="100%"></picture></p>

<p align="center"><b>HEL.ink 是 HOP 的账户门户和家族目录。只需使用 HOP ID 登录一次，即可在 LinkHop、BioHop、PixelHop、NoteHop、FileHop 和 PayHop 之间无缝切换。</b></p>

<p align="center">
  <a href="https://hel.ink">hel.ink</a> ·
  <a href="https://hub.hel.ink">hub.hel.ink</a> ·
  <a href="#run">自建部署</a> ·
  <a href="#features">功能特性</a> ·
  <a href="#faq">常见问题</a> ·
  <a href="#family">HOP 家族</a>
</p>

---

一条命令安装（它会先检查你的电脑，只问几个问题，还能为你装好 HOP ID 中心）：

```bash
curl -fsSL https://raw.githubusercontent.com/navi-crwn/HEL.ink/main/install.sh | bash
```

已克隆仓库时：`./install.sh` · 更新：`./update.sh` · 卸载：`./uninstall.sh`。加上 `--yes` 即接受所有默认值；`--help` 列出全部选项。

## 家族中心与账户门户

适用于 LinkHop、BioHop、PixelHop、NoteHop、FileHop 和 PayHop 的中心账户门户、HOP ID 单点登录和家族目录。

<a id="features"></a>

## 功能特性

- **一次登录 (HOP ID)**: 一个账户即可使用 LinkHop、BioHop、PixelHop、NoteHop、FileHop 和 PayHop，可用邮箱或 Google 登录。每个应用会收到一张签名票据，只能使用一次，有效期两分钟。在中心退出登录也会结束你在各应用中的会话。
- **应用启动器**: 控制台、侧边栏和页脚会列出本中心运行的应用。
- **账户安全**: 密码以慢速哈希保存（bcrypt，Laravel 的默认设置）。支持带恢复码的双重验证、最近五次登录记录，填写密钥后还可启用 Cloudflare Turnstile。新邮箱需要确认，原邮箱可在 7 天内撤销更改。
- **SSO 网关、CSP 与共享界面**: 每个页面都带有 Content-Security-Policy（应用页面使用 nonce），SSO 交接经过签名并由各应用验证，对话框以及语言和账号菜单来自共享的 HopUI 包。
- **统一的控件标准**: 输入框、下拉框和按钮共用同一圆角和高度（`--hop-ctl-*` 令牌），手机上为 16 px 文字和 44 px 触控区域，减少动态效果时为静态布局。
- **数据库**: 中心、LinkHop 和 BioHop 共用一个 MySQL、MariaDB 或 SQLite 数据库，各有自己的迁移表（中心为 `migrations_hub`）。其他每个应用各有自己的 SQLite 文件。
- **健康检查**: 中心每分钟检查一次每个应用，并在 `/status` 显示结果。连续三次失败后，如果已配置，会发送邮件或 Telegram 消息。
- **家族资产**: 图标、Inter、Instrument Serif 和 JetBrains Mono 字体以及 3D 图块，均带 SRI 哈希。自建中心从自己的 `/hop-assets/` 提供；在 hel.ink 上位于 `hel.ink/hop-assets/`。
- **API 密钥**: 在中心创建，一个密钥可同时用于 LinkHop 和 PixelHop。你可以设定每个密钥的权限和有效期，并在同一列表中撤销（[docs/api-keys.md](docs/api-keys.md)，英文）。
- **公告与反馈**: 在中心发布的公告也会显示在各应用中（订阅源：`/announcements.json`）。`/feedback` 的反馈表单可附上截图，内容在 Imperium 中查看。
- **导出与删除**: 用户可将账户数据下载为 JSON，同一页面还有各应用导出的链接。删除账户会删除它在每个应用中的数据；中心会重复发送通知，直到每个应用都已接受。已删除的短链接和个人主页的名称会保留 90 天。
- **管理页面**: 账户、公告和应用，位于 `/admin`。
- **免费开源**: MIT 许可证，九种语言。

<a id="run"></a>

## 自建您的 Hub

Hub 运行在标准现代 PHP 基础设施上。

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

## 常见问题

**什么是 HOP ID？**
HOP ID 是 HOP 家族的集中认证系统。拥有一个账户即可使用所有 HOP 应用。

**我能单独运行 Hub 吗？**
可以。单独的 Hub 就能提供账户、登录和启动器。反过来则不行：每个应用都需要一个 Hub，应用的安装程序会新建一个，或接入你已有的 Hub。

**单点登出如何工作？**
从 Hub 登出会结束你在那里的会话，Hub 还会通知每个已连接的应用也结束会话。

**HEL.ink 是开源的吗？**
是的，HEL.ink 和所有公开的 HOP 应用均采用宽松的 MIT 许可证。

<a id="family"></a>

## 自行托管

<!-- self-hosting:start -->
HEL.ink 所需的一切都在公开仓库中：不需要私有仓库、令牌或 hel.ink 账户。详细说明见家族指南：[docs/self-hosting.md](https://github.com/navi-crwn/HEL.ink/blob/main/docs/self-hosting.md)（英文）。

| 组件 | 对 HEL.ink 而言 | 作用 |
| --- | --- | --- |
| [HEL.ink](https://github.com/navi-crwn/HEL.ink) (中心，HOP ID) | 就是本仓库 | 所有应用的账户与登录 |
| [hop/auth](https://github.com/navi-crwn/hop-auth), [hop/ui](https://github.com/navi-crwn/hop-ui), [hop/safety](https://github.com/navi-crwn/hop-safety) | 已附带在 `packages/` 中 | 共享 PHP 代码：登录、界面、链接安全 |
| [Imperium](https://github.com/navi-crwn/Imperium) | 可选 | 整个家族的管理面板；需要中心 |
| 家族字体与浮动图块 | 已包含：由你的中心从自己的 `/hop-assets/` 提供 | 所有应用共用的外观 |

- **安装顺序**：先装本中心，再装各应用，需要时最后装 Imperium。用 `php artisan db:seed --class='Database\Seeders\HopAppsSeeder' --force` 登记各应用。[`install-family.sh`](install-family.sh) 可一次完成全部步骤。
- **最少设置**：`APP_URL`, `HUB_HOST`, `HOP_SSO_SECRET`, `DB_*`, `LINKHOP_URL` … `PAYHOP_URL` (每个应用一个); 使用 Imperium 时: `HOP_CONTROL_URL`, `HOP_SSO_SECRET_IMPERIUM`。
- **单独运行或加入家族**：单独的中心即可提供账户、登录与启动器；各应用的 README 会说明还需要什么。
- **没有 Imperium 时**：中心保留自己的账户、公告和应用管理页面（`/admin`）。Imperium 另外提供各应用的内容、举报、设置和健康状态，PixelHop 和 NoteHop 中的账户操作，NoteHop 账户列表，内容警告，以及在 PixelHop 中封禁文件。
<!-- self-hosting:end -->

## HOP 家族

HEL.ink 是注重隐私的开源应用家族中心。

| 应用 | 线上地址 | 代码 | 功能 |
| --- | --- | --- | --- |
| **HOP ID** | `hel.ink` · `hub.hel.ink` | 本仓库 | 账户门户，HOP ID 登录 |
| **LinkHop** | `link.hel.ink` · `hel.ink/l/…` | [navi-crwn/LinkHop](https://github.com/navi-crwn/LinkHop) | 短链接与二维码生成 |
| **BioHop** | `bio.hel.ink` · `hel.ink/b/…` | [navi-crwn/BioHop](https://github.com/navi-crwn/BioHop) | 个人主页与链接展示 |
| **PixelHop** | `pixel.hel.ink` · `p.hel.ink/…` | [navi-crwn/PixelHop](https://github.com/navi-crwn/PixelHop) | 图片与媒体存储托管 |
| **NoteHop** | `note.hel.ink` · `n.hel.ink/…` | [navi-crwn/NoteHop](https://github.com/navi-crwn/NoteHop) | 客户端加密的私密便签 |
| **FileHop** | `file.hel.ink` | [navi-crwn/FileHop](https://github.com/navi-crwn/FileHop) | 在浏览器中转换文件，无需上传 |
| **PayHop** | `pay.hel.ink` | [navi-crwn/PayHop](https://github.com/navi-crwn/PayHop) | 生成支付二维码并分摊账单；任何内容都不会离开你的浏览器。 |

## 更新日志

变更记录在 [CHANGELOG.md](CHANGELOG.md) 中。

<a id="security"></a>

## 帮助与支持

发现问题或需要协助？请在以下地址提交议题： <a href="https://github.com/navi-crwn/HEL.ink/issues">GitHub Issues</a> 或提交拉取请求。

---

<p align="center"><sub>HEL.ink · HOP ID · HOP 家族的一员 · <a href="https://hel.ink">hel.ink</a></sub></p>
