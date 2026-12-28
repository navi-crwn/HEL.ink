<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - email_changes: a new e-mail address waits here until its link is opened; for a few days after that the row lets the
 *   old address take the account back.
 * - users.email_proven_at: set here for accounts that had a confirmed address, changed it under the old rules and are
 *   still waiting to confirm the new one. They keep that address and their two-factor (see User::provedAnAddress).
 * - username_history.held: false for a name that was used for a day or less, which is free for others at once.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('email_changes')) {
            Schema::create('email_changes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('old_email')->index();
                $table->string('new_email');
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('confirmed_at')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasColumn('username_history', 'held')) {
            Schema::table('username_history', function (Blueprint $table) {
                $table->boolean('held')->default(true);
            });
        }
        if (! Schema::hasColumn('users', 'email_proven_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('email_proven_at')->nullable();
            });
            // Only a confirmed address can open an app or make an API key, and the log names an address change.
            DB::table('users')->whereNull('email_verified_at')->where(fn ($q) => $q
                ->whereIn('id', DB::table('api_tokens')->select('user_id'))
                ->orWhereIn('id', DB::table('roles')->select('user_id'))
                ->orWhereIn('id', DB::table('activity_logs')->select('user_id')
                    ->where('model', 'Profile')->where('description', 'like', 'Updated profile:%email: %'))
                ->when(Schema::hasColumn('login_histories', 'kind'), fn ($q) => $q
                    ->orWhereIn('id', DB::table('login_histories')->select('user_id')->where('kind', 'sso'))))
                ->update(['email_proven_at' => now()]);
        }
    }

    /** Shared account tables: nothing is dropped by a rollback, and the older hub ignores what is new here. */
    public function down(): void {}
};
