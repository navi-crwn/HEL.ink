<p align="center">🌐 <a href="README.md">English</a> · <a href="README.zh-CN.md">简体中文</a> · <a href="README.de.md">Deutsch</a> · <b>Bahasa Indonesia</b> · <a href="README.ja.md">日本語</a> · <a href="README.pt-BR.md">Português (Brasil)</a> · <a href="README.es.md">Español</a> · <a href="README.fr.md">Français</a> · <a href="README.ru.md">Русский</a></p>

# HEL.ink — Pusat Keluarga HOP & HOP ID

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="Lisensi MIT"></a>
  <a href="https://github.com/navi-crwn/HEL.ink/actions/workflows/tests.yml"><img src="https://github.com/navi-crwn/HEL.ink/actions/workflows/tests.yml/badge.svg?branch=main" alt="workflow tests"></a>
</p>

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="docs/readme/hero-id-dark.webp"><img src="docs/readme/hero-id-light.webp" alt="HEL.ink: portal akun pusat dan direktori untuk keluarga HOP" width="100%"></picture></p>

<p align="center"><b>Satu akun HOP untuk setiap aplikasi — masuk sekali dan jelajahi seluruh ekosistem.</b></p>

<p align="center">
  <a href="https://hel.ink">hel.ink</a> ·
  <a href="https://hub.hel.ink">hub.hel.ink</a> ·
  <a href="#jalankan-sendiri">Jalankan sendiri</a> ·
  <a href="#fitur-utama">Fitur</a> ·
  <a href="#faq">FAQ</a> ·
  <a href="#keamanan">Keamanan</a> ·
  <a href="#lisensi">Lisensi</a>
</p>

---

Pasang dengan satu perintah (memeriksa komputer Anda dulu, hanya bertanya beberapa hal, dan bisa memasang hub HOP ID sekalian):

```bash
curl -fsSL https://raw.githubusercontent.com/navi-crwn/HEL.ink/main/install.sh | bash
```

Dari hasil clone: `./install.sh` · perbarui: `./update.sh` · hapus: `./uninstall.sh`. Tambahkan `--yes` untuk memakai semua nilai bawaan; `--help` menampilkan opsinya.

## Apa itu HEL.ink?

**HEL.ink** adalah beranda dan portal akun bagi keluarga aplikasi web **HOP** yang menjaga privasi dan dapat dipasang mandiri.

Repositori ini bertindak sebagai **pusat ekosistem**:
1. **Beranda publik (`hel.ink`)**: Memperkenalkan keluarga aplikasi, panduan pengguna, serta melayani aset merek dan tipografi terpusat.
2. **HOP ID (`hub.hel.ink`)**: Portal akun. Menerbitkan tiket SSO bertanda tangan, mengelola profil HOP ID, 2FA, pemulihan kata sandi, dan pemutusan sesi.
3. **Paket bersama (`hop-auth`, `hop-ui`, `hop-safety`)**: Fondasi autentikasi, layout antarmuka, dan pemindaian ancaman.

<a id="fitur-utama"></a>

## Fitur Utama

