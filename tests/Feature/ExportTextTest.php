<?php

use App\Models\User;
use Hop\Ui\Locales;

/* PayHop has no export: every place that speaks of exporting or deleting has to say so. NoteHop's is in My notes. */

beforeEach(function () {
    foreach (['linkhop', 'biohop', 'pixelhop', 'notehop', 'filehop', 'payhop'] as $slug) {
        config()->set("hop.apps.$slug.enabled", true);
        config()->set("hop.apps.$slug.url", "https://$slug.example.com");
    }
    $this->user = User::factory()->create(['email_verified_at' => now()]);
});

test('the export tab and the delete section name the apps without an export', function () {
    $html = $this->withoutVite()->actingAs($this->user)->withSession(['2fa_verified' => true])->get(route('settings'))->assertOk()->getContent();

    expect(substr_count($html, 'There is no export yet for PayHop.'))->toBe(2)   // the section and the last step
        ->and(substr_count($html, 'No export yet'))->toBe(1)
        ->and(substr_count($html, 'Nothing to export'))->toBe(1)   // FileHop stores no files
        ->and($html)->toContain('https://notehop.example.com/dashboard')->toContain('unlock your vault and press Export')->toContain('PayHop has no export yet')
        ->not->toContain('NoteHop has no export');
});

test('an app that is not on this hub is not named', function () {
    config()->set('hop.apps.payhop.enabled', false);
    $this->withoutVite()->actingAs($this->user)->withSession(['2fa_verified' => true])->get(route('settings'))->assertOk()
        ->assertDontSee('There is no export yet for')->assertDontSee('PayHop has no export yet');
});

test('the last step of deleting an account opens on the screen, outside the glass card', function () {
    $html = $this->withoutVite()->actingAs($this->user)->withSession(['2fa_verified' => true])->get(route('settings'))->assertOk()->getContent();
    expect($html)->toMatch('#<template x-teleport="body">\s*<div x-show="showModal"#');
});

test('a wrong password in the last step is explained, and the account stays', function () {
    $this->withoutVite()->withUnencryptedCookie('hop_lang', 'de')->actingAs($this->user)->withSession(['2fa_verified' => true])->from(route('settings'))->followingRedirects()
        ->delete(route('profile.destroy'), ['password' => 'wrong'])->assertOk()
        ->assertSee('Dein Konto wurde nicht gelöscht.');
    expect($this->user->fresh())->not->toBeNull();
});

test('the JSON file says what is not in it', function () {
    $json = json_decode($this->actingAs($this->user)->withSession(['2fa_verified' => true])->post(route('settings.export.account'))->assertOk()->streamedContent(), true);
    expect(array_keys($json['not_included']))->toBe(['payhop'])
        ->and($json['app_exports']['notehop'])->toBe('https://notehop.example.com/dashboard')
        ->and(array_keys($json['app_exports']))->not->toContain('payhop');
});

test('no public page promises a complete archive', function () {
    foreach (['/privacy', '/faq', '/help', '/'] as $path) {
        $html = $this->withoutVite()->get($path)->assertOk()->getContent();
        expect($html)->not->toContain('complete JSON archive')->not->toContain('full JSON dump')->not->toContain('Export everything from Settings')
            ->not->toContain('download everything stored about your account');
    }
});

test('the missing exports are named in every language', function () {
    foreach (Locales::codes() as $code) {
        $catalog = json_decode(file_get_contents(base_path("lang/{$code}.json")), true);
        foreach (['notehop', 'payhop', 'filehop'] as $slug) {
            expect($catalog)->toHaveKey(config("hop.export_notes.$slug"));
        }
        expect($catalog)->toHaveKeys(['No export yet', 'There is no export yet for :apps. What you keep there is gone after this, so copy it yourself first.']);
    }
});
