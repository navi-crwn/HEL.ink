<?php

use App\Mail\WelcomeEmail;
use App\Models\User;

test('the welcome mail is in the language of the account and names the apps of this hub', function () {
    config()->set('hop.apps.payhop.enabled', false);
    $user = User::factory()->create(['locale' => 'de', 'name' => 'Rani']);

    $mail = new WelcomeEmail($user);
    $mail->assertSeeInHtml('Hallo Rani,')->assertSeeInHtml('LinkHop')->assertSeeInHtml('Zwei-Faktor')->assertDontSeeInHtml('PayHop')->assertDontSeeInHtml('Google');
    expect($mail->locale)->toBe('de');

    (new WelcomeEmail(User::factory()->create(['locale' => 'en']), true))->assertSeeInHtml('if you lose access to Google');
});
