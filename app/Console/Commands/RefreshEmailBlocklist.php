<?php

namespace App\Console\Commands;

use App\Support\EmailDomains;
use Illuminate\Console\Command;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Fetches the disposable-email-domains list and keeps the last good copy when the download fails or looks wrong. Without
 * options it writes the server's copy (storage/framework); with --snapshot it rewrites the file committed in the repository,
 * which is what to run before a release.
 */
class RefreshEmailBlocklist extends Command
{
    protected $signature = 'hop:email-blocklist:refresh {--snapshot : write the committed snapshot instead of the server copy (run before a release)}';

    protected $description = 'Refresh the list of throwaway e-mail domains the hub refuses';

    private const MIN_BYTES = 20000;

    private const MIN_DOMAINS = 1000;

    public function handle(): int
    {
        $url = (string) config('hop.email.blocklist_url');
        try {
            // A busy or restarting source gets two more chances; an answer like 404 does not change by asking again.
            $res = Http::connectTimeout(10)->timeout(30)->retry([3000, 15000], when: fn (\Throwable $e) => ! $e instanceof RequestException
                || $e->response->status() === 429 || $e->response->serverError(), throw: false)->get($url);
        } catch (\Throwable $e) {
            return $this->keep('the download failed ('.class_basename($e).': '.$e->getMessage().')');
        }
        if (! $res->successful()) {
            return $this->keep('the source answered '.$res->status());
        }
        $body = (string) $res->body();
        $lines = array_filter(array_map('trim', preg_split('/\R/', $body) ?: []), fn ($l) => $l !== '' && $l[0] !== '#');
        $domains = EmailDomains::parse($body);
        if (strlen($body) < self::MIN_BYTES || count($domains) < self::MIN_DOMAINS || count($domains) < 0.95 * count($lines)) {
            return $this->keep('the answer does not look like the list ('.count($domains).' domains from '.count($lines).' lines)');
        }
        $target = $this->option('snapshot') ? EmailDomains::snapshotPath() : EmailDomains::refreshedPath();
        // A copy this user may not read (made by hand by another one) counts as none: it is replaced below when the folder allows it.
        $current = is_file($target) ? @file_get_contents($target) : false;
        $before = $current === false ? 0 : count(EmailDomains::parse($current));
        if ($before > 0 && count($domains) < 0.5 * $before) {
            return $this->keep('the new list is less than half of the current one ('.count($domains).' against '.$before.')');
        }
        if (($why = $this->write($target, implode("\n", $domains)."\n", $current)) !== null) {
            return $this->keep($why);
        }
        EmailDomains::forget();
        $this->info(count($domains).' domains written to '.$target.'.');
        if ($this->option('snapshot')) {
            $this->line('Update the commit and the date in resources/data/disposable_email_blocklist.NOTICE.md, then commit both files.');
        }

        return self::SUCCESS;
    }

    /**
     * Puts the list in place, or says why it could not. Normally through a new file and a rename, so a sign-up never reads half
     * a list. When this user may change the file but not add one to the folder, the file itself is written, and the old text
     * goes back if that stops halfway.
     */
    private function write(string $target, string $text, string|false $current): ?string
    {
        $tmp = $target.'.'.bin2hex(random_bytes(4)).'.tmp';   // never the leftover of another user's run
        $error = 'only a part was written, is the disk full?';
        // Laravel turns a failed write into an exception; here the reason is wanted instead.
        set_error_handler(function (int $level, string $message) use (&$error) {
            $error = $message;

            return true;
        });
        try {
            if (file_put_contents($tmp, $text) === strlen($text)) {
                chmod($tmp, 0644);   // the web server's user reads it, whatever umask this run has
                if (rename($tmp, $target)) {
                    return null;
                }
            }
            if (is_file($tmp)) {
                unlink($tmp);
            }
            if ($current !== false && is_writable($target)) {
                if (file_put_contents($target, $text, LOCK_EX) === strlen($text)) {
                    return null;
                }
                file_put_contents($target, $current, LOCK_EX);
            }
        } finally {
            restore_error_handler();
        }
        $user = function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? posix_geteuid()) : 'unknown';

        return $target.' could not be written as user '.$user.' ('.$error.')';
    }

    /** The last good list stays in use. The reason goes to the log too: the scheduler throws the output away. */
    private function keep(string $why): int
    {
        $this->error('The list was not changed: '.$why.'.');
        Log::warning('email-blocklist: not refreshed, the last good list stays in use', ['reason' => $why]);

        return self::FAILURE;
    }
}
