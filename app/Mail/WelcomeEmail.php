<?php

namespace App\Mail;

use App\Models\User;
use App\Support\HopApps;
use Hop\Ui\Locales;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Sent once to a new account, in its language: what the account opens and how to protect it. */
class WelcomeEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public User $user, public bool $isGoogleUser = false)
    {
        $this->locale(Locales::resolve($user->locale) ?? app()->getLocale());
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Your :app account is ready', ['app' => config('app.name')]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.welcome', with: ['apps' => collect(HopApps::all())->pluck('name')->implode(', ')]);
    }
}