- **Satu proses masuk (HOP ID)**: satu akun membuka LinkHop, BioHop, PixelHop, NoteHop, FileHop, dan PayHop, dengan email atau Google. Setiap aplikasi menerima tiket bertanda tangan yang berlaku sekali pakai selama dua menit. Keluar di hub juga mengakhiri sesi Anda di aplikasi.
- **Peluncur aplikasi**: dasbor, bilah samping, dan footer menampilkan aplikasi yang dijalankan hub ini.
- **Keamanan akun**: kata sandi disimpan sebagai hash lambat (bcrypt, bawaan Laravel). Ada kode dua langkah dengan kode pemulihan, daftar lima login terakhir, dan Cloudflare Turnstile setelah kuncinya Anda isi. Alamat email baru harus dikonfirmasi, dan alamat lama dapat membatalkan perubahan selama 7 hari.
- **Gerbang SSO, CSP, dan UI bersama**: setiap halaman dikirim dengan Content-Security-Policy (memakai nonce di halaman aplikasi), serah terima SSO ditandatangani dan diverifikasi oleh aplikasi, dan dialog serta menu bahasa dan akun berasal dari paket bersama HopUI.
- **Satu standar kontrol**: kolom isian, pilihan, dan tombol memakai satu radius dan tinggi (token `--hop-ctl-*`), teks 16 px dan target sentuh 44 px di ponsel, serta tata letak statis saat gerak dikurangi.
- **Basis data**: hub, LinkHop, dan BioHop memakai satu basis data MySQL, MariaDB, atau SQLite, masing-masing dengan tabel migrasi sendiri (`migrations_hub` untuk hub). Setiap aplikasi lain punya file SQLite sendiri.
- **Pemeriksaan kesehatan**: hub memeriksa setiap aplikasi tiap menit dan menampilkan hasilnya di `/status`. Setelah tiga kali gagal berturut-turut, hub mengirim email atau pesan Telegram jika sudah Anda atur.
- **Aset keluarga**: logo, font Inter, Instrument Serif, dan JetBrains Mono, serta ubin 3D, dengan hash SRI. Hub Anda sendiri menyajikannya dari `/hop-assets/`; di hel.ink alamatnya `hel.ink/hop-assets/`.
- **Kunci API**: dibuat di hub, dan satu kunci bisa berlaku untuk LinkHop dan PixelHop. Anda menentukan izin dan masa berlaku tiap kunci, lalu mencabutnya di daftar yang sama ([docs/api-keys.md](docs/api-keys.md), bahasa Inggris).
- **Pengumuman dan masukan**: pengumuman yang ditulis di hub juga tampil di aplikasi (feed: `/announcements.json`). Formulir masukan di `/feedback` bisa disertai tangkapan layar; laporannya dibaca di Imperium.
- **Ekspor dan penghapusan**: data akun dapat diunduh sebagai JSON, dan ekspor tiap aplikasi ada di halaman yang sama. Menghapus akun menghapus datanya di setiap aplikasi; hub mengulang pesannya sampai semua aplikasi menerimanya. Nama link pendek dan halaman bio yang dihapus ditahan selama 90 hari.
- **Halaman admin**: akun, pengumuman, dan aplikasi, di `/admin`.
- **Gratis dan open source**: lisensi MIT, sembilan bahasa.

<a id="jalankan-sendiri"></a>

## Jalankan sendiri

Prasyarat: PHP 8.3+, Composer, Node.js 22+, serta SQLite atau MySQL/MariaDB.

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

## FAQ

**Apa itu HOP ID?**
HOP ID adalah layanan identitas pusat untuk keluarga HOP. Satu akun membuka akses ke semua aplikasi.

**Bisakah menjalankan hub tanpa aplikasi lain?**
Ya. Hub sendiri sudah memberi akun, proses masuk, dan peluncur. Sebaliknya tidak bisa: setiap aplikasi membutuhkan hub, dan pemasangnya akan memasang hub baru atau menghubungkan ke hub Anda.

**Bagaimana cara kerja logout berantai?**
Saat Anda keluar dari hub, sesi Anda di sana berakhir, dan hub memberi tahu setiap aplikasi yang terhubung untuk mengakhiri sesinya juga.

<a id="keluarga-hop"></a>

## Hosting sendiri

