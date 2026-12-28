<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deletions, suspensions and revoked keys an app did not accept after the quick tries: kept here and sent again every
 * day (hop:events-retry) until the app accepts them or is deleted from the hub. The name says "hub" because the database
 * is shared with LinkHop and BioHop. There is no foreign key to users: the account is usually gone.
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
            $table->timestamps();
            $table->unique(['app_slug', 'type', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hub_undelivered_events');
    }
};
