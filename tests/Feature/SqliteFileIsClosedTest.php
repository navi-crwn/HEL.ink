<?php

use Illuminate\Support\Facades\DB;

test('the update closes a SQLite file that every user of the computer can read, and leaves one that was opened on purpose', function (int $before, int $after) {
    $file = tempnam(sys_get_temp_dir(), 'hop');
    config(['database.connections.file' => ['driver' => 'sqlite', 'database' => $file, 'prefix' => '']]);
    $default = config('database.default');
    chmod($file, $before);
    try {
        DB::setDefaultConnection('file');
        (require database_path('migrations/2026_12_29_000001_close_sqlite_file.php'))->up();
    } finally {
        DB::setDefaultConnection($default);
        DB::purge('file');
        clearstatcache();
        $mode = fileperms($file) & 0777;
        unlink($file);
    }
    expect(decoct($mode))->toBe(decoct($after));
})->with([[0664, 0660], [0644, 0640], [0600, 0600], [0666, 0666]]);
