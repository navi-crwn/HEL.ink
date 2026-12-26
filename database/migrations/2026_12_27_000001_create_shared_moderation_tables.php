<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The moderation tables LinkHop and BioHop share in the hub's database: ip_bans, domain_blacklist, abuse_reports and
 * abuse_flags. LinkHop used to be the only one that created them, so a hub with BioHop and no LinkHop answered /bio with
 * "no such table: ip_bans". The hub creates them now, in the shape LinkHop's migrations give them (abuse_reports with
 * `source`). Where they exist already (LinkHop installed first, production) nothing changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ip_bans')) {
            Schema::create('ip_bans', function (Blueprint $table) {
                $table->id();
                $table->string('ip_address', 45)->unique();
                $table->string('reason')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('domain_blacklist')) {
            Schema::create('domain_blacklist', function (Blueprint $table) {
                $table->id();
                $table->string('domain');
                $table->enum('match_type', ['exact', 'wildcard'])->default('exact');
                $table->string('category')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->index('domain');
                $table->index('category');
            });
        }
        if (! Schema::hasTable('abuse_reports')) {
            Schema::create('abuse_reports', function (Blueprint $table) {
                $table->id();
                $table->string('slug')->nullable();
                $table->text('url')->nullable();
                $table->string('email')->nullable();
                $table->text('reason');
                $table->string('ip_address', 45)->nullable();
                $table->string('status')->default('open');
                $table->timestamps();
                $table->string('source', 20)->default('linkhop')->index();
            });
        }
        if (! Schema::hasTable('abuse_flags')) {
            Schema::create('abuse_flags', function (Blueprint $table) {
                $table->id();
                $table->string('subject_type', 20); // link | bio_page | bio_link | user
                $table->unsignedBigInteger('subject_id');
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->unsignedInteger('score')->default(0);
                $table->json('signals')->nullable();
                $table->string('action', 20)->default('flagged'); // flagged | disabled | suspended | purged
                $table->string('status', 20)->default('open'); // open | confirmed | dismissed
                $table->string('summary', 255)->nullable();
                $table->timestamps();
                $table->index(['subject_type', 'subject_id']);
                $table->index(['status', 'created_at']);
            });
        }
    }

    /** Shared data of LinkHop and BioHop: never dropped by a rollback of the hub. */
    public function down(): void {}
};
