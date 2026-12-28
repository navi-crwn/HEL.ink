<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `api_tokens.service`: the slug of the app that made a key for itself (BioHop's key for LinkHop), null for a key a
 * person made. The keys BioHop made before this are marked by the ids in its own table, where that exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('api_tokens', 'service')) {
            Schema::table('api_tokens', fn (Blueprint $table) => $table->string('service', 32)->nullable());
        }
        if (Schema::hasTable('bio_linkhop_tokens')) {
            DB::table('api_tokens')->whereNull('service')
                ->whereIn('id', DB::table('bio_linkhop_tokens')->whereNotNull('api_token_id')->select('api_token_id'))
                ->update(['service' => 'biohop']);
        }
    }

    /** LinkHop and BioHop read this table too, so a rollback of the hub leaves the column. */
    public function down(): void {}
};
