<?php

use Hop\Safety\LinkSafety;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('a trailing dot in the host does not dodge the host lists', function () {
    $safety = app(LinkSafety::class);
    expect($safety->host('https://evil.example./x'))->toBe('evil.example');
    expect($safety->host('https://WWW.Evil.Example./'))->toBe('evil.example');
    expect($safety->host('https://evil.example/'))->toBe('evil.example');
});

test('a wildcard entry with characters that mean something in a pattern matches only itself', function () {
    Schema::dropIfExists('domain_blacklist');
    Schema::create('domain_blacklist', function ($table) {
        $table->string('domain');
        $table->string('match_type');
        $table->string('category')->nullable();
    });
    DB::table('domain_blacklist')->insert([
        ['domain' => '*.bad+site.example', 'match_type' => 'wildcard', 'category' => 'phishing'],
        ['domain' => 'x/(.example', 'match_type' => 'wildcard', 'category' => 'phishing'],
        ['domain' => '*.evil.example', 'match_type' => 'wildcard', 'category' => 'phishing'],
    ]);
    $safety = app(LinkSafety::class);
    $listed = fn (string $url) => (bool) $safety->blacklistCategory((string) $safety->host($url));

    expect($listed('https://login.evil.example/'))->toBeTrue();
    expect($listed('https://login.evil.example./'))->toBeTrue();
    expect($listed('https://login.badddsite.example/'))->toBeFalse();
    expect($listed('https://evilxexample.example/'))->toBeFalse();
});
