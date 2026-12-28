<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Announcement;
use App\Support\HopApps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminAnnouncementController extends Controller
{
    public function index(): View
    {
        return view('admin.announcements', [
            'announcements' => Announcement::orderByDesc('created_at')->paginate(20),
            'apps' => HopApps::all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['author_id'] = $request->user()->id;
        $made = Announcement::create($data);
        ActivityLog::log('created', 'Announcement', $made->id, 'Made announcement '.$made->id.': '.$made->title);

        return back()->with('status', __('Announcement saved.'));
    }

    public function update(Request $request, Announcement $announcement): RedirectResponse
    {
        $announcement->update($this->validated($request));
        ActivityLog::log('updated', 'Announcement', $announcement->id, 'Changed announcement '.$announcement->id.': '.$announcement->title);

        return back()->with('status', __('Announcement updated.'));
    }

    public function destroy(Announcement $announcement): RedirectResponse
    {
        $announcement->delete();
        ActivityLog::log('deleted', 'Announcement', $announcement->id, 'Deleted announcement '.$announcement->id.': '.$announcement->title);

        return back()->with('status', __('Announcement deleted.'));
    }

    private function validated(Request $request): array
    {
        $slugs = array_map(fn ($a) => $a->slug, HopApps::all());
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:5000'],
            'level' => ['required', 'in:'.implode(',', Announcement::LEVELS)],
            'app_slug' => ['nullable', 'in:'.implode(',', $slugs)],
            'published_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:published_at'],
        ]);
        // Empty means all apps. A field that was not sent leaves the app of an existing announcement as it is.
        if (array_key_exists('app_slug', $data)) {
            $data['app_slug'] = $data['app_slug'] ?: null;
        }
        if ($request->boolean('publish_now')) {
            $data['published_at'] = now();
        }

        return $data;
    }
}
