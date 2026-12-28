<?php

namespace App\Http\Controllers;

use App\Models\EmailChange;
use App\Services\EmailChanges;
use App\Services\MailAllowance;
use App\Support\Wait;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The two links of an e-mail address change (see EmailChanges) and the buttons beside a change that waits in Settings. */
class EmailChangeController extends Controller
{
    /**
     * GET /email-change/{change}/confirm: the link in the mail to the new address. Only for somebody signed in to the
     * account: a stranger whose address was typed by mistake gets no further than the sign-in page.
     */
    public function confirm(Request $request, string $change): RedirectResponse
    {
        $row = $this->find($request, $change);
        if ($row && $row->user_id !== $request->user()->id) {
            return $this->settings()->withErrors(['email' => __('That link belongs to another account. Sign in to that account and open the link again.')]);
        }
        if ($row?->isUndoable()) {
            return $this->settings()->with('status', __('Your email address is :email.', ['email' => $row->new_email])); // opened twice
        }
        if (! $row?->isWaiting()) {
            return $this->settings()->withErrors(['email' => __('That link no longer works. Change your email address again to get a new one.')]);
        }
        if (! EmailChanges::confirm($row, $request->session()->getId())) {
            return $this->settings()->withErrors(['email' => __('Another account uses that address now, so yours stays as it is.')]);
        }

        return $this->settings()->with('status', __('Your email address is :email.', ['email' => $row->new_email]));
    }

    /** POST /email-change/resend: the confirmation link once more. */
    public function resend(Request $request): RedirectResponse
    {
        $row = EmailChange::waitingFor($request->user());
        if (! $row) {
            return $this->settings()->withErrors(['email' => __('That link no longer works. Change your email address again to get a new one.')]);
        }
        if (($wait = MailAllowance::toAddress($request->user(), $row->new_email)) !== null) {
            return $this->settings()->withErrors(['email' => __('We cannot send more emails for this address right now. Try again in :time.', ['time' => Wait::words($wait)])]);
        }
        EmailChanges::sendAgain($row);

        return $this->settings()->with('status', __('We sent a link to :email.', ['email' => $row->new_email]));
    }

    /** DELETE /email-change: keep the present address after all. */
    public function drop(Request $request): RedirectResponse
    {
        EmailChanges::drop($request->user());

        return $this->settings()->with('status', __('Your email address stays :email.', ['email' => $request->user()->email]));
    }

    /**
     * GET /email-change/{change}/undo: the link in the mail to the old address. No sign-in, and only a page with a
     * button: mail filters open links by themselves, and that must not stop anybody's change.
     */
    public function showUndo(Request $request, string $change): Response
    {
        $row = $this->find($request, $change);
        $open = $row && ($row->isWaiting() || $row->isUndoable());

        return response()->view('auth.email-change-undo', ['state' => $open ? 'ask' : 'gone', 'email' => $open ? $row->old_email : null, 'changed' => $open && $row->confirmed_at !== null], $open ? 200 : 410);
    }

    /** POST to the same signed address. */
    public function undo(Request $request, string $change): Response
    {
        $row = $this->find($request, $change);
        if (! $row || ! ($row->isWaiting() || $row->isUndoable())) {
            return response()->view('auth.email-change-undo', ['state' => 'gone', 'email' => null, 'changed' => false], 410);
        }
        $done = EmailChanges::undo($row);

        return response()->view('auth.email-change-undo', ['state' => $done ? 'done' : 'taken', 'email' => $row->old_email, 'changed' => $row->confirmed_at !== null], $done ? 200 : 409);
    }

    private function find(Request $request, string $id): ?EmailChange
    {
        if (! $request->hasValidSignature()) {
            return null;
        }
        $row = EmailChange::with('user')->find((int) $id);

        return $row && hash_equals(EmailChanges::hash($row), (string) $request->query('hash')) ? $row : null;
    }

    private function settings(): RedirectResponse
    {
        return redirect()->to(route('settings').'#account');
    }
}