<!-- self-hosting:start -->
Semua yang dibutuhkan HEL.ink ada di repositori publik: tanpa repositori privat, tanpa token, dan tanpa akun hel.ink. Rinciannya ada di panduan keluarga: [docs/self-hosting.md](https://github.com/navi-crwn/HEL.ink/blob/main/docs/self-hosting.md) (bahasa Inggris).

| Komponen | Untuk HEL.ink | Fungsinya |
| --- | --- | --- |
| [HEL.ink](https://github.com/navi-crwn/HEL.ink) (hub, HOP ID) | Repositori ini | Akun dan proses masuk untuk semua aplikasi |
| [hop/auth](https://github.com/navi-crwn/hop-auth), [hop/ui](https://github.com/navi-crwn/hop-ui), [hop/safety](https://github.com/navi-crwn/hop-safety) | Sudah disertakan di `packages/` | Kode PHP bersama: proses masuk, antarmuka, keamanan tautan |
| [Imperium](https://github.com/navi-crwn/Imperium) | Opsional | Panel admin untuk seluruh keluarga; butuh hub |
| Font dan ubin keluarga | Sudah disertakan: hub Anda menyajikannya dari `/hop-assets/` miliknya | Tampilan bersama semua aplikasi |

- **Urutan pemasangan**: hub ini dulu, lalu aplikasinya, lalu Imperium bila perlu. Daftarkan aplikasi dengan `php artisan db:seed --class='Database\Seeders\HopAppsSeeder' --force`. [`install-family.sh`](install-family.sh) mengerjakan semuanya sekaligus.
- **Pengaturan minimum**: `APP_URL`, `HUB_HOST`, `HOP_SSO_SECRET`, `DB_*`, `LINKHOP_URL` … `PAYHOP_URL` (satu per aplikasi); dengan Imperium: `HOP_CONTROL_URL`, `HOP_SSO_SECRET_IMPERIUM`.
- **Sendiri atau dalam keluarga**: hub sendiri sudah memberi akun, proses masuk, dan peluncur; README tiap aplikasi menjelaskan apa lagi yang dibutuhkannya.
- **Tanpa Imperium**: hub tetap punya halaman admin sendiri untuk akun, pengumuman, dan aplikasi (`/admin`). Imperium menambahkan konten, laporan, pengaturan, dan kesehatan aplikasi, tindakan akun di PixelHop dan NoteHop, daftar akun NoteHop, peringatan konten, serta pemblokiran file di PixelHop.
<!-- self-hosting:end -->

## Keluarga HOP

HEL.ink adalah bagian dari keluarga aplikasi web **HOP** open-source di balik [hel.ink](https://hel.ink).

| Aplikasi | Alamat | Kode | Kegunaan |
| --- | --- | --- | --- |
| **HOP ID** | [hel.ink](https://hel.ink) · akun di `hub.hel.ink` | repo ini | Portal akun dan login satu pintu untuk semua app. |
| **LinkHop** | [link.hel.ink](https://link.hel.ink) · `hel.ink/l/…` | [navi-crwn/LinkHop](https://github.com/navi-crwn/LinkHop) | Pemendek tautan, kode QR, dan analitik klik. |
| **BioHop** | [bio.hel.ink](https://bio.hel.ink) · `hel.ink/b/…` | [navi-crwn/BioHop](https://github.com/navi-crwn/BioHop) | Halaman link-in-bio untuk semua profil Anda. |
| **PixelHop** | [pixel.hel.ink](https://pixel.hel.ink) · `p.hel.ink/…` | [navi-crwn/PixelHop](https://github.com/navi-crwn/PixelHop) | Hosting gambar dengan album dan tautan langsung. |
| **NoteHop** | [note.hel.ink](https://note.hel.ink) · `n.hel.ink/…` | [navi-crwn/NoteHop](https://github.com/navi-crwn/NoteHop) | Catatan privat terenkripsi yang dibagikan lewat tautan. |
| **FileHop** | [file.hel.ink](https://file.hel.ink) | [navi-crwn/FileHop](https://github.com/navi-crwn/FileHop) | Konversi file di browser, tanpa unggah |
| **PayHop** | [pay.hel.ink](https://pay.hel.ink) | [navi-crwn/PayHop](https://github.com/navi-crwn/PayHop) | Buat QR pembayaran dan patungan tagihan; tidak ada yang keluar dari browser Anda. |

## Changelog

Perubahan dicatat di [CHANGELOG.md](CHANGELOG.md).

<a id="keamanan"></a>

## Keamanan

Menemukan kerentanan? Laporkan secara privat melalui GitHub Security Advisories: [github.com/navi-crwn/HEL.ink/security/advisories](https://github.com/navi-crwn/HEL.ink/security/advisories). Jangan membuka isu publik untuk masalah keamanan. Lihat [SECURITY.md](SECURITY.md) untuk rincian lengkap.

<a id="lisensi"></a>

## Lisensi

[MIT](LICENSE) — bebas dan terbuka.

---

<p align="center"><sub>HEL.ink · HOP ID · bagian dari keluarga HOP · <a href="https://hel.ink">hel.ink</a></sub></p>
