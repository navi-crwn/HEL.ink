<?php

namespace App\Services;

use App\Jobs\PurgeAppAccount;
use App\Models\FeedbackReport;
use App\Models\HopApp;
use App\Models\User;
use App\Models\UsernameHistory;
use App\Support\Avatar;
use App\Support\HopApps;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Removes a HOP ID: the hub's own rows (sessions, sign-ins, activity, API
 * tokens, roles), user files (avatars, link QR codes) and the user row. The
 * files of bio pages are BioHop's, on its own disk: the hub only lists them,
 * all of them, for a repeat that arrives after the rows are gone. Calls each
 * configured sibling app's `/internal/accounts/{id}` purge endpoint before
 * cascading rows, keeps the username on hold and broadcasts `account.deleted`
 * with the collected file paths so apps with separate storage clean up their copies too.
 */
class UserDeletion
{
    public function delete(User $user): void
    {
        abort_if($user->fresh()?->isSuperAdmin(), 403, 'Superadmin accounts are permanent and cannot be deleted.');
        $qrFiles = $this->collectQrFiles($user->id);
        $bioFiles = $this->collectBioFiles($user->id);
        $user->deletedFiles = [
            'qr_codes' => $qrFiles,
            'bio_uploads' => $bioFiles,
        ];

        $this->purgeInApps($user->id, $user->deletedFiles);

        Avatar::delete($user);
        $this->deleteFeedback($user->id);
        $userId = $user->id;
        $keys = DB::transaction(function () use ($user) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('login_histories')->where('user_id', $user->id)->delete();
            DB::table('activity_logs')->where('user_id', $user->id)->delete();
            if (Schema::hasTable('hub_reminder_dismissals')) {
                DB::table('hub_reminder_dismissals')->where('user_id', $user->id)->delete();
            }
            $keys = DB::table('api_tokens')->where('user_id', $user->id)->delete();
            DB::table('roles')->where('user_id', $user->id)->delete();
            if (Schema::hasTable('links')) {
                DB::table('links')->where('user_id', $user->id)->delete();
            }
            if (Schema::hasTable('bio_pages')) {
                $pageIds = DB::table('bio_pages')->where('user_id', $user->id)->pluck('id')->all();
                if ($pageIds !== [] && Schema::hasTable('bio_links')) {
                    DB::table('bio_links')->whereIn('bio_page_id', $pageIds)->delete();
                }
                DB::table('bio_pages')->where('user_id', $user->id)->delete();
            }
            $this->holdUsernames($user);
            $user->delete();

            return $keys;
        });
        ApiKeys::announceAll($userId, $keys);

        foreach ($qrFiles as $path) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * Nobody can take the freed name (or one the account left shortly before) and pass for this person: it stays held
     * for hop.username_hold_days. Only the name and the date are kept, no trace of whose it was.
     */
    private function holdUsernames(User $user): void
    {
        $names = UsernameHistory::query()->where('user_id', $user->id);
        $earned = $user->username !== null && UsernameHistory::earnsHold($user);
        (clone $names)->where('held', false)->delete();
        $names->update(['user_id' => null]);
        if ($earned) {
            UsernameHistory::create(['user_id' => null, 'username' => $user->username, 'released_at' => now(), 'held' => true]);
        }
    }

    /** The reports this account sent go with it, each with its screenshot (the model removes the file). */
    private function deleteFeedback(int $userId): void
    {
        if (! Schema::hasTable('feedback_reports')) {
            return;
        }
        FeedbackReport::where('user_id', $userId)->get()->each->delete();
    }

