<?php

use App\Models\User;

/*
 * The green notice at the top of Settings and the admin pages shows a sentence in the reader's
 * language, never the internal code a controller flashed (profile-updated, password-updated).
 */
test('saving the profile shows a sentence, not the status code', function () {
    $user = User::factory()->create(['username' => 'flashtester']);
    $this->withoutVite()->actingAs($user)->withSession(['2fa_verified' => true, 'status' => 'profile-updated'])
        ->get('/settings')->assertOk()->assertSee('Profile saved.')->assertDontSee('profile-updated');
});

test('the notice follows the language', function () {
    $user = User::factory()->create();
    $this->withoutVite()->actingAs($user)->withSession(['2fa_verified' => true, 'status' => 'password-updated'])
        ->get('/settings?lang=id')->assertOk()->assertSee('Kata sandi diganti.')->assertDontSee('password-updated');
});

test('admin notices are translated', function () {
    $admin = User::factory()->admin()->create();
    $this->withoutVite()->actingAs($admin)->withSession(['2fa_verified' => true, 'status' => __('Announcement saved.')])
        ->get('/admin/announcements?lang=de')->assertOk()->assertSee('Ankündigung gespeichert.');
});
