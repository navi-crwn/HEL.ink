<?php

use App\Models\User;
use Hop\Ui\Locales;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Mail;

/*
 * The two mails the framework sends for an account, "reset your password" and "confirm this address", follow the
 * language of the account, or of the page that asked for them. Everything around the text does too: greeting, footer
 * and the line under the button.
 */

/** @return array{subject: string, html: string, text: string} the last mail that was sent */
function lastMail(): array
{
    $mail = Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage();

    return ['subject' => (string) $mail->getSubject(), 'html' => html_entity_decode((string) $mail->getHtmlBody(), ENT_QUOTES), 'text' => (string) $mail->getTextBody()];
}

test('the password mail is in the language of the page that asked for it', function (string $code) {
    $user = User::factory()->create(['name' => 'Rani', 'locale' => null]);

    $this->post('/forgot-password?lang='.$code, ['email' => $user->email])->assertSessionHasNoErrors();

    $mail = lastMail();
    expect($mail['subject'])->toBe(__('Reset your HOP ID password', [], $code));
    foreach (['Hello :name,', 'Choose a new password', 'If the button does not work, open this address in your browser:',
        'If you did not ask for this, you can ignore this email: your password stays as it is.'] as $key) {
        expect($mail['html'])->toContain(__($key, ['name' => 'Rani'], $code));
    }
    expect($mail['html'])->toContain('lang="'.$code.'"');
    if ($code !== 'en') {
        expect($mail['text'])->not->toMatch('/\b(the|your|someone|works|regards|rights reserved)\b/i');
    }
})->with(fn () => Locales::codes());

test('the language of the account wins over the language of the page', function () {
    $user = User::factory()->create(['locale' => 'de']);

    $this->post('/forgot-password?lang=fr', ['email' => $user->email]);
    expect(lastMail()['subject'])->toBe(__('Reset your HOP ID password', [], 'de'));
});

test('the mail that confirms an address is translated and never shows a name somebody typed', function (string $code) {
    $user = User::factory()->unverified()->create(['name' => 'Win a prize at evil.example', 'locale' => $code]);

    $user->notify(new VerifyEmail);
    $mail = lastMail();
    expect($mail['subject'])->toBe(__('Confirm this address for your :app account', ['app' => config('app.name')], $code))
        ->and($mail['html'])->toContain(__('Confirm this address', [], $code))->toContain('/verify-email/'.$user->id.'/')
        ->and($mail['html'].$mail['text'])->not->toContain('evil.example');

    $user->notify(new ResetPassword('token'));
    expect(lastMail()['html'].lastMail()['text'])->not->toContain('evil.example');
})->with(fn () => Locales::codes());
