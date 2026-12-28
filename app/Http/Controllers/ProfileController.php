<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\ActivityLog;
use App\Models\User;
use App\Rules\AccountPassword;
use App\Services\AccountSessions;
use App\Services\EmailChanges;
use App\Services\MailAllowance;
use App\Services\UserDeletion;
use App\Support\Avatar;
use App\Support\Input;
use App\Support\Username;
use App\Support\Wait;
use Hop\Auth\Http\Controllers\SsoController as HopSsoController;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;

use function Illuminate\Support\defer;

class ProfileController extends Controller
{
    public function __construct(private readonly UserDeletion $deletion) {}

    /** The old Breeze account page is gone: one account page, Settings → Account. Old links and bookmarks land there. */
    public function edit(Request $request): RedirectResponse
    {
        return redirect()->to(route('settings').'#account', 301);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $originalName = $user->name;
        $originalEmail = $user->email;
        $originalUsername = $user->username;
        $data = $request->validated();
        unset($data['current_password']);
        // The same comparison as the request's: capitals do not make a change. An unchanged address is left as stored.
        $newEmail = mb_strtolower((string) ($data['email'] ?? $originalEmail)) !== mb_strtolower((string) $originalEmail) ? $data['email'] : null;
        unset($data['email']);
        $username = $data['username'] ?? null;
        unset($data['username']);
        // A confirmed address stays until the new one is confirmed too. An address nobody confirmed (a typing mistake at
        // sign-up) has nothing to protect: it is replaced at once.
        $waits = $newEmail !== null && $user->hasVerifiedEmail();
        if ($newEmail !== null && ($wait = MailAllowance::toAddress($user, $newEmail)) !== null) {
            throw ValidationException::withMessages(['email' => __('We cannot send more emails for this address right now. Try again in :time.', ['time' => Wait::words($wait)])]);
        }
        DB::transaction(function () use ($user, $data, $username, $newEmail, $waits) {
            if ($username !== null && $username !== $user->username) {
                // One at a time per account: two forms sent together must not both use the last change.
                User::whereKey($user->id)->lockForUpdate()->first();
                if ($user->username !== null && ($why = Username::tooManyChanges($user))) {
                    throw ValidationException::withMessages(['username' => $why]);
                }
                $user->changeUsername($username);
            }
            $user->fill($data);
            if ($newEmail !== null && ! $waits) {
                $user->email = $newEmail;
                $user->google_id = null; // a Google link proved the old address, not this one
            }
            $user->save();
        });
        if ($waits) {
            EmailChanges::start($user, $newEmail);
        } elseif ($newEmail !== null) {
            AccountSessions::end($user, $request->session()->getId());
            defer(fn () => $user->notify(new VerifyEmail));
        }
        $changes = [];
        if ($originalName !== $user->name) {
            $changes[] = "name: {$originalName} → {$user->name}";
        }
        if ($waits) {
            $changes[] = "email: asked to change {$originalEmail} → {$newEmail}, not confirmed yet";
        } elseif ($newEmail !== null) {
            $changes[] = "email: {$originalEmail} → {$newEmail}";
        }
        if ($originalUsername !== $user->username) {
            $changes[] = "username: @{$originalUsername} → @{$user->username}";
        }
        if (! empty($changes)) {
            ActivityLog::log('updated', 'Profile', $user->id, 'Updated profile: '.implode(', ', $changes));
        }

        $rawBack = trim(Input::text($request->input('_back')));
        $safeBack = $rawBack !== '' ? HopSsoController::safePath($rawBack) : '';
        $back = ($safeBack !== '' && ($safeBack !== '/' || $rawBack === '/')) ? $safeBack : route('settings').'#account';

        return Redirect::to($back)->with('status', $newEmail === null ? 'profile-updated'
            : __('Profile saved. We sent a link to :email.', ['email' => $newEmail]));
    }

    /** GET /profile/username-check?u=: live availability for the settings form. */
    public function usernameCheck(Request $request): JsonResponse
    {
        $name = Username::normalize(Input::text($request->query('u')));
        $user = $request->user();
        $why = Username::problem($name, $user) ?? ($user->username !== null && $name !== $user->username ? Username::tooManyChanges($user) : null);

        return response()->json(['username' => $name, 'ok' => $why === null, 'message' => $why ?? ($user->username === null || $name === $user->username
            ? __(':username is available.', ['username' => '@'.$name])
            : __(':username is available. Saving uses one of your changes; left after that: :left.', ['username' => '@'.$name, 'left' => Username::changesLeft($user) - 1]))]);
    }

    /** POST /profile/avatar: a new profile photo (shared with every HOP app). */
    public function storeAvatar(Request $request): RedirectResponse
    {
        // A file over the server's upload limit never arrives: say it is too large, not that the upload failed.
        $tooLarge = __('That photo is too large. Use one up to :max.', ['max' => Avatar::maxLabel()]);
        $request->validate(
            ['avatar' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:'.Avatar::maxKb()]],
            ['avatar.uploaded' => $tooLarge, 'avatar.max' => $tooLarge],
        );
        $user = $request->user();
        try {
            $path = Avatar::store($user, $request->file('avatar'));
        } catch (\RuntimeException $e) {
            return back()->withErrors(['avatar' => $e->getMessage()]);
        }
        $user->forceFill(['avatar_path' => $path])->save();
        ActivityLog::log('updated', 'Profile', $user->id, 'Changed profile photo');

        return back()->with('status', 'profile-updated');
    }

    /** DELETE /profile/avatar: back to the Google picture or initials. */
    public function destroyAvatar(Request $request): RedirectResponse
    {
        $user = $request->user();
        Avatar::delete($user);
        $user->forceFill(['avatar_path' => null])->save();

        return back()->with('status', 'profile-updated');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        // Check if user is superadmin
        if ($user->isSuperAdmin()) {
            return back()->withErrors(['delete' => __('The superadmin account cannot be deleted.')]);
        }
        $wrong = __('The password is not correct. If you signed up with Google and never set a password, use "Forgot your password" first.');
        // Always require password for all users
        $request->validateWithBag('userDeletion', [
            'password' => ['bail', 'required', 'string', new AccountPassword($request->user(), $wrong)],
        ], array_fill_keys(['password.required', 'password.string'], $wrong));
        try {
            $this->deletion->delete($user);
        } catch (\Throwable $e) {
            report($e);

            // Still signed in, with the account as it was. The apps are asked first, so what they hold may be gone.
            return redirect()->to(route('settings').'#account')->withErrors(['delete' => __('Your account was not deleted, and you are still signed in. Some of what you made in the apps may be gone already. Try again, or write to :email.',
                ['email' => config('mail.addresses.support', 'support@hel.ink')])]);
        }
        // Not logout(): it saves a new remember token, which would write the deleted row back.
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('goodbye');
    }
}
