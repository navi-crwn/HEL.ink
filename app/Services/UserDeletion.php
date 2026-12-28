<?php

namespace App\Services;

use App\Jobs\PurgeAppAccount;
use App\Models\HopApp;
use App\Models\UndeliveredEvent;
use App\Models\User;
use App\Models\UsernameHistory;
use App\Support\Avatar;
use App\Support\HopApps;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Removes a HOP ID: the hub's own rows (sessions, sign-ins, activity, API
 * tokens, roles, feedback), LinkHop's links and BioHop's pages in the shared
 * database, the user row, and the files on the hub's disk.
 *
 * Everything that cannot be undone waits for the commit. The transaction
 * deletes the rows and writes down, beside them, what has to happen next
 * (UndeliveredEvent): `account.deleted` for every app, the purge call for
 * LinkHop and BioHop with the file names they can no longer look up, and the
 * hub's own files. When the transaction or its commit fails, the account and
 * all it has are as before, here and in every app. When the server stops right
 * after the commit, hop:events-retry does the rest.
 */
class UserDeletion
{
    /** @param  ?Closure  $record  writes the log line of who did it, in the same transaction */
    public function delete(User $user, ?Closure $record = null): void
    {
        abort_if($user->fresh()?->isSuperAdmin(), 403, 'Superadmin accounts are permanent and cannot be deleted.');
        try {
            DB::transaction(fn () => $this->deleteRows($user, $record));
        } catch (\Throwable $e) {
            self::abandonTransaction();
            // The connection can break after the database had saved it all: then the account is gone, and the rest follows.
            if (rescue(fn () => User::whereKey($user->id)->doesntExist(), false, false)) {
                report($e);

                return;
            }
            $user->exists = true;
            throw $e;
        }
    }

    private function deleteRows(User $user, ?Closure $record): void
    {
        if (! User::whereKey($user->id)->lockForUpdate()->exists()) {
            return; // deleted a moment ago by somebody else
        }
        $qrFiles = $this->collectQrFiles($user->id);
        $bioFiles = $this->collectBioFiles($user->id);
        $user->deletedFiles = [
            'qr_codes' => $qrFiles,
            'bio_uploads' => $bioFiles,
        ];
        $ownFiles = UndeliveredEvent::write(UndeliveredEvent::HUB, UndeliveredEvent::FILES, 'files-'.$user->id, '', [
            'public' => [...$qrFiles, ...($user->avatar_path ? [Avatar::diskPath($user->avatar_path)] : [])],
            'local' => $this->deleteFeedback($user->id),
        ]);
        $purges = $this->writePurges($user->id, $user->deletedFiles);

        DB::table('sessions')->where('user_id', $user->id)->delete();
        DB::table('login_histories')->where('user_id', $user->id)->delete();
        DB::table('activity_logs')->where('user_id', $user->id)->delete();
        if (Schema::hasTable('hub_reminder_dismissals')) {
            DB::table('hub_reminder_dismissals')->where('user_id', $user->id)->delete();
        }
        ApiKeys::revokeAll($user);
        DB::table('roles')->where('user_id', $user->id)->delete();
        if (Schema::hasTable('links')) {
            $this->holdLinkNames($user->id);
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
        $user->delete(); // the model writes account.deleted for the apps
        if ($record) {
            $record();
        }
        DB::afterCommit(function () use ($ownFiles, $purges) {
            rescue(function () use ($ownFiles) {
                if ($ownFiles->fresh()) {
                    $ownFiles->deleteFiles();
                    $ownFiles->delete();
                }
            });
            foreach ($purges as $purge) {
                $purge->sendWritten();
            }
        });
    }

    /**
     * After a commit that failed Laravel leaves the transaction open on the connection and the after-commit callbacks
     * waiting for the next one. Both go, so nothing of this deletion can be saved or sent later in the same process.
     */
    private static function abandonTransaction(): void
    {
        $connection = DB::connection();
        if ($connection->transactionLevel() > 0) {
            return; // an outer transaction decides
        }
        rescue(function () use ($connection) {
            if ($connection->getPdo()->inTransaction()) {
                $connection->getPdo()->rollBack();
            }
        }, report: false);
        rescue(fn () => app('db.transactions')->rollback($connection->getName(), 0), report: false);
    }

    /**
     * LinkHop keeps the name of a deleted link from being taken by somebody else for 90 days. After the commit it cannot
     * see the links any more, so the names are held here, with the rows that go. An older LinkHop has no such list.
     */
    private function holdLinkNames(int $userId): void
    {
        if (! Schema::hasTable('retired_slugs') || ! Schema::hasColumns('retired_slugs', ['user_id', 'guest'])) {
            return;
        }
        $row = ['user_id' => null, 'guest' => false, 'retired_at' => now(), 'reusable_after' => now()->addDays((int) config('hop.link_name_hold_days', 90))];
        DB::table('links')->where('user_id', $userId)->select(['id', 'slug'])->chunkById(500, function ($links) use ($row) {
            $slugs = $links->map(fn ($link) => mb_strtolower((string) $link->slug))->unique();
            DB::table('retired_slugs')->upsert($slugs->map(fn (string $slug) => ['slug' => $slug] + $row)->values()->all(), ['slug'], array_keys($row));
        });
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

    /**
     * The reports this account sent go with it. In one query and not through the model, which would delete the pictures
     * before the commit.
     *
     * @return list<string> the pictures, to delete afterwards
     */
    private function deleteFeedback(int $userId): array
    {
        if (! Schema::hasTable('feedback_reports')) {
            return [];
        }
        $pictures = DB::table('feedback_reports')->where('user_id', $userId)->whereNotNull('screenshot_path')->pluck('screenshot_path')->all();
        DB::table('feedback_reports')->where('user_id', $userId)->delete();

        return $pictures;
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
     * LinkHop and BioHop also remove what only they know: files on their own disk, saved codes, keys. The call is written
     * down here and made after the commit. An app that is down does not block the deletion: the call is repeated until it
     * is accepted. One that is switched off or has no secret gets it when it is back.
     *
     * @param  array<string, list<string>>  $files
     * @return list<PurgeAppAccount> the calls that can be made now
     */
    private function writePurges(int $userId, array $files): array
    {
        $calls = [];
        foreach (PurgeAppAccount::APPS as $slug) {
            $app = HopApps::find($slug);
            $ready = (bool) $app?->isConfigured();
            if (! $ready && ! $app && HopApp::where('slug', $slug)->doesntExist()) {
                continue;
            }
            $call = new PurgeAppAccount($slug, $userId, $files, true);
            $call->write(quiet: $ready);
            if ($ready) {
                $calls[] = $call;
            }
        }

        return $calls;
    }
}
