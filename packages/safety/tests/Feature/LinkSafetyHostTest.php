<?php

use Hop\Safety\LinkSafety;

test('a trailing dot in the host does not dodge the host lists', function () {
    $safety = app(LinkSafety::class);
    expect($safety->host('https://evil.example./x'))->toBe('evil.example');
    expect($safety->host('https://WWW.Evil.Example./'))->toBe('evil.example');
    expect($safety->host('https://evil.example/'))->toBe('evil.example');
});
