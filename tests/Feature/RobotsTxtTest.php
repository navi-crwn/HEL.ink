<?php

test('robots.txt names the sitemap of this hub, not that of hel.ink', function () {
    config()->set('hop.public_url', 'https://hop.example.org');
    $response = $this->get('/robots.txt')->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('text/plain; charset=UTF-8')
        ->and($response->getContent())->toContain('User-agent: *')->toEndWith("\n\nSitemap: https://hop.example.org/sitemap.xml\n")->not->toContain('hel.ink/');
    $this->get('/sitemap.xml')->assertOk();
});

test('no file in public hides the robots.txt route', function () {
    expect(file_exists(public_path('robots.txt')))->toBeFalse();
});

test('bio pages stay crawlable on hel.ink but their click links are not', function () {
    $robots = $this->get('/robots.txt')->assertOk()->getContent();
    expect($robots)->toContain("Allow: /b/\n")->and($robots)->toContain("Disallow: /b/click/\n");
    // Google follows the longest matching rule, so /b/click/ (11 characters) beats /b/ (3).
    expect(strlen('/b/click/'))->toBeGreaterThan(strlen('/b/'));
});
