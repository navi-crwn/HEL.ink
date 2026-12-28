<?php

namespace App\Mail;

use App\Models\EmailChange;
use App\Services\EmailChanges;
use App\Support\LocalDate;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sent to the address an account wants to move to. It may be a stranger's (a typo), so it says nothing about the
 * account: no name, no other address. The link does nothing for somebody who cannot sign in to that account.
 */
class ConfirmNewEmail extends Mailable
{
    use Queueable;

    public string $url;

    public string $until;

    public function __construct(EmailChange $change, string $locale)
    {
        $this->locale($locale);
        $this->url = EmailChanges::confirmUrl($change);
        $this->until = LocalDate::format($change->expires_at, $locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Confirm this address for your :app account', ['app' => config('app.name')]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.confirm-new-email');
    }
}
