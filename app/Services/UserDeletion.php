<?php

namespace App\Services;

use App\Jobs\PurgeAppAccount;
use App\Models\FeedbackReport;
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
 * tokens, roles), user files (avatars, link QR codes, bio uploads) and the
 * user row. Calls each configured sibling app's `/internal/accounts/{id}` purge
 * endpoint before cascading rows, holds the username, and broadcasts `account.deleted` with the
 * collected file paths so apps with separate storage clean up their copies too.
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
        DB::transaction(function () use ($user) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('login_histories')->where('user_id', $user->id)->delete();
            DB::table('activity_logs')->where('user_id', $user->id)->delete();
            if (Schema::hasTable('hub_reminder_dismissals')) {
                DB::table('hub_reminder_dismissals')->where('user_id', $user->id)->delete();
            }
            DB::table('api_tokens')->where('user_id', $user->id)->delete();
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
        });

        foreach ($qrFiles as $path) {
            Storage::disk('public')->delete($path);
        }
        $this->deleteUnusedBioFiles($bioFiles);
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

    /** @return list<string> */
    private function collectBioFiles(int $userId): array
    {
        if (! Schema::hasTable('bio_pages')) {
            return [];
        }
        $rawPaths = [];
        $pages = DB::table('bio_pages')->where('user_id', $userId)->get();
        $pageIds = [];
        foreach ($pages as $page) {
            $pageIds[] = $page->id;
            $rawPaths[] = $page->avatar_url ?? null;
            $rawPaths[] = $page->background_image ?? null;
            if (! empty($page->qr_settings)) {
                $qr = is_string($page->qr_settings) ? (json_decode($page->qr_settings, true) ?: []) : (array) $page->qr_settings;
                $rawPaths[] = $qr['image'] ?? null;
                $rawPaths[] = $qr['logo_url'] ?? null;
            }
        }
        if ($pageIds !== [] && Schema::hasTable('bio_links')) {
            foreach (DB::table('bio_links')->whereIn('bio_page_id', $pageIds)->get() as $link) {
                $rawPaths[] = $link->thumbnail_url ?? null;
                $rawPaths[] = $link->custom_icon ?? null;
                $rawPaths[] = $link->content ?? null;
            }
        }
        $out = [];
        foreach ($rawPaths as $raw) {
            $path = preg_replace('#^/?storage/#', '', trim((string) $raw));
            if (preg_match('#^(avatars|bio-images|bio-thumbnails|bio-icons|qr-logos)/[A-Za-z0-9._-]+$#', (string) $path)) {
                $out[] = $path;
            }
        }

        return array_values(array_unique($out));
    }

    /** @param list<string> $paths */
    private function deleteUnusedBioFiles(array $paths): void
    {
        foreach ($paths as $path) {
            $like = '%'.$path.'%';
            $inUse = false;
            if (Schema::hasTable('bio_pages')) {
                $inUse = DB::table('bio_pages')->where(function ($q) use ($like) {
                    $q->where('avatar_url', 'like', $like)
                        ->orWhere('qr_settings', 'like', $like)
                        ->orWhere('background_value', 'like', $like)
                        ->orWhere('background_image', 'like', $like);
                })->exists();
            }
            if (! $inUse && Schema::hasTable('bio_links')) {
                $inUse = DB::table('bio_links')->where(function ($q) use ($like) {
                    $q->where('thumbnail_url', 'like', $like)
                        ->orWhere('custom_icon', 'like', $like)
                        ->orWhere('content', 'like', $like);
                })->exists();
            }
            if (! $inUse) {
                Storage::disk('public')->delete($path);
            }
        }
    }

    /**
     * Tell configured sibling apps (LinkHop, BioHop) to purge their local files
     * and rows before the user row is deleted. An app that is down or refuses
     * does not block the deletion, but its purge is queued again with backoff
     * (the endpoint works by user id, so a repeat is safe).
     *
     * @param  array<string, list<string>>  $files
     */
    private function purgeInApps(int $userId, array $files): void
    {
        foreach (HopApps::configured() as $app) {
            if (! in_array($app->slug, ['linkhop', 'biohop'], true)) {
                continue;
            }
            if (PurgeAppAccount::send($app, $userId, $files)) {
                continue;
            }
            try {
                PurgeAppAccount::dispatch($app->slug, $userId, $files)->delay(now()->addMinute());
            } catch (\Throwable) {
                Log::error('App account purge could not be queued', ['app' => $app->slug]);
            }
        }
    }
}
