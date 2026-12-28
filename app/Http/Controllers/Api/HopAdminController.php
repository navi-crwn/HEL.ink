<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendHopEvent;
use App\Models\HopApp;
use App\Models\HopAudit;
use App\Models\HopUserNote;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountSessions;
use App\Services\ApiKeys;
use App\Services\UserDeletion;
use App\Support\Input;
use Carbon\CarbonImmutable;
use Hop\Auth\ApiLimits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The HOP admin API for Imperium (HOP App Protocol): stats, accounts, admin
 * actions, audit trail, search and health. Every route is signed and, except
 * /health, reserved for an app with the `admin_client` capability.
 *
 * Moved here from LinkHop with the accounts. Links and bio pages live in the
 * shared database but belong to LinkHop and BioHop, so they are read with the
 * query builder (no app models here). Content moderation (/api/hop/content,
 * reports, settings, …) stays in LinkHop; nginx sends those paths there.
 */
class HopAdminController extends Controller
{
    public const ACTIONS = ['suspend', 'activate', 'revoke_sessions', 'revoke_tokens', 'set_roles', 'note', 'delete'];

    public function manifest(): JsonResponse
    {
        return response()->json(['ok' => true, 'data' => [
            'app' => 'hub', 'name' => 'HOP ID', 'base_url' => config('hop.hub_url'),
            'capabilities' => ['admin_api', 'account_server', 'metrics'],
            'content_types' => [], 'extensions' => [],
        ]]);
    }

    // ---- stats ------------------------------------------------------------

    /** GET /api/hop/stats?since=&until=: KPIs and daily series (14 days by default). */
    public function stats(Request $request): JsonResponse
    {
        $until = $this->day($request->query('until')) ?? CarbonImmutable::now('UTC')->endOfDay();
        $since = $this->day($request->query('since')) ?? $until->subDays(13)->startOfDay();
        if ($since->gt($until)) {
            return $this->fail('bad_range', 'since must not be after until', 422);
        }
        $data = Cache::remember('hop:hub:stats:v2:'.$since->toDateString().':'.$until->toDateString(), 60, function () use ($since, $until) {
            $now = CarbonImmutable::now('UTC');

            return [
                'kpi' => [
                    'users' => User::count(),
                    'users_new_7d' => User::where('created_at', '>=', $now->subDays(7))->count(),
                    'users_suspended' => User::where('status', User::STATUS_SUSPENDED)->count(),
                ],
                'series' => [
                    'signups' => $this->daily('users', 'created_at', $since, $until),
                ],
            ];
        });

        return response()->json(['ok' => true, 'data' => $data]);
    }

    /** @return list<array{0: string, 1: int}> one [date, n] per day in the range, zeros included */
    private function daily(string $table, string $column, CarbonImmutable $since, CarbonImmutable $until): array
    {
        $rows = DB::table($table)->selectRaw("DATE($column) as d, COUNT(*) as n")
            ->whereBetween($column, [$since, $until])->groupBy('d')->pluck('n', 'd');
        $out = [];
        for ($day = $since->startOfDay(); $day->lte($until); $day = $day->addDay()) {
            $out[] = [$day->toDateString(), (int) ($rows[$day->toDateString()] ?? 0)];
        }

        return $out;
    }

