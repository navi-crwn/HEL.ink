<?php

namespace App\Http\Controllers;

use App\Support\Input;
use App\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * PUT /settings/timezone {timezone}: the zone the hub shows this person's times in. The person picks one in Settings;
 * a script on the signed-in pages sends the browser's (`detected`) while the account has none, and never replaces a choice.
 */
class TimeZoneController extends Controller
{
    public function update(Request $request): RedirectResponse|Response
    {
        $user = $request->user();
        $zone = LocalDate::knownZone(Input::text($request->input('timezone')));
        if ($request->boolean('detected')) {
            LocalDate::rememberZone($user, $zone);

            return response()->noContent();
        }
        if ($zone === null) {
            throw ValidationException::withMessages(['timezone' => __('Choose a time zone from the list.')]);
        }
        $user->forceFill(['timezone' => $zone])->save();

        return redirect()->to(route('settings').'#account')->with('status', __('Time zone saved.'));
    }
}
