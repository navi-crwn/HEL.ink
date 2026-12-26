<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Addresses the hub's menus link to, and only when they lead somewhere that exists on this install:
 * no production fallback, no page that is not built yet.
 */
final class HubNav
{
    /** Imperium, when this hub has one (HOP_IMPERIUM_URL or HOP_CONTROL_URL); null hides every link to it. */
    public static function imperiumUrl(): ?string
    {
        $url = rtrim((string) config('hop.imperium_url', ''), '/');

        return $url !== '' ? $url : null;
    }

    /** Admin → Apps: the named route when the hub has it, else its path (the page is being added). */
    public static function adminAppsUrl(): string
    {
        foreach (['admin.apps', 'admin.apps.index'] as $name) {
            if (Route::has($name)) {
                return route($name);
            }
        }

        return url('/admin/apps');
    }

    /** Is the Admin → Apps page there yet? */
    public static function hasAdminApps(): bool
    {
        return Route::has('admin.apps') || Route::has('admin.apps.index');
    }

    /** Roles in words: "Owner", "Admin", "Admin of PixelHop" instead of admin:pixelhop. */
    public static function roles(User $user): string
    {
        $names = ['owner' => __('Owner'), 'admin' => __('Admin'), 'moderator' => __('Moderator'), 'support' => __('Support')];
        $out = [];
        foreach ($user->roleNames() as $role) {
            [$r, $app] = array_pad(explode(':', $role, 2), 2, null);
            $label = $names[$r] ?? ucfirst((string) $r);
            $out[] = $app ? __(':role of :app', ['role' => $label, 'app' => HopApps::find($app)?->name ?? ucfirst($app)]) : $label;
        }

        return implode(', ', $out);
    }
}
