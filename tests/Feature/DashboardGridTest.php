<?php

use App\Support\FamilyStory;

/*
 * hop-bento.css has 60 columns from 1100 px up, so its 59 gaps set a minimum width for the column a grid stands in.
 */
function bentoGap(string $rule): int
{
    expect(preg_match($rule, file_get_contents(resource_path('css/app.css')), $m))->toBe(1);

    return (int) $m[1];
}

test('the shared grid still has 60 columns and a gap of 14 px', function () {
    expect(file_get_contents(public_path('hop-assets/v9/hop-bento.css')))
        ->toContain('.hop-bento { grid-template-columns: repeat(60, minmax(0, 1fr)); }')->toContain('--hb-gap: 14px;');
});

/*
 * Beside the sidebar (272 px) and the page padding, a 1100 px window leaves 788 px, and 773 px with a classic scroll bar;
 * a 1280 px window leaves 953 px.
 */
test('the dashboard boxes fit beside the sidebar from 1100 px up', function () {
    expect(59 * bentoGap('/^\.dash-grid \{[^}]*\bgap: (\d+)px; \}/m'))->toBeLessThanOrEqual(953)
        ->and(59 * bentoGap('/@media \(min-width: 1100px\) and \(max-width: 1279px\) \{ \.dash-grid \{ column-gap: (\d+)px; \} \}/'))->toBeLessThanOrEqual(773);
});

/* The public pages: a column of max-w-3xl, 4xl or 5xl with 24 px of padding on each side, from 1100 px up always at full width. */
test('the boxes of a public page fit in its column', function (string $page) {
    wholeFamilyInstalled();
    $dom = new DOMDocument;
    // The pages of the apps have a route only when the public and the hub host differ, so their view is rendered here.
    @$dom->loadHTML(str_starts_with($page, '/') ? $this->get($page)->assertOk()->getContent()
        : view('marketing.app', ['app' => FamilyStory::find($page), 'slug' => $page, 'status' => null])->render());
    $has = fn (DOMElement $el, string $class) => in_array($class, preg_split('/\s+/', $el->getAttribute('class')), true);
    $grids = array_filter(iterator_to_array($dom->getElementsByTagName('div')), fn ($el) => $has($el, 'hop-bento'));
    expect($grids)->not->toBeEmpty();
    foreach ($grids as $grid) {
        $need = 59 * ($has($grid, 'bento-narrow') ? bentoGap('/^\.hop-bento\.bento-narrow \{ column-gap: (\d+)px; \}/m') : 14);
        $column = null;
        for ($el = $grid->parentNode; $el instanceof DOMElement && ! $column; $el = $el->parentNode) {
            $column = collect(['max-w-3xl' => 768, 'max-w-4xl' => 896, 'max-w-5xl' => 1024])->first(fn ($px, $class) => $has($el, $class));
        }
        expect($column)->not->toBeNull()->and($need)->toBeLessThanOrEqual($column - 48);
    }
})->with(['/plans', '/help', '/about', '/contact', '/products', ...FamilyStory::APPS]);
