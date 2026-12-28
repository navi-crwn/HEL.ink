<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Rules\AccountPassword;
use App\Services\AccountSessions;
use App\Services\ApiKeys;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Create password for Google OAuth users who don't have one yet
     */
    public function create(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user->google_id || ! empty($user->password)) {
            return back()->withErrors(['password' => __('A password can only be set here for an account that signed up with Google and has none yet.')]);
        }
        $validated = $request->validateWithBag('updatePassword', [
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);
        $user->update([
            'password' => Hash::make($validated['password']),
        ]);
        ActivityLog::log('created', 'Password', $user->id, 'Created password');

        return back()->with('status', 'password-created');
    }

    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['bail', 'required', 'string', new AccountPassword($request->user())],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);
        // Check if new password is same as current password
        if (Hash::check($validated['password'], $request->user()->password)) {
            return back()->withErrors([
                'password' => __('Choose a password that is different from your current one.'),
            ], 'updatePassword');
        }
        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);
        ActivityLog::log('updated', 'Password', $request->user()->id, 'Changed password');
        // Whoever knew the old password is out: every other session and remember-me cookie ends, and the apps follow.
        AccountSessions::end($request->user(), $request->session()->getId());
        // API keys are not sessions: they keep working unless the person says otherwise.
        $keys = $request->boolean('end_api_keys') ? ApiKeys::revokeAll($request->user()) : 0;
        if ($keys > 0) {
            ActivityLog::log('deleted', 'ApiToken', $request->user()->id, 'Ended all API keys with the password change: '.$keys);
        }

        return back()->with('status', $keys > 0 ? __('Password changed. All your API keys were ended.') : 'password-updated');
    }
}
