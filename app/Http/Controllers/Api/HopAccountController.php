<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HopApp;
use App\Models\HopAudit;
use App\Models\User;
use App\Services\Suspension;
use App\Support\Input;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What an app itself (no admin behind it) may do to an account. Signed with the app's own secret. */
class HopAccountController extends Controller
{
    /**
     * POST /api/hop/accounts/suspend {sub, reason, source}: an app's abuse scan found an account that has to stop. Does
     * what an admin's suspend does, so every app hears of it, and can be sent again. Only for the apps in
     * hop.suspend_apps. An account that holds a role is never suspended this way: a person has to decide.
     */
    public function suspend(Request $request): JsonResponse
    {
        /** @var HopApp $app */
        $app = $request->attributes->get('hop_app');
        if (! in_array($app->slug, (array) config('hop.suspend_apps'), true)) {
            return $this->fail('forbidden', 'This app may not suspend accounts.', 403);
        }
        $sub = $request->json('sub');
        $sub = is_int($sub) ? (string) $sub : Input::text($sub);
        $reason = trim(Input::text($request->json('reason')));
        if (preg_match('/^[1-9]\d{0,17}$/', $sub) !== 1 || $reason === '') {
            return $this->fail('bad_params', 'sub (the account id) and reason are required.', 422);
        }
        $user = User::find((int) $sub);
        if (! $user) {
            return $this->fail('unknown_account', 'No such account.', 404);
        }
        if (Suspension::protects($user)) {
            return $this->fail('protected_account', 'This account holds a role. Only the owner can suspend it.', 409);
        }
        $changed = ! $user->isSuspended();
        $ended = Suspension::suspend($user);
        // Not once more for a repeat; but an app that could not reach us writes the status itself and calls later, and
        // that suspension has to be in the log too.
        $last = HopAudit::where('target_type', 'user')->where('target_id', (string) $user->id)->whereIn('action', ['suspend', 'activate'])->latest('id')->value('action');
        if ($changed || $last !== 'suspend') {
            HopAudit::create(['actor' => 'system', 'app_slug' => $app->slug, 'action' => 'suspend', 'target_type' => 'user', 'target_id' => (string) $user->id,
                'reason' => mb_substr($reason, 0, 500), 'params' => ['source' => mb_substr(Input::text($request->json('source')) ?: $app->slug, 0, 64)] + $ended]);
        }

        return response()->json(['ok' => true, 'data' => ['sub' => (string) $user->id, 'status' => $user->status, 'changed' => $changed]]);
    }

    private function fail(string $error, string $message, int $status): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => $error, 'message' => $message], $status);
    }
}
