<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\HopApp as HopAppRow;
use App\Models\ServiceCheck;
use App\Support\AppRegistrar;
use App\Support\EventRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin → Apps: the apps registered at this hub, their status and health, and the place where an app's secret comes
 * from. It installs nothing on the server (that stays a job for each app's installer): adding an app here creates its
 * registry row and secret and shows the command to paste into the app's installer. Admins see the page; only the owner
 * adds an app, switches one off or makes a new secret, because an app's secret can sign in on behalf of the app.
 */
class AdminAppController extends Controller
{
    public function index(Request $request): View
    {
        return $this->page($request, null);
    }

    /** @param  array<string, mixed>|null  $revealed  what to show once after an add or a new secret */
    private function page(Request $request, ?array $revealed): View
    {
        $rows = HopAppRow::query()->get()->keyBy('slug');
        $family = AppRegistrar::family();
        $health = [];
        try {
            foreach (ServiceCheck::query()->where('kind', 'health')->orderByDesc('checked_at')->limit(500)->get() as $c) {
                $health[$c->app_slug] ??= $c;
            }
        } catch (\Throwable) {
            // No watchdog table yet: no health column.
        }
        $apps = [];
        $addable = [];
        foreach (AppRegistrar::known() as $slug => $name) {
            $row = $rows->get($slug);
            $enabled = $slug === 'imperium' ? (string) config('hop.control_url') !== '' : (bool) config("hop.apps.{$slug}.enabled");
            if (! $row && ! $enabled) {
                $addable[$slug] = $name;

                continue;
            }
            $apps[] = [
                'slug' => $slug,
                'name' => $name,
                'url' => (string) ($row?->url ?? config("hop.apps.{$slug}.url", '')),
                'row' => $row,
                'on' => $row ? $row->status !== HopAppRow::STATUS_OFF : $enabled,
                'shared' => AppRegistrar::usesSharedSecret($slug),
                'health' => $health[$slug] ?? null,
                'local' => $family[$slug] ?? null,
            ];
            if ($row && $row->status === HopAppRow::STATUS_OFF) {
                $addable[$slug] = $name;
            }
        }

        return view('admin.apps', [
            'apps' => $apps,
            'addable' => $addable,
            'warnings' => EventRegistry::warnings(),
            'canManage' => (bool) $request->user()?->isOwner(),
            'revealed' => $revealed,
        ]);
    }

    public function store(Request $request): View|RedirectResponse
    {
        $this->ownerOnly($request);
        $data = $request->validate([
            'slug' => ['required', 'string', 'in:'.implode(',', array_keys(AppRegistrar::known()))],
            'url' => ['required', 'string', 'max:200'],
        ]);
        try {
            $r = AppRegistrar::add($data['slug'], $data['url']);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['url' => $e->getMessage()]);
        }
        ActivityLog::log($r['created'] ? 'created' : 'updated', 'App', null, ($r['created'] ? 'Added the app ' : 'Added the app again: ').$data['slug']);

        return $this->reveal($request, $data['slug'], $r['secret'], $r['env'], $r['created'] ? 'added' : 'updated');
    }

    public function rotate(Request $request, string $slug): View|RedirectResponse
    {
        $this->ownerOnly($request);
        abort_unless(AppRegistrar::isKnown($slug), 404);
        try {
            $secret = AppRegistrar::rotate($slug);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['slug' => $e->getMessage()]);
        }
        ActivityLog::log('updated', 'App', null, 'Made a new secret for the app '.$slug);

        return $this->reveal($request, $slug, $secret, 'unchanged', 'rotated');
    }

    public function status(Request $request, string $slug): RedirectResponse
    {
        $this->ownerOnly($request);
        abort_unless(AppRegistrar::isKnown($slug), 404);
        // Anything else used to count as "off" and removed the app.
        $request->validate(['status' => ['required', 'string', 'in:on,off']]);
        $name = AppRegistrar::known()[$slug];
        if ($request->input('status') === 'on') {
            $row = HopAppRow::query()->where('slug', $slug)->first();
            abort_unless($row !== null, 404);
            $r = AppRegistrar::add($slug, (string) $row->url);
            $msg = __('admin-apps.turned_on', ['app' => $name]);
            $env = $r['env'];
        } else {
            $r = AppRegistrar::remove($slug);
            $msg = __('admin-apps.turned_off', ['app' => $name]);
            $env = $r['env'];
        }
        ActivityLog::log('updated', 'App', null, 'Switched the app '.$slug.' '.$request->input('status'));
        $back = redirect()->route('admin.apps')->with('status', $msg);
        if (str_starts_with($env, 'not writable')) {
            $back->withErrors(['env' => __('admin-apps.env_not_writable', ['command' => $request->input('status') === 'on'
                ? AppRegistrar::addCommand($slug, (string) HopAppRow::query()->where('slug', $slug)->value('url'))
                : 'cd '.escapeshellarg(base_path()).' && php artisan hop:app-remove '.$slug])]);
        }

        return $back;
    }

    private function ownerOnly(Request $request): void
    {
        abort_unless((bool) $request->user()?->isOwner(), 403, __('admin-apps.owner_only'));
    }

    /**
     * The secret is shown once, in the answer to the POST itself: it is never flashed into the session or stored
     * anywhere but the app's encrypted row.
     */
    private function reveal(Request $request, string $slug, string $secret, string $env, string $what): View
    {
        $shared = AppRegistrar::usesSharedSecret($slug);
        $row = HopAppRow::query()->where('slug', $slug)->first();

        return $this->page($request, [
            'slug' => $slug,
            'name' => AppRegistrar::known()[$slug],
            'what' => $what,
            'secret' => $shared ? null : $secret,
            'join' => AppRegistrar::joinCommands($slug, $shared ? null : $secret),
            'hub_command' => str_starts_with($env, 'not writable') ? AppRegistrar::addCommand($slug, (string) $row?->url) : null,
        ]);
    }
}
