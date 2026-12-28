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
        $asked = $this->asked($request);
        if ($asked instanceof JsonResponse) {
            return $asked;
        }
        [$app, $user, $reason] = $asked;
        if (Suspension::protects($user)) {
            return $this->fail('protected_account', 'This account holds a role. Only the owner can suspend it.', 409);
        }
        $changed = ! $user->isSuspended();
        $ended = Suspension::suspend($user);
        // Not once more for a repeat; but an app that could not reach us writes the status itself and calls later, and
        // that suspension has to be in the log too.
        if ($changed || $this->last($user, ['suspend', 'activate'])?->action !== 'suspend') {
            $this->audit($request, $app, $user, 'suspend', 'system', $reason, $ended);
        }

        return $this->done($user, $changed);
    }

    /**
     * POST /api/hop/accounts/activate {sub, reason, source}, X-HOP-Actor: the admin who pressed Restore on a finding in the
     * app. Lifts what a scan did, for every app; can be sent again. A suspension that an admin decided, or whose origin is
     * not known, stays: only an admin lifts that one, here or in Imperium.
     */
    public function activate(Request $request): JsonResponse
    {
        $asked = $this->asked($request);
        if ($asked instanceof JsonResponse) {
            return $asked;
        }
        [$app, $user, $reason] = $asked;
        $changed = $user->isSuspended();
        $decided = $this->last($user, ['suspend', 'activate'])?->action === 'suspend';
        // Asked of the log, and not only of the status: an app on the hub's own database can change the status by itself.
        if (($changed || $decided) && $this->last($user, ['suspend'])?->actor !== 'system') {
            return $this->fail('suspended_by_admin', 'An admin suspended this account. Only an admin can lift that, at the hub or in Imperium.', 409);
        }
        Suspension::activate($user);
        if ($changed || $decided) {
            $actor = mb_substr(mb_scrub((string) $request->header('X-HOP-Actor', 'system'), 'UTF-8'), 0, 64);
            $this->audit($request, $app, $user, 'activate', $actor !== '' ? $actor : 'system', $reason);
        }

        return $this->done($user, $changed);
    }

    /**
     * What both calls need: an app that may do this, an account and a reason.
     *
     * @return array{0: HopApp, 1: User, 2: string}|JsonResponse
     */
    private function asked(Request $request): array|JsonResponse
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

        return $user ? [$app, $user, $reason] : $this->fail('unknown_account', 'No such account.', 404);
    }

    /** @param  list<string>  $actions */
    private function last(User $user, array $actions): ?HopAudit
    {
        return HopAudit::where('target_type', 'user')->where('target_id', (string) $user->id)->whereIn('action', $actions)->latest('id')->first();
    }

    /** @param  array<string, int>  $more */
    private function audit(Request $request, HopApp $app, User $user, string $action, string $actor, string $reason, array $more = []): void
    {
        HopAudit::create(['actor' => $actor, 'app_slug' => $app->slug, 'action' => $action, 'target_type' => 'user', 'target_id' => (string) $user->id,
            'reason' => mb_substr($reason, 0, 500), 'params' => ['source' => mb_substr(Input::text($request->json('source')) ?: $app->slug, 0, 64)] + $more]);
    }

    private function done(User $user, bool $changed): JsonResponse
    {
        return response()->json(['ok' => true, 'data' => ['sub' => (string) $user->id, 'status' => $user->status, 'changed' => $changed]]);
    }

    private function fail(string $error, string $message, int $status): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => $error, 'message' => $message], $status);
    }
}
