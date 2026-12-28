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
 * Sent to the address an account has, when somebody asks to change it, and again when the change is done: if it was not
 * the owner, the old inbox is where they find out. Short, in the account's language, with the new address masked and a
 * link that stops the change or takes it back. The link signs nobody in.
 */
class EmailChangedNotice extends Mailable
{
    use Queueable;

    public string $maskedEmail;

    public string $name;

    public string $url;

    /** Already changed; false: only asked for. */
    public bool $done;

    public ?string $until;

    public function __construct(EmailChange $change, string $locale)
    {
        $this->locale($locale);
        $this->name = (string) $change->user->name;
        $this->maskedEmail = self::mask($change->new_email);
        $this->url = EmailChanges::undoUrl($change);
        $this->done = $change->confirmed_at !== null;
        $this->until = $this->done ? LocalDate::format($change->undoUntil(), $locale) : null;
    }

    /** "jane@example.com" becomes "j•••@e•••.com": the first letter of each part and the last label of the domain. */
    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $labels = explode('.', $domain);
        $tld = count($labels) > 1 ? '.'.end($labels) : '';

        return mb_substr($local, 0, 1).'•••@'.mb_substr($domain, 0, 1).'•••'.$tld;
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->done
            ? __('The email address of your :app account was changed', ['app' => config('app.name')])
            : __('Somebody asked to change the email address of your :app account', ['app' => config('app.name')]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.email-changed');
    }
}
