<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * users.password_set_at: when the person chose the password. Empty for a Google sign-up, which gets a random one nobody
 * knows. The hub read this from the activity log, which is emptied after 90 days.
 *
 * Present accounts: without a Google link there is no other way in, so they have one. With a Google link it is filled when
 * something here shows it: a password entry in the log, two-factor (it asks for the password), a sign-up by form, or a
 * sign-in with the password. What is missed fills in at the next right password (User::notePassword).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'password_set_at')) {
            return;
        }
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('password_set_at')->nullable();
        });
        DB::table('users')->whereNull('google_id')->update(['password_set_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)')]);

        DB::table('users')->whereNotNull('google_id')->select('id', 'created_at', 'two_factor_confirmed_at')->orderBy('id')->chunkById(500, function ($users) {
            $ids = $users->pluck('id');
            $newest = fn (string $model, string $like) => DB::table('activity_logs')->whereIn('user_id', $ids)->where('model', $model)
                ->where('description', 'like', $like)->groupBy('user_id')->selectRaw('user_id, MAX(created_at) AS at')->pluck('at', 'user_id');
            $chosen = $newest('Password', '%');
            // Google took over an unconfirmed sign-up: its password was replaced by a random one at that moment.
            $claimed = $newest('Account', 'Claimed through Google%');
            $form = Schema::hasTable('legal_acceptances')
                ? DB::table('legal_acceptances')->whereIn('user_id', $ids)->whereIn('source', ['web', 'app'])->groupBy('user_id')->selectRaw('user_id, MIN(accepted_at) AS at')->pluck('at', 'user_id')
                : collect();
            // Older rows come from before the split, when a Google sign-in was not marked as one.
            $signedIn = Schema::hasTable('login_histories') && Schema::hasColumn('login_histories', 'kind')
                ? DB::table('login_histories')->whereIn('user_id', $ids)->where('kind', 'login')->where('logged_in_at', '>=', '2026-11-09')
                    ->where(fn ($q) => $q->whereNull('provider')->orWhere('provider', '!=', 'google'))
                    ->groupBy('user_id')->selectRaw('user_id, MAX(logged_in_at) AS at')->pluck('at', 'user_id')
                : collect();
            foreach ($users as $user) {
                $since = $claimed[$user->id] ?? null;
                $seen = array_filter([$chosen[$user->id] ?? null, $user->two_factor_confirmed_at, $form[$user->id] ?? null, $signedIn[$user->id] ?? null],
                    fn ($at) => $at !== null && ($since === null || $at > $since));
                if ($seen !== []) {
                    DB::table('users')->where('id', $user->id)->update(['password_set_at' => reset($seen)]);
                }
            }
        });
    }

    /** Shared account table: nothing is dropped by a rollback, and the older hub ignores the column. */
    public function down(): void {}
};
