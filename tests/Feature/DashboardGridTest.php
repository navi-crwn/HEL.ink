<?php

/*
 * hop-bento.css has 60 columns from 1100 px up, so its 59 gaps set a minimum width. Beside the sidebar (272 px) and the page
 * padding, a 1100 px window leaves 788 px, and 773 px with a classic scroll bar; a 1280 px window leaves 953 px.
 */
test('the dashboard boxes fit beside the sidebar from 1100 px up', function () {
    $css = file_get_contents(resource_path('css/app.css'));
    expect(file_get_contents(public_path('hop-assets/v9/hop-bento.css')))->toContain('.hop-bento { grid-template-columns: repeat(60, minmax(0, 1fr)); }');

    expect(preg_match('/^\.dash-grid \{[^}]*\bgap: (\d+)px; \}/m', $css, $wide))->toBe(1)
        ->and(preg_match('/@media \(min-width: 1100px\) and \(max-width: 1279px\) \{ \.dash-grid \{ column-gap: (\d+)px; \} \}/', $css, $narrow))->toBe(1)
        ->and(59 * (int) $wide[1])->toBeLessThanOrEqual(953)
        ->and(59 * (int) $narrow[1])->toBeLessThanOrEqual(773);
});