    private function day(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse($value, 'UTC');
        } catch (\Throwable) {
            return null;
        }
    }

    // ---- users ------------------------------------------------------------

    /**
     * GET /api/hop/users?q=&status=&role=&cursor=&limit=: accounts, newest
     * first (by id). `cursor` is the last id of the previous page.
     */
    public function users(Request $request): JsonResponse
    {
        $limit = max(1, min(200, (int) $request->query('limit', 50)));
        $q = User::query()->with('roles');
        $this->matchUsers($q, trim(Input::text($request->query('q'))));
        if (in_array($status = Input::text($request->query('status')), [User::STATUS_ACTIVE, User::STATUS_SUSPENDED], true)) {
            $q->where('status', $status);
        }
        if ($role = Input::text($request->query('role'))) {
            [$name, $app] = array_pad(explode(':', $role, 2), 2, null);
            $hasRole = fn (Builder $r) => $r->where('role', $name)->where('app_slug', $app);
            $superadmin = (string) config('auth.superadmin_email');
            if ($name === Role::OWNER && $app === null && $superadmin !== ''
                && ! Role::query()->where('role', Role::OWNER)->whereNull('app_slug')->exists()) {
                // Same rule as User::ownsThroughSuperadminEmail(): until an owner role row exists, the
                // verified SUPERADMIN_EMAIL account is the owner, though it has no roles row.
                $q->where(fn (Builder $w) => $w->whereHas('roles', $hasRole)->orWhere(fn (Builder $o) => $o
                    ->whereRaw('LOWER(email) = ?', [mb_strtolower($superadmin)])->whereNotNull('email_verified_at')));
            } else {
                $q->whereHas('roles', $hasRole);
            }
        }
        $total = (clone $q)->count();
        if ($cursor = (int) $request->query('cursor', 0)) {
            $q->where('id', '<', $cursor);
        }
        $rows = $q->orderByDesc('id')->limit($limit)->get();

        return response()->json([
            'ok' => true,
            'data' => $rows->map(fn (User $u) => $this->summary($u))->all(),
            'page' => ['next' => $rows->count() === $limit ? (string) $rows->last()->id : null, 'total' => $total],
        ]);
    }

    private function matchUsers(Builder $q, string $term): void
    {
        if ($term === '') {
            return;
        }
        $q->where(function (Builder $w) use ($term) {
            $w->where('username', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%");
            if (ctype_digit($term)) {
                $w->orWhere('id', (int) $term);
            }
        });
    }

    /** The list row for an account. */
    private function summary(User $u): array
    {
        return [
            'sub' => (string) $u->id,
            'username' => $u->username,
            'name' => $u->name,
            'email' => $u->email,
            'status' => $u->status,
            'roles' => $u->roleNames(),
            'verified' => $u->hasVerifiedEmail(),
            'created_at' => $u->created_at?->toIso8601String(),
            'last_login_at' => $u->last_login_at?->toIso8601String(),
            'links' => $this->table('links')?->where('user_id', $u->id)->count() ?? 0,
            'bio_pages' => $this->table('bio_pages')?->where('user_id', $u->id)->count() ?? 0,
        ];
    }

    /** GET /api/hop/users/{user}: the "User 360" view. */
    public function user(User $user): JsonResponse
    {
        $monthAgo = CarbonImmutable::now('UTC')->subDays(30);
        $session = DB::table('sessions')->where('user_id', $user->id)->selectRaw('COUNT(*) as n, MAX(last_activity) as last')->first();

        return response()->json(['ok' => true, 'data' => [
            'profile' => $user->hopProfile(false) + ['admin' => $user->isAdmin(), 'owner' => $user->isOwner(), 'moderator' => $user->hasRole(Role::MODERATOR)],
            'counts' => [
                'links' => $this->table('links')?->where('user_id', $user->id)->count() ?? 0,
                'links_live' => $this->liveLinks()?->where('links.user_id', $user->id)->count() ?? 0,
                'bio_pages' => $this->table('bio_pages')?->where('user_id', $user->id)->count() ?? 0,
                'folders' => $this->table('folders')?->where('user_id', $user->id)->count() ?? 0,
                'tags' => $this->table('tags')?->where('user_id', $user->id)->count() ?? 0,
                'api_tokens' => $user->apiTokens()->count(),
                'clicks_30d' => Schema::hasTable('link_clicks') ? DB::table('link_clicks')->join('links', 'links.id', '=', 'link_clicks.link_id')
                    ->where('links.user_id', $user->id)->where('link_clicks.clicked_at', '>=', $monthAgo)->count() : 0,
            ],
            'sessions' => [
                'count' => (int) ($session->n ?? 0),
                'last_activity' => $session && $session->last ? CarbonImmutable::createFromTimestampUTC((int) $session->last)->toIso8601String() : null,
            ],
            'logins' => $user->loginHistories()->orderByDesc('logged_in_at')->limit(10)->get()->map(fn ($l) => [
                'at' => $l->logged_in_at?->toIso8601String(), 'ip' => $l->ip_address, 'country' => $l->country, 'city' => $l->city,
                'device' => $l->device, 'browser' => $l->browser, 'provider' => $l->provider, 'is_proxy' => (bool) $l->is_proxy,
            ])->all(),
            'activity' => $user->activityLogs()->orderByDesc('id')->limit(20)->get()->map(fn ($a) => [
                'at' => $a->created_at?->toIso8601String(), 'action' => $a->action, 'model' => $a->model, 'description' => $a->description,
            ])->all(),
            'api_limits' => ['max_keys' => ApiLimits::get('max_keys')],
            // Never the token value or its hash. `service`: the app that made the key for itself (null: a person did).
            'tokens' => $user->apiTokens()->orderBy('id')->get()->map(fn ($t) => [
                'id' => (string) $t->id, 'name' => $t->name, 'scopes' => $t->scopes, 'service' => $t->serviceName(), 'expires_at' => $t->expires_at?->toIso8601String(),
                'last_used_at' => $t->last_used_at?->toIso8601String(), 'created_at' => $t->created_at?->toIso8601String(),
            ])->all(),
            'roles' => $user->roleNames(),
            'notes' => HopUserNote::where('user_id', $user->id)->orderByDesc('id')->get()->map(fn ($n) => [
                'id' => $n->id, 'author' => $n->author, 'text' => $n->text, 'created_at' => $n->created_at?->toIso8601String(),
            ])->all(),
            'recent_links' => collect($this->table('links')?->where('user_id', $user->id)->orderByDesc('id')->limit(10)->get() ?? [])->map(fn ($l) => [
                'slug' => $l->slug, 'target_url' => $l->target_url, 'status' => $l->status, 'clicks' => (int) $l->clicks,
                'created_at' => $l->created_at ? CarbonImmutable::parse($l->created_at)->toIso8601String() : null,
            ])->all(),
        ]]);
    }

    // ---- actions ----------------------------------------------------------

    /** POST /api/hop/users/{user}/actions {action, reason, params}: an admin action, audited. */
    public function act(Request $request, User $user, UserDeletion $deletion): JsonResponse
    {
        /** @var HopApp $app */
        $app = $request->attributes->get('hop_app');
        $action = Input::text($request->input('action'));
        $reason = $request->input('reason');
        $params = (array) $request->input('params', []);
        if (! in_array($action, self::ACTIONS, true)) {
            return $this->fail('unknown_action', 'action must be one of '.implode(', ', self::ACTIONS), 422);
        }
        if ($user->isSuperAdmin()) {
            return $this->fail('owner_protected', 'Superadmin accounts are permanent and read-only, including for the account itself.', 403);
        }
        $actor = (string) $request->header('X-HOP-Actor', 'system');
        $audit = ['actor' => $actor, 'app_slug' => $app->slug, 'action' => $action, 'target_type' => 'user',
            'target_id' => (string) $user->id, 'reason' => is_string($reason) ? mb_substr($reason, 0, 500) : null];

        $actorUser = $this->actorUser($actor);
        // Fail closed: these three need a person. `system`, an empty or malformed actor, or an unknown id is refused.
        if (in_array($action, ['suspend', 'delete', 'set_roles'], true) && ! $actorUser) {
            return $this->fail('forbidden', 'This action needs X-HOP-Actor to name an existing account (<id>:<username>).', 403);
        }
        if (in_array($action, ['suspend', 'delete'], true) && $actorUser->is($user)) {
            return $this->fail('forbidden', 'An account cannot '.$action.' itself.', 403);
        }
        if ($action === 'set_roles' && ! $actorUser->isOwner()) {
            return $this->fail('forbidden', 'Only an owner can change roles.', 403);
        }
        if (in_array($action, ['suspend', 'activate', 'delete'], true) && $user->hasAnyRole() && ! $actorUser?->isOwner()) {
            return $this->fail('forbidden', 'Only an owner can '.$action.' an account that holds a role.', 403);
        }

        switch ($action) {
            case 'suspend':
                // As the hub's own page does: a suspended account keeps no API tokens. One transaction, tokens first,
                // so a failure cannot leave a suspended account with live tokens (and no audit row is written).
                $params = DB::transaction(function () use ($user) {
                    $deleted = $user->apiTokens()->delete();
                    $sessions = AccountSessions::revoke($user);
                    $user->update(['status' => User::STATUS_SUSPENDED]);

                    return ['tokens_deleted' => $deleted, 'sessions_deleted' => $sessions];
                });
                AccountSessions::announce($user);
                ApiKeys::announceAll($user->id, $params['tokens_deleted']);
                break;
            case 'activate':
                $user->update(['status' => User::STATUS_ACTIVE]);
                break;
            case 'revoke_sessions':
                // The remember token is rotated too, or the remember cookie would bring the person straight back in.
                $params = ['deleted' => AccountSessions::end($user)];
                break;
            case 'revoke_tokens':
                $params = ['deleted' => ApiKeys::revokeAll($user)];
                break;
            case 'set_roles':
                $roles = $params['roles'] ?? null;
                if (! is_array($roles)) {
                    return $this->fail('bad_params', 'params.roles must be a list of role strings', 422);
                }
                $parsed = $this->parseRoles($roles);
                if ($parsed === null) {
                    return $this->fail('bad_params', 'unknown role; use owner, admin, moderator, support or admin:<app>', 422);
                }
                $keepsOwner = in_array(Role::OWNER, array_column($parsed, 0), true);
                if ($keepsOwner && ! $user->hasRole(Role::OWNER)) {
                    return $this->fail('bad_params', 'Ownership is set with SUPERADMIN_EMAIL or hop:owner, not through the API.', 422);
                }
                if ($user->hasRole(Role::OWNER) && ! $keepsOwner && Role::where('role', Role::OWNER)->whereNull('app_slug')->count() <= 1) {
                    return $this->fail('last_owner', 'HOP ID must keep at least one owner.', 409);
                }
                $actorId = $actorUser?->id;
                DB::transaction(function () use ($user, $parsed, $actorId) {
                    $user->roles()->delete();
                    foreach ($parsed as [$role, $slug]) {
                        $user->roles()->create(['role' => $role, 'app_slug' => $slug, 'granted_by' => $actorId]);
                    }
                });
                $user->unsetRelation('roles');
                SendHopEvent::broadcast('profile.updated', $user->hopProfile());
                $params = ['roles' => array_values(array_unique($roles))];
                break;
            case 'note':
                $text = trim((string) ($params['text'] ?? ''));
                if ($text === '') {
                    return $this->fail('bad_params', 'params.text is required', 422);
                }
                $note = HopUserNote::create(['user_id' => $user->id, 'author' => $actor, 'text' => mb_substr($text, 0, 5000)]);
                $params = ['note_id' => $note->id];
                break;
            case 'delete':
                $summary = $this->summary($user) + ['deleted' => true];
                $deletion->delete($user);
                HopAudit::create($audit + ['params' => ['email' => $summary['email'], 'username' => $summary['username']]]);

                return response()->json(['ok' => true, 'data' => $summary]);
        }
        HopAudit::create($audit + ['params' => $params]);

        return response()->json(['ok' => true, 'data' => $this->summary($user->fresh())]);
    }

    /** The account behind `<sub>:<username>` (or a bare sub) in X-HOP-Actor, when there is one. */
    private function actorUser(string $actor): ?User
    {
        // Strict shape: a plain number without leading zeros, optionally followed by ":<username>".
        if (preg_match('/^([1-9]\d{0,17})(?::[^\x00-\x1f]*)?$/', $actor, $m) !== 1) {
            return null;
        }

        return User::find((int) $m[1]);
    }

    /**
     * "admin", "admin:pixelhop" → [[role, app_slug|null], …]; null when a role is unknown.
     *
     * @return list<array{0: string, 1: ?string}>|null
     */
    private function parseRoles(array $roles): ?array
    {
        $out = [];
        foreach ($roles as $r) {
            if (! is_string($r)) {
                return null;
            }
            [$name, $slug] = array_pad(explode(':', $r, 2), 2, null);
            if (! in_array($name, Role::GLOBAL, true) || ($slug !== null && ($name !== Role::ADMIN || ! preg_match('/^[a-z0-9-]{1,32}$/', $slug)))) {
                return null;
            }
            $out[$name.':'.$slug] = [$name, $slug];
        }

        return array_values($out);
    }

    // ---- audit, search, health -------------------------------------------

    /** GET /api/hop/audit?cursor=&limit=: admin actions, newest first; `cursor` is the last id seen. */
    public function audit(Request $request): JsonResponse
    {
        $limit = max(1, min(200, (int) $request->query('limit', 50)));
        $q = HopAudit::query();
        if ($target = Input::text($request->query('target'))) {
            $q->where('target_id', $target);
        }
        $total = (clone $q)->count();
        if ($cursor = (int) $request->query('cursor', 0)) {
            $q->where('id', '<', $cursor);
        }
        $rows = $q->orderByDesc('id')->limit($limit)->get();

        return response()->json([
            'ok' => true,
            'data' => $rows->map->toApi()->all(),
            'page' => ['next' => $rows->count() === $limit ? (string) $rows->last()->id : null, 'total' => $total],
        ]);
    }

    /** GET /api/hop/search?q=: up to 20 users, links and bio pages. */
    public function search(Request $request): JsonResponse
    {
        $term = trim(Input::text($request->query('q')));
        if ($term === '') {
            return response()->json(['ok' => true, 'data' => []]);
        }
        $out = [];
        $users = User::query();
        $this->matchUsers($users, $term);
        foreach ($users->orderByDesc('id')->limit(20)->get() as $u) {
            $out[] = ['kind' => 'user', 'id' => (string) $u->id, 'label' => ($u->username ? '@'.$u->username.' ' : '').$u->name.' <'.$u->email.'>',
                'sub' => (string) $u->id, 'url' => null];
        }
        $public = rtrim((string) config('hop.public_url'), '/');
        $links = $this->table('links')?->where(fn ($w) => $w->where('slug', 'like', "%{$term}%")->orWhere('target_url', 'like', "%{$term}%"))
            ->orderByDesc('id')->limit(max(0, 20 - count($out)))->get() ?? [];
        foreach ($links as $l) {
            $out[] = ['kind' => 'link', 'id' => (string) $l->id, 'label' => '/'.$l->slug.' → '.$l->target_url,
                'sub' => $l->user_id ? (string) $l->user_id : null, 'url' => $public.'/l/'.$l->slug];
        }
        $bios = $this->table('bio_pages')?->where(fn ($w) => $w->where('slug', 'like', "%{$term}%")->orWhere('title', 'like', "%{$term}%"))
            ->orderByDesc('id')->limit(max(0, 20 - count($out)))->get() ?? [];
        foreach ($bios as $b) {
            $out[] = ['kind' => 'bio', 'id' => (string) $b->id, 'label' => $b->title.' (/'.$b->slug.')',
                'sub' => $b->user_id ? (string) $b->user_id : null, 'url' => $public.'/b/'.$b->slug];
        }

        return response()->json(['ok' => true, 'data' => array_slice($out, 0, 20)]);
    }

    /** GET /api/hop/health: liveness for Imperium (signed, any app). */
    public function health(): JsonResponse
    {
        try {
            DB::select('select 1');
            $db = 'ok';
        } catch (\Throwable) {
            $db = 'error';
        }
        $beat = Cache::get('queue:heartbeat');
        $queue = 'stale';
        if ($beat) {
            try {
                $queue = CarbonImmutable::parse((string) $beat)->gt(CarbonImmutable::now()->subMinutes(10)) ? 'ok' : 'stale';
            } catch (\Throwable) {
            }
        }

        return response()->json(['ok' => true, 'data' => [
            'app' => (string) config('hop.current', 'hub'), 'version' => self::version(), 'db' => $db, 'queue' => $queue,
            'time' => CarbonImmutable::now('UTC')->toIso8601String(),
        ]]);
    }

    /** The short git commit of the checkout, or "dev". */
    public static function version(): string
    {
        return Cache::remember('hop:version', 300, function () {
            try {
                $head = trim((string) @file_get_contents(base_path('.git/HEAD')));
                if (str_starts_with($head, 'ref: ')) {
                    $ref = substr($head, 5);
                    $head = trim((string) @file_get_contents(base_path('.git/'.$ref)));
                    if ($head === '' && is_file(base_path('.git/packed-refs'))) {
                        foreach (file(base_path('.git/packed-refs'), FILE_IGNORE_NEW_LINES) as $line) {
                            if (str_ends_with($line, ' '.$ref)) {
                                $head = substr($line, 0, 40);
                            }
                        }
                    }
                }

                return preg_match('/^[0-9a-f]{40}$/', $head) ? substr($head, 0, 7) : 'dev';
            } catch (\Throwable) {
                return 'dev';
            }
        });
    }

    /** A query on a table owned by another HOP app, or null where that table does not exist (tests, fresh installs). */
    private function table(string $name): ?QueryBuilder
    {
        return Schema::hasTable($name) ? DB::table($name) : null;
    }

    /** LinkHop's "live" links: active and not past their expiry date. */
    private function liveLinks(): ?QueryBuilder
    {
        return $this->table('links')?->where('links.status', 'active')
            ->where(fn ($q) => $q->whereNull('links.expires_at')->orWhere('links.expires_at', '>', now()));
    }

    private function fail(string $error, string $message, int $status): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => $error, 'message' => $message], $status);
    }
}
