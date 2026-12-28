<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Older installs made the SQLite file readable for every user of the computer, and it holds everybody's e-mail address.
 * update.sh closes it too, but the update that brings this version is still run by the update.sh of the version before.
 * A file that others may also write to was opened on purpose (a web server under another name) and stays as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }
        $file = (string) DB::getDatabaseName();
        foreach ([$file, $file.'-wal', $file.'-shm'] as $path) {
            if (is_file($path) && ! (fileperms($path) & 0002)) {
                @chmod($path, fileperms($path) & 0770);
            }
        }
    }

    public function down(): void {}
};
