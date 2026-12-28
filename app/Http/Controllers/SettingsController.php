<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\EmailChange;
use App\Models\FeedbackReport;
use App\Models\LoginHistory;
use App\Models\User;
use App\Models\UsernameHistory;
use App\Services\ApiKeys;
use App\Support\HopApps;
use App\Support\Input;
use App\Support\LocalDate;
use App\Support\Reminders;
use App\Support\Username;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SettingsController extends Controller
{
    public const ACTIVITY_PER_PAGE = 25;

    public const ACTIVITY_TYPES = ['created', 'updated', 'deleted', 'suspended', 'activated'];

    public function index(Request $request)
    {
        $user = $request->user();
        // Real sign-ins and single sign-on hand-offs into the apps are two lists: opening five
        // apps must not push the sign-ins (what people check for intruders) out of view.
        $loginHistories = LoginHistory::where('user_id', $user->id)->signIns()
            ->orderByDesc('logged_in_at')->orderByDesc('id')
            ->limit(LoginHistory::KEEP)
            ->get();
        $appSignIns = LoginHistory::where('user_id', $user->id)->handoffs()
            ->orderByDesc('logged_in_at')->orderByDesc('id')
            ->limit(LoginHistory::KEEP)
            ->get();
        $activityQuery = DB::table('activity_logs')
            ->where('user_id', $user->id)
            ->orderBy('created_at', 'desc');
        // The days of the person's own timezone, as the times in the list are.
        if ($from = self::startOfDay(Input::text($request->query('activity_from')), $user)) {
            $activityQuery->where('created_at', '>=', $from->utc());
        }
        if ($to = self::startOfDay(Input::text($request->query('activity_to')), $user)) {
            $activityQuery->where('created_at', '<', $to->addDay()->utc());
        }
        // The type filter offers only the kinds of entry this account's log holds (sign-ins have their own tab).
        $activityTypes = DB::table('activity_logs')->where('user_id', $user->id)->distinct()->orderBy('action')->pluck('action')
            ->intersect(self::ACTIVITY_TYPES)->values()->all();
        $activityType = Input::text($request->query('activity_type'));
        if (in_array($activityType, self::ACTIVITY_TYPES, true)) {
            $activityQuery->where('action', $activityType);
        } else {
            $activityType = '';
        }

        return view('settings', [
            'loginHistories' => $loginHistories,
            'appSignIns' => $appSignIns,
            // 25 a page with Back and Next; the filters ride along in the page links.
            'activityLogs' => $activityQuery->simplePaginate(self::ACTIVITY_PER_PAGE, ['*'], 'activity_page')->withQueryString()->fragment('activity'),
            'activityTypes' => $activityTypes,
            'activityType' => $activityType,
            'apps' => HopApps::all(),
            'emailChange' => EmailChange::waitingFor($user),
            'usernameChangesLeft' => Username::changesLeft($user),
            'usernameBlocked' => Username::tooManyChanges($user),
            'workingApiKeys' => ApiKeys::active($user),
        ]);
    }

    /** The beginning of that day ("2026-12-28") where the person is; null for anything that is not a date. */
    private static function startOfDay(string $day, User $user): ?CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $day, LocalDate::zone($user)) ?: null;
    }

    /** The reports this account sent: what kind, about which app, the text and the date (the screenshot is not part of it). */
    private function feedbackExport(int $userId): array
    {
        if (! Schema::hasTable('feedback_reports')) {
            return [];
        }

        return FeedbackReport::where('user_id', $userId)->orderBy('id')->get()
            ->map(fn (FeedbackReport $r) => ['kind' => $r->kind, 'app' => $r->app, 'message' => $r->message, 'created_at' => $r->created_at?->toIso8601String()])->all();
    }

    /**
     * Everything the hub stores about the account (right of access): profile,
     * roles, recent sign-ins, the activity log and the API key names. Each
     * app exports its own content (links, bio pages, images) from its settings.
     */
    public function exportAccount(Request $request)
    {
        $user = $request->user();
        $data = [
            'exported_at' => now()->toIso8601String(),
            'account' => $user->only(['username', 'name', 'email', 'bio', 'website', 'location', 'locale', 'timezone', 'show_owner', 'created_at', 'email_verified_at', 'last_login_at']),
            // An address change that waits, or that the old address can still undo.
            'email_changes' => EmailChange::where('user_id', $user->id)->orderBy('id')->get(['old_email', 'new_email', 'created_at', 'expires_at', 'confirmed_at']),
            // Names this account left; other people cannot take them for hop.username_hold_days.
            'earlier_usernames' => UsernameHistory::where('user_id', $user->id)->orderBy('id')->get(['username', 'released_at']),
            'roles' => $user->roleNames(),
            'login_history' => $user->loginHistories()->latest('logged_in_at')->get(['kind', 'logged_in_at', 'ip_address', 'country', 'city', 'device', 'browser', 'provider']),
            'activity_log' => $user->activityLogs()->latest()->get(['created_at', 'action', 'model', 'description']),
            'api_tokens' => $user->apiTokens()->orderBy('id')->get()->map(fn (ApiToken $key) => $key->only(['name', 'scopes', 'created_at', 'last_used_at', 'expires_at']) + ['made_by' => $key->serviceName()]),
            'hidden_reminders' => Reminders::export($user),
            'feedback' => $this->feedbackExport($user->id),
            'app_exports' => collect(HopApps::all())->filter->export->mapWithKeys(fn ($a) => [$a->slug => $a->exportUrl()]),
            'not_included' => collect(HopApps::all())->whereIn('slug', (array) config('hop.export_missing'))->mapWithKeys(fn ($a) => [$a->slug => __((string) config('hop.export_notes.'.$a->slug))]),
        ];

        return response()->streamDownload(
            fn () => print (json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
            'hop-account-'.now()->format('Y-m-d').'.json',
            ['Content-Type' => 'application/json']
        );
    }
}
