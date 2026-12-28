<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendHopEvent;
use App\Models\ActivityLog;
use App\Models\HopAudit;
use App\Models\Role;
use App\Models\User;
use App\Services\ApiKeys;
use App\Services\Suspension;
use App\Services\UserDeletion;
use App\Support\EventRegistry;
use App\Support\Input;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Accounts across every HOP app: search, suspend, reinstate, make admin,
 * delete. Only the hub writes to `users`; the apps see the change at once.
 */
class AdminUserController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim(Input::text($request->query('q')));
        $users = User::query()
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('email', 'like', "%{$q}%")
                ->orWhere('name', 'like', "%{$q}%")
                ->orWhere('username', 'like', "%{$q}%")))
            ->when($request->query('status') === 'suspended', fn ($query) => $query->where('status', User::STATUS_SUSPENDED))
            ->orderByDesc('created_at')
            ->paginate(25)->withQueryString();

        return view('admin.users.index', ['users' => $users, 'q' => $q, 'registryProblems' => EventRegistry::problems()]);
    }

    public function show(User $user): View
    {
        return view('admin.users.show', [
            'user' => $user,
            'logins' => $user->loginHistories()->latest('logged_in_at')->limit(10)->get(),
            'activity' => $user->activityLogs()->latest()->limit(20)->get(),
            'tokens' => $user->apiTokens()->get(),
            'activeKeys' => ApiKeys::active($user),
        ]);
    }

    public function suspend(Request $request, User $user): RedirectResponse
    {
        if ($user->isOwner() || $user->is($request->user()) || $this->outranks($user, $request->user())) {
            return back()->withErrors(['user' => __('This account cannot be suspended.')]);
        }
        $ended = Suspension::suspend($user);
        self::audit($request->user(), $user, 'suspend', $ended);
        ActivityLog::log('suspended', 'User', $user->id, 'Suspended by '.$request->user()->email);

        return back()->with('status', __(':email is suspended. Its sessions and API keys are ended, and the apps are told to end theirs.', ['email' => $user->email]));
    }

    public function activate(Request $request, User $user): RedirectResponse
    {
        if ($this->outranks($user, $request->user())) {
            return back()->withErrors(['user' => __('Only the owner can reinstate an account that holds a role.')]);
        }
        Suspension::activate($user);
        self::audit($request->user(), $user, 'activate');
        ActivityLog::log('activated', 'User', $user->id, 'Reinstated by '.$request->user()->email);

        return back()->with('status', __(':email is active again.', ['email' => $user->email]));
    }

    /**
     * The log the signed API reads too: an app that restores one of its findings may lift what its scan did, never what an
     * admin decided (HopAccountController::activate).
     *
     * @param  array<string, int>  $params
     */
    private static function audit(User $admin, User $user, string $action, array $params = []): void
    {
        HopAudit::create(['actor' => mb_substr($admin->id.':'.$admin->username, 0, 64), 'app_slug' => 'hub', 'action' => $action, 'target_type' => 'user', 'target_id' => (string) $user->id, 'params' => $params]);
    }

    public function role(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate(['role' => ['required', 'in:'.implode(',', Role::GLOBAL)], 'grant' => ['required', 'boolean']]);
        if ($data['role'] === Role::OWNER) {
            return back()->withErrors(['user' => __('Ownership is set with SUPERADMIN_EMAIL or hop:owner, not here.')]);
        }
        if ($request->boolean('grant')) {
            $changed = $user->roles()->firstOrCreate(['role' => $data['role'], 'app_slug' => null], ['granted_by' => $request->user()->id])->wasRecentlyCreated;
        } else {
            $changed = $user->roles()->where('role', $data['role'])->whereNull('app_slug')->delete() > 0;
        }
        if ($changed) {
            ActivityLog::log('updated', 'Role', $user->id, ($request->boolean('grant') ? 'Gave' : 'Took').' the role '.$data['role'].($request->boolean('grant') ? ' to' : ' from').' account '.$user->id);
        }
        $user->unsetRelation('roles');
        SendHopEvent::broadcast('profile.updated', $user->hopProfile());

        return back()->with('status', __('Roles updated.'));
    }

    public function destroy(Request $request, User $user, UserDeletion $deletion): RedirectResponse
    {
        if ($user->isOwner() || $user->is($request->user()) || $this->outranks($user, $request->user())) {
            return back()->withErrors(['user' => __('This account cannot be deleted.')]);
        }
        $id = $user->id;
        try {
            // The number only: the name and address of a deleted account are gone, here too.
            $deletion->delete($user, fn () => ActivityLog::log('deleted', 'User', $id, 'Deleted account '.$id));
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['user' => __('The account was not deleted. Everything is as it was, here and in the apps. Try again.')]);
        }

        return redirect()->route('admin.users.index')->with('status', __('Account deleted.'));
    }

    /** An account that holds a role (admin, moderator, support…) can only be suspended, reinstated or deleted by the owner. */
    private function outranks(User $target, User $actor): bool
    {
        return $target->hasAnyRole() && ! $actor->isOwner();
    }
}
