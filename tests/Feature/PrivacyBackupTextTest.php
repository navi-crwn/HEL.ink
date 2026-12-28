<?php

use Hop\Ui\Locales;

/*
 * What the privacy page says about backup copies has to be what happens: daily copies 14 days (hub, scripts/backup.sh)
 * to 23 (LinkHop's copy of the shared database: 7 days of all copies, then 16 of one a day), thinned copies up to about
 * two and a half years, about one year for copies kept in another place (14 daily, 8 weekly and 12 monthly ones), and no
 * end date yet for copies made before an update.
 */

$start = 'Backup copies are not edited, so deleted data stays in them';

test('the privacy page gives the real backup periods and no single 14 days promise', function () {
    $html = $this->get('/privacy')->assertOk()->getContent();

    expect($html)->toContain('after 14 to 23 days')->toContain('two and a half years')->toContain('deleted after about a year')->toContain('no fixed end date yet')
        ->not->toContain('deleted automatically after 14 days')->not->toContain('six months')
        ->not->toContain('Deleting it immediately');
});

test('the backup sentence is translated in all nine languages', function () use ($start) {
    foreach (Locales::codes() as $code) {
        $catalog = json_decode(file_get_contents(base_path("lang/{$code}.json")), true);
        $entries = array_filter($catalog, fn ($k) => str_starts_with($k, $start), ARRAY_FILTER_USE_KEY);
        expect($entries)->toHaveCount(1);
        $text = reset($entries);
        expect($text)->toContain('14')->toContain('23');
        if ($code !== 'en') {
            expect($text)->not->toContain($start);
        }
    }
});

test('the 14 days on the privacy page match the backup script default', function () {
    expect(file_get_contents(base_path('scripts/backup.sh')))->toContain('HOP_BACKUP_KEEP_DAYS:-14');
});
