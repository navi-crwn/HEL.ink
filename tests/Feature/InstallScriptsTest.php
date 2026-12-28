<?php

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\URL;

function installScripts(): array
{
    return ['install.sh', 'update.sh', 'uninstall.sh', 'install-family.sh'];
}

test('install.sh run again keeps the address, the port, the database, the mail server and the keys', function () {
    $run = Process::timeout(110)->env(['PHP_BIN' => PHP_BINARY])->run(['bash', base_path('tests/test_install_again.sh')]);
    expect($run->output())->not->toContain('FAIL')->and($run->successful())->toBeTrue($run->output().$run->errorOutput());
});

test('update.sh prints commands that restore the database, and uninstall.sh --purge leaves only the program', function () {
    $run = Process::timeout(110)->env(['PHP_BIN' => PHP_BINARY])->run(['bash', base_path('tests/test_backup_and_purge.sh')]);
    expect($run->output())->not->toContain('FAIL')->and($run->successful())->toBeTrue($run->output().$run->errorOutput());
});

test('a value written to .env by any of the scripts comes back the same, in the script and in the app', function (string $script) {
    $values = ['plain', 'two words', 'da$h', 'q"uote', 'back\\slash', 'end\\', '${HOME}', "it's", "'single'", "'open", '#hash', 'a=b', '"quoted"', '\\n', '\\\\two', 'back`tick`', 'é ü ß', "'p\$a\"s\\s #1"];
    $functions = '';
    foreach (['set_env', 'get_env'] as $name) {
        expect(preg_match('/^'.$name.'\(\) \{.*?^\}/ms', file_get_contents(base_path($script)), $m))->toBe(1);
        $functions .= $m[0]."\n";
    }
    $dir = sys_get_temp_dir().'/hop-env-'.bin2hex(random_bytes(6));
    mkdir($dir);
    try {
        foreach ($values as $value) {
            file_put_contents($dir.'/.env', "A=1\nDB_PASSWORD=old\nB=2\n");
            $run = Process::env(['V' => $value])->run(['bash', '-c', $functions.'set_env "$0" DB_PASSWORD "$V"; get_env "$0" DB_PASSWORD', $dir.'/.env']);
            expect($run->output())->toBe($value."\n", $script)
                ->and(Dotenv\Dotenv::createArrayBacked($dir)->load())->toBe(['A' => '1', 'DB_PASSWORD' => $value, 'B' => '2']);
        }
    } finally {
        @unlink($dir.'/.env');
        rmdir($dir);
    }
})->with(installScripts());

test('a sentence about a setting behind a # is not taken for the setting', function (string $script) {
    preg_match('/^set_env\(\) \{.*?^\}/ms', file_get_contents(base_path($script)), $m);
    $file = tempnam(sys_get_temp_dir(), 'hop-env-');
    file_put_contents($file, "# MODE=off goes without it.\nMODE=on\n#OTHER=\n# \tSPACED=\n");
    // An old mawk does not know [[:space:]] and finds nothing with it.
    Process::run(['bash', '-c', 'awk() { case "$P" in *"[:"*) cat "${@: -1}" ;; *) command awk "$@" ;; esac; }
'.$m[0].'
set_env "$0" MODE off; set_env "$0" OTHER yes; set_env "$0" SPACED 2; set_env "$0" NEW 1', $file])->throw();
    expect(file_get_contents($file))->toBe("# MODE=off goes without it.\nMODE=off\nOTHER=yes\nSPACED=2\nNEW=1\n");
    unlink($file);
})->with(installScripts());

test('a settings file that is not there reads as empty and does not end the script', function (string $script) {
    preg_match('/^get_env\(\) \{.*?^\}/ms', file_get_contents(base_path($script)), $m);
    $run = Process::run(['bash', '-euo', 'pipefail', '-c', $m[0].'
X="$(get_env /nowhere/.env KEY)"; echo "[$X]"']);
    expect($run->output())->toBe("[]\n");
})->with(installScripts());

test('the installer asks for every PHP extension that composer.lock needs, and names its package', function () {
    $needed = [];
    foreach (json_decode(file_get_contents(base_path('composer.lock')), true)['packages'] as $package) {
        foreach (array_keys($package['require'] ?? []) as $name) {
            if (str_starts_with($name, 'ext-')) {
                $needed[] = substr($name, 4);
            }
        }
    }
    foreach (array_keys(json_decode(file_get_contents(base_path('composer.json')), true)['require']) as $name) {
        if (str_starts_with($name, 'ext-')) {
            $needed[] = substr($name, 4);
        }
    }
    $script = file_get_contents(base_path('install.sh'));
    expect(preg_match('/for e in ([a-z_ ]+); do/', $script, $m))->toBe(1);
    // always in PHP itself; it cannot be built without them
    $builtIn = ['filter', 'hash', 'json', 'libxml', 'pcre', 'session', 'date', 'reflection', 'spl', 'standard'];
    expect(array_values(array_diff(array_unique($needed), $builtIn, explode(' ', $m[1]))))->toBe([]);

    // Debian and Ubuntu ship these apart from php-cli; the rest is in php-common.
    $packages = ['mbstring' => 'php-mbstring', 'dom' => 'php-xml', 'curl' => 'php-curl', 'gd' => 'php-gd', 'intl' => 'php-intl'];
    foreach ($packages as $extension => $package) {
        expect($m[1])->toContain($extension)->and(substr_count($script, $package))->toBeGreaterThanOrEqual(2, $package);
    }
});

test('a hub in production on a plain http address keeps its links and files on http', function () {
    config(['app.env' => 'production', 'app.url' => 'http://192.168.1.20:8000']);
    $scheme = function () {
        URL::forceScheme(null);
        (new AppServiceProvider(app()))->boot();

        return parse_url(url('/login'), PHP_URL_SCHEME);
    };
    expect($scheme())->toBe('http');
    config(['app.url' => 'https://hub.example.test']);
    expect($scheme())->toBe('https');
    URL::forceScheme(null);
});