    /** @return list<string> */
    private function collectQrFiles(int $userId): array
    {
        if (! Schema::hasTable('links')) {
            return [];
        }
        $out = [];
        foreach (DB::table('links')->where('user_id', $userId)->whereNotNull('qr_code_path')->pluck('qr_code_path') as $raw) {
            $path = preg_replace('#^/?storage/#', '', trim((string) $raw));
            if ($path !== '' && ! str_contains($path, '..')) {
                $out[] = $path;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Every file the account's bio pages, their blocks and their saved versions refer to: the same places as BioHop's
     * BioUploads::ofPage. BioHop cannot look them up itself after the deletion, because bio_pages goes with the users
     * row (a cascading foreign key).
     *
     * @return list<string>
     */
    private function collectBioFiles(int $userId): array
    {
        if (! Schema::hasTable('bio_pages')) {
            return [];
        }
        $decode = fn (mixed $json): array => is_array($json) ? $json : (array) json_decode((string) $json, true);
        $ofPage = function (array $page) use ($decode): array {
            $qr = $decode($page['qr_settings'] ?? null);

            return [...array_map(fn (string $c) => $page[$c] ?? null, ['avatar_url', 'background_image', 'background_value', 'cover_image', 'og_image', 'favicon']), $qr['image'] ?? null, $qr['logo_url'] ?? null];
        };
        $ofBlock = fn (array $block): array => [
            $block['thumbnail_url'] ?? null, $block['custom_icon'] ?? null, $block['content'] ?? null,
            ...array_map(fn ($image) => is_array($image) ? ($image['url'] ?? null) : null, array_values((array) ($decode($block['settings'] ?? null)['images'] ?? []))),
        ];

        $found = [];
        $pageIds = [];
        foreach (DB::table('bio_pages')->where('user_id', $userId)->get() as $page) {
            $pageIds[] = $page->id;
            array_push($found, ...$ofPage((array) $page));
        }
        if ($pageIds !== [] && Schema::hasTable('bio_links')) {
            foreach (DB::table('bio_links')->whereIn('bio_page_id', $pageIds)->get() as $block) {
                array_push($found, ...$ofBlock((array) $block));
            }
        }
        if ($pageIds !== [] && Schema::hasTable('bio_revisions')) {
            foreach (DB::table('bio_revisions')->whereIn('bio_page_id', $pageIds)->select(['id', 'snapshot'])->lazyById(10) as $version) {
                $snapshot = $decode($version->snapshot);
                array_push($found, ...$ofPage((array) ($snapshot['page'] ?? [])));
                foreach ((array) ($snapshot['blocks'] ?? []) as $block) {
                    array_push($found, ...$ofBlock((array) $block));
                }
            }
        }
        $out = [];
        foreach ($found as $raw) {
            $path = preg_replace('#^/?storage/#', '', trim(is_scalar($raw) ? (string) $raw : ''));
            if (preg_match('#^(avatars|bio-images|bio-thumbnails|bio-icons|qr-logos|bio-audio|bio-files)/[A-Za-z0-9._-]+$#', (string) $path)) {
                $out[] = $path;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Tell configured sibling apps (LinkHop, BioHop) to purge their local files
     * and rows before the user row is deleted. An app that is down or refuses
     * does not block the deletion, but its purge is queued again with backoff
     * (the endpoint works by user id, so a repeat is safe). One that is switched
     * off or has no secret gets it when it is back (UndeliveredEvent).
     *
     * @param  array<string, list<string>>  $files
     */
    private function purgeInApps(int $userId, array $files): void
    {
        foreach (PurgeAppAccount::APPS as $slug) {
            $app = HopApps::find($slug);
            if (! $app?->isConfigured()) {
                if ($app || HopApp::where('slug', $slug)->exists()) {
                    (new PurgeAppAccount($slug, $userId, $files))->keep();
                }

                continue;
            }
            if (PurgeAppAccount::send($app, $userId, $files)) {
                continue;
            }
            try {
                PurgeAppAccount::dispatch($app->slug, $userId, $files)->delay(now()->addMinute());
            } catch (\Throwable) {
                Log::error('App account purge could not be queued', ['app' => $app->slug]);
                (new PurgeAppAccount($app->slug, $userId, $files))->keep();
            }
        }
    }
}
