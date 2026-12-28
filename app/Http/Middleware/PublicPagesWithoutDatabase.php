<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * The home page, the status page and the other public pages answer while the database is down. Sessions and the cache are
 * kept in the database by default, so the page would end in an error before its controller runs. Such a request gets a
 * session and a cache of its own in memory and is served as to a guest; the browser's cookies stay as they are, so
 * a person who is signed in still is when the database is back. Runs before the session starts.
 */
class PublicPagesWithoutDatabase
{
    public const ROUTES = [
        'home', 'apps.show', 'status', 'status.json', 'stats.*', 'changelog', 'about', 'contact', 'privacy', 'terms', 'plans', 'help', 'faq',
        'products', 'how-it-works', 'security', 'open-source', 'signup', 'sitemap', 'robots', 'brand.*', 'legal.terms.artifact',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs(...self::ROUTES) || $this->databaseAnswers()) {
            return $next($request);
        }

        $kept = [(string) config('session.cookie'), 'XSRF-TOKEN', Auth::guard('web')->getRecallerName()];
        foreach ($kept as $name) {
            $request->cookies->remove($name);
        }
        config(['session.driver' => 'array', 'cache.default' => 'array']);

        $response = $next($request);
        $cookies = $response->headers->getCookies();
        $response->headers->remove('Set-Cookie');
        foreach ($cookies as $cookie) {
            if (! in_array($cookie->getName(), $kept, true)) {
                $response->headers->setCookie($cookie);
            }
        }

        return $response;
    }

    private function databaseAnswers(): bool
    {
        try {
            DB::connection()->getPdo();

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }
}
