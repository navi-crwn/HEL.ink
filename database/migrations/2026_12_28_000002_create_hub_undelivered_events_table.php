<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deletions, suspensions and revoked keys that an app has not accepted yet. The row is written in the transaction that
 * makes the change and goes when the app accepts it or is deleted from the hub, so a change and its message are saved
 * together or not at all (UndeliveredEvent). The name says "hub" because the database is shared with LinkHop and BioHop.
 * There is no foreign key to users: the account is usually gone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hub_undelivered_events')) {
            return;
        }
        Schema::create('hub_undelivered_events', function (Blueprint $table) {
            $table->id();
            $table->string('app_slug', 64);
            $table->string('type', 64);
            $table->string('event_id', 64);
            $table->string('at', 40)->default('');
            $table->longText('data');
            $table->unsignedInteger('tries')->default(0);
            $table->timestamp('last_tried_at')->nullable();
            // Until then the queue is still trying: nobody is warned and hop:events-retry leaves the row alone.
            $table->timestamp('quiet_until')->nullable()->index();
            $table->timestamps();
            $table->unique(['app_slug', 'type', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hub_undelivered_events');
    }
};
