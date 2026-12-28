<?php

namespace App\Support;

use Hop\Ui\Apps;
use Hop\Ui\Assets;

/**
 * The HOP apps as the home page tabs and the /apps/{app} pages tell them: name, mark and
 * address from the asset manifest; story, features, bento grid and call to action as translatable
 * text (lang/*.json, English is the key).
 */
final class FamilyStory
{
    public const APPS = ['linkhop', 'biohop', 'pixelhop', 'notehop', 'filehop', 'payhop'];

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        $manifest = collect(Assets::family())->keyBy('slug');
        $text = [
            'linkhop' => [
                'kicker' => __('Short links'),
                'story' => __('Long links are hard to share and you never know who clicks them. LinkHop makes them short, counts every click without tracking people, and checks links for scams.'),
                'features' => [__('Your own short links at hel.ink/l/…'), __('QR codes in PNG, SVG or JPG'), __('Clicks by country, device and referrer'), __('An API with keys you can limit, and ShareX')],
                'cta' => __('Shorten a link'),
                'steps' => [
                    [__('Paste your link'), __('Paste any long URL and choose an optional custom alias slug.')],
                    [__('Customize & Protect'), __('Generate high-res QR codes, set an optional password, or add UTM tags.')],
                    [__('Track Safely'), __('Share your link at hel.ink/l/… and view privacy-safe click metrics.')],
                ],
                'faqs' => [
                    [__('Where do links live?'), __('Short links are hosted at hel.ink/l/{slug}. Legacy links redirect automatically.')],
                    [__('How does LinkHop protect users?'), __('Destination targets are checked against automated security blocklists to stop phishing.')],
                    [__('Are visitor IPs tracked?'), __('No. Only a hash of the address is kept, and it changes every day. The detailed click records are deleted after 30 days.')],
                ],
            ],
            'biohop' => [
                'kicker' => __('Link in bio'),
                'story' => __('One page for everything you share: links, profiles, music, videos and a contact card, at hel.ink/b/yourname.'),
                'features' => [__('17 themes, or your own colors and fonts'), __('Blocks for links, embeds, maps and vCards'), __('Views and clicks per block'), __('Password or 18+ gate')],
                'cta' => __('Create your bio'),
                'steps' => [
                    [__('Claim your name'), __('Choose your unique handle at hel.ink/b/yourname with your HOP ID.')],
                    [__('Arrange your blocks'), __('Add links, videos, music embeds, maps, and portfolio cards with drag-and-drop.')],
                    [__('Pick your style'), __('Pick one of 17 themes, or set the colors, font and background yourself.')],
                ],
                'faqs' => [
                    [__('Is BioHop free?'), __('Yes, completely free with no premium tiers or paywalled themes.')],
                    [__('Can I password-protect my page?'), __('Yes, you can set a password, or ask visitors to confirm that they are 18 or older.')],
                    [__('Are bio slugs separate from links?'), __('Yes, bio pages live under /b/ and do not conflict with short links under /l/.')],
                ],
            ],
            'pixelhop' => [
                'kicker' => __('Image hosting'),
                'story' => __('Drop an image, video or PDF and get a link that previews well everywhere. Your location is removed from photos and videos before anyone sees them.'),
                'features' => [__('Images, videos and PDFs'), __('Albums and direct links'), __('A photo studio that runs in your browser'), __('An API and ShareX config')],
                'cta' => __('Upload a file'),
                'steps' => [
                    [__('Drag & Drop'), __('Upload images, PDFs, or short clips quickly from any desktop or mobile browser.')],
                    [__('Edit & Sanitize'), __('The location is removed from photos and videos; edit or crop in the browser studio.')],
                    [__('Share anywhere'), __('Copy direct image links or album URLs hosted cleanly at p.hel.ink.')],
                ],
                'faqs' => [
                    [__('What files are supported?'), __('Photos (JPG, PNG, WebP and GIF), videos (MP4, WebM and MOV) and PDF documents.')],
                    [__('What is the difference between pixel and p?'), __('pixel.hel.ink is your management studio; p.hel.ink serves shared media files.')],
                    [__('Can I use ShareX?'), __('Yes, download your custom .sxcu configuration file from the PixelHop settings.')],
                ],
            ],
            'notehop' => [
                'kicker' => __('Encrypted notes'),
                'story' => __('Notes only the people you choose can read. By default a note is locked in your browser before it is saved, so not even the server can read it.'),
                'features' => [__('End-to-end encrypted in the browser'), __('Read-only, edit or reply links'), __('Burn after reading and timed notes'), __('Nine languages')],
                'cta' => __('Write a note'),
                'steps' => [
                    [__('Write your note'), __('Type your private note or attach a document in your browser.')],
                    [__('Client-side encryption'), __('AES-GCM encrypts your data locally; the decryption key stays in the URL fragment (#k=...).')],
                    [__('Share securely'), __('Send the link (n.hel.ink/slug#k=...); set it to burn after reading or expire on a timer.')],
                ],
                'faqs' => [
                    [__('Can the server read my note?'), __('Not an encrypted note, which is the default: its cryptographic key is in the URL hash fragment, which browsers never send to the server. A basic note is readable by the server.')],
                    [__('What happens if I lose the link?'), __('Nobody can make a new key for you. If you were signed in and saved the note to your account, open My notes, unlock your vault, and the note opens from there. Otherwise an encrypted note stays closed. A basic note has no such key: you only need its link.')],
                    [__('What is burn-after-reading?'), __('The note is deleted from the server after it was opened once. You can also allow 3 or 10 openings.')],
                ],
            ],
            'filehop' => [
                'kicker' => __('File conversion'),
                'story' => __('Turn an image, a PDF, a table or an archive into the format you need, right in your browser. Your files are converted on your device, without an upload.'),
                'features' => [__('Images to WebP, JPEG, PNG or PDF, iPhone photos (HEIC) included'), __('Merge, split, rotate and pick PDF pages'), __('CSV, JSON, YAML and TSV in any direction, and tables from Excel'), __('ZIP or GZIP for any file, and Send to another device')],
                'cta' => __('Convert a file'),
                'steps' => [
                    [__('Drop your files'), __('Drag files onto the page, paste them, or pick them; up to 50 at a time.')],
                    [__('Pick a format'), __('Each file gets the formats that make sense for it, or set one for a whole group.')],
                    [__('Convert and download'), __('Your own device does the work; download each result, or all of them in one ZIP.')],
                ],
                'faqs' => [
                    [__('Are my files uploaded?'), __('No. FileHop converts in your browser tab, and a conversion sends no file. In your browser\'s network tab you see parts of the app being loaded, never your file being sent. Two things do send a file, and only when you press them: Save to PixelHop and Send.')],
                    [__('Do I need an account?'), __('No. Every conversion works without an account. With a HOP ID you get a dashboard, you can send files of up to 4 GB instead of 2 GB to another device, and where it is switched on you can save a result to PixelHop.')],
                    [__('Which formats does FileHop handle?'), __('Images, PDF, CSV/TSV/JSON/YAML, XLSX tables, Markdown/HTML/text and ZIP/TAR/GZIP archives. Any file can be packed into a ZIP or GZIP. Video, audio and DOCX are not there yet.')],
                ],
            ],
            'payhop' => [
                'kicker' => __('Payment QR'),
                'story' => __('Make a QR code that pays the right person the right amount, or split a bill between friends. It all happens in your browser tab: what you type is not sent anywhere unless you choose to save it.'),
                'features' => [__('QR codes for nine formats, from PayPal.me and SEPA to QRIS'), __('See who a code pays before you share it'), __('Split a bill by person, item, tax and tip'), __('Saved payment methods, only if you choose to')],
                'cta' => __('Make a payment QR'),
                'steps' => [
                    [__('Pick a format'), __('Choose the payment scheme and fill in the details.')],
                    [__('Check the code'), __('PayHop shows who the code pays and how much before you download it.')],
                    [__('Share or split'), __('Download the QR, or divide a bill and give each person their own code.')],
                ],
                'faqs' => [
                    [__('Does PayHop move money?'), __('No. PayHop only makes the QR code. Your bank or wallet app makes the payment.')],
                    [__('Are my payment details uploaded?'), __('No. Codes are made in your browser tab. If you sign in and choose to save a payment method, it is stored encrypted and you can delete it at any time.')],
                    [__('Do I need a HOP ID to use PayHop?'), __('No. Every tool works without an account. A HOP ID only adds saved payment methods and history.')],
                ],
            ],
        ];
        $out = [];
        foreach ($manifest as $slug => $app) {
            // Only the apps this install runs: a self-hosted hub never advertises hel.ink's apps.
            if (! ($app['public'] ?? false) || ! isset($text[$slug]) || ! Apps::installed($slug)) {
                continue;
            }
            // The texts name addresses of hel.ink; on a hub of your own they name yours.
            array_walk_recursive($text[$slug], function (string &$words) {
                $words = hop_own_hosts($words);
            });
            $url = Apps::isProduction() ? $app['url'] : rtrim((string) config('hop.apps.'.$slug.'.url', $app['url']), '/');
            $out[$slug] = $text[$slug] + [
                'slug' => $slug,
                'name' => $app['name'],
                'url' => $url,
                'public_prefix' => Apps::isProduction() ? ($app['public_prefix'] ?? $app['url']) : $url.(parse_url($app['public_prefix'] ?? '', PHP_URL_PATH) ?: '/'),
                'host' => parse_url($url, PHP_URL_HOST),
                'mark' => $app['icons']['mark']['url'],
                'color' => $app['color'] ?? '#6366f1',
                'ground' => self::underWhite($app['color'] ?? '#6366f1'),
                'repo' => $app['repo'] ?? null,
                'screenshot' => '/images/apps/'.$slug.'.webp',
            ];
        }

        return $out;
    }

    /** The colour of an app as the ground of white text: the same hue, no lighter than 4.5:1 allows. */
    public static function underWhite(string $hex): string
    {
        $light = array_map(fn (string $c) => ($v = hexdec($c) / 255) <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, str_split(ltrim($hex, '#'), 2));
        $scale = min(1, 0.175 / (0.2126 * $light[0] + 0.7152 * $light[1] + 0.0722 * $light[2] ?: 1));
        $dark = array_map(fn (float $v) => ($v *= $scale) <= 0.0031308 ? $v * 12.92 : 1.055 * $v ** (1 / 2.4) - 0.055, $light);

        return '#'.implode('', array_map(fn (float $v) => sprintf('%02x', (int) round($v * 255)), $dark));
    }

    /** @return array<string, mixed>|null */
    public static function find(string $slug): ?array
    {
        return self::all()[$slug] ?? null;
    }
}
