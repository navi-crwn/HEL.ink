<?php

use Illuminate\Support\Facades\Blade;

test('the danger dialog names the object, says the consequence and names its button after the action', function () {
    $html = Blade::render(<<<'BLADE'
        <x-hop::danger-dialog id="del-link" title="Delete the link spring?" consequence="Everyone who opens it will see Link not found."
            action="Delete link" url="/links/7" method="DELETE" :reasons="['spam' => 'Spam', 'mine' => 'I made it by mistake']" />
        BLADE);

    expect($html)->toContain('<dialog id="del-link"')
        ->toContain('Delete the link spring?')
        ->toContain('Everyone who opens it will see Link not found.')
        ->toContain('<button type="submit" class="hop-danger-go">Delete link</button>')
        ->toContain('data-hop-dialog="del-link"')
        ->toContain('name="_method" value="DELETE"')
        ->toContain('value="spam"')->toContain('I made it by mistake')
        ->toContain('data-hop-dialog-close autofocus')
        ->not->toContain('>OK<');
});

test('the Save button is muted with a reason until there is something to save', function () {
    $clean = Blade::render('<form><x-hop::save-button /></form>');
    expect($clean)->toContain('data-state="clean"')->toContain('No changes to save yet');

    $dirty = Blade::render('<form><x-hop::save-button :dirty="true" /></form>');
    expect($dirty)->toContain('data-state="dirty"');

    $blocked = Blade::render('<form><x-hop::save-button disabled-reason="Fill in the name first" /></form>');
    expect($blocked)->toContain('data-state="blocked"')->toContain('aria-disabled="true"')->toContain('Fill in the name first');
});
