<?php

namespace App\Services;

use App\Models\GithubStat;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Asks GitHub for the numbers behind the home page ("Built in the open") and keeps
 * the last good answer per repo in github_stats. Runs from `hop:github-stats` only;
 * page views never reach this class.
 *
 * With a token (config hop.github.token) every run asks everything about every repo. Without one GitHub allows
 * 60 requests an hour for the whole IP address, which the other apps on the server share, and an unchanged answer (304)
 * counts too. So a run without a token sends at most ANONYMOUS_PER_RUN requests, stops while ANONYMOUS_RESERVE are left
 * for the others, takes the repos in turn (the oldest numbers first) and asks what rarely changes once a day.
 *
 * A repo is stored in one go, so the page never shows half of an update. A rate limit (403/429), a timeout, a 5xx or a
 * missing repo never loses data: the stored value of that field stays. The token is only ever sent as a header to the
 * GitHub API; it is not logged or stored anywhere.
 */
class GithubStatsFetcher
{
    /** @var list<string> the endpoints whose ETag is kept, by name */
    private const ENDPOINTS = ['repo', 'languages', 'participation', 'commits', 'contributors', 'releases', 'release', 'tags'];

    public const ANONYMOUS_PER_RUN = 20;

    public const ANONYMOUS_RESERVE = 25;

    /** Requests for one repo: the repo, its commits and its weeks; once a day also languages, contributors, releases, version, tags. */
    private const COST_HOURLY = 3;

    private const COST_DAILY = 8;

    /** Kept next to the ETags: when the once-a-day numbers were last asked. A little under a day, so an hourly run does not drift. */
    private const DAILY_KEY = 'daily_at';

    private const DAILY_HOURS = 23;

    private bool $anonymous = true;

    private int $sent = 0;

    /** What GitHub says is left this hour for this IP address; null while it has not said. */
    private ?int $remaining = null;

    /**
     * @return array<string, string> repo => updated | unchanged | missing | failed | rate-limited | skipped
     */
    public function refresh(): array
    {
        $this->anonymous = (string) config('hop.github.token') === '';
        $this->sent = 0;
        $this->remaining = null;
        $repos = array_map('strval', array_values((array) config('hop.github.repos', [])));
        $out = [];
        $limited = false;
        if ($this->anonymous) {
            $repos = $this->oldestFirst($repos);
            $limited = ! $this->askRemaining();
        }
        foreach ($repos as $repo) {
            if ($limited) {
                $out[$repo] = $out === [] ? 'rate-limited' : 'skipped';

                continue;
            }
            try {
                $out[$repo] = $this->refreshRepo($repo);
            } catch (GithubRateLimited) {
                $limited = true;
                $out[$repo] = 'rate-limited';
                Log::warning('github-stats: rate limited, keeping the last numbers', ['repo' => $repo]);
            } catch (\Throwable $e) {
                $out[$repo] = 'failed';
                Log::warning('github-stats: failed, keeping the last numbers', ['repo' => $repo, 'error' => $e::class]);
            }
        }

        return $out;
    }

    /**
     * Never fetched first, then the oldest numbers; the configured order decides a tie.
     *
     * @param  list<string>  $repos
     * @return list<string>
     */
    private function oldestFirst(array $repos): array
    {
        $at = GithubStat::query()->get()->mapWithKeys(fn (GithubStat $s) => [$s->repo => $s->fetched_at?->getTimestamp() ?? 0]);

        return collect($repos)->sortBy(fn (string $repo) => $at->get($repo, 0))->values()->all();
    }

    /** Asks what is left for this address (this question is free). False: GitHub refuses us right now. */
    private function askRemaining(): bool
    {
        try {
            $res = $this->http()->get(rtrim((string) config('hop.github.api'), '/').'/rate_limit');
        } catch (\Throwable) {
            return true;   // unknown: the answers to the first requests will say it
        }
        if (in_array($res->status(), [403, 429], true)) {
            Log::warning('github-stats: rate limited, keeping the last numbers');

            return false;
        }
        $left = $res->json('resources.core.remaining');
        $this->remaining = is_int($left) ? $left : null;

        return true;
    }

    /** How many more requests this run may send. */
    private function room(): int
    {
        if (! $this->anonymous) {
            return PHP_INT_MAX;
        }
        $room = self::ANONYMOUS_PER_RUN - $this->sent;

        return $this->remaining === null ? $room : min($room, $this->remaining - self::ANONYMOUS_RESERVE);
    }

    private function refreshRepo(string $repo): string
    {
        $row = GithubStat::firstOrNew(['repo' => $repo]);
        $data = (array) ($row->payload ?? []);
        $etags = (array) ($row->etags ?? []);
        $before = $data;
        $dailyAt = is_int($etags[self::DAILY_KEY] ?? null) ? $etags[self::DAILY_KEY] : 0;
        $daily = ! $this->anonymous || $before === [] || $dailyAt <= now()->subHours(self::DAILY_HOURS)->getTimestamp();
        if ($this->room() < ($daily ? self::COST_DAILY : self::COST_HOURLY)) {
            return 'skipped';   // a later run takes it: it is older than the others by then
        }

        // The repo itself: created, last push, stars. 404 = it does not exist (or is private).
        $r = $this->call($repo, '', [], $etags['repo'] ?? null);
        if ($r && $r['status'] === 404) {
            if ($before === []) {
                $row->fill(['payload' => [], 'fetched_at' => now()])->save();   // asked, nothing to show: the others go first next time
            }

            return 'missing';
        }
        if ($r === null || ! in_array($r['status'], [200, 304], true)) {
            return 'failed';
        }
        if ($r['status'] === 200 && is_array($r['json'])) {
            $data['created_at'] = $this->iso($r['json']['created_at'] ?? null);
            $data['pushed_at'] = $this->iso($r['json']['pushed_at'] ?? null);
            $data['stars'] = isset($r['json']['stargazers_count']) ? (int) $r['json']['stargazers_count'] : ($data['stars'] ?? null);
            $etags['repo'] = $r['etag'];
        }

        // 52 weeks of commits. GitHub answers 202 while it computes them: keep the old value.
        $r = $this->call($repo, '/stats/participation', [], $etags['participation'] ?? null);
        $complete = $r !== null;
        if ($r && $r['status'] === 200 && is_array($r['json']['all'] ?? null) && $r['json']['all'] !== []) {
            $data['weeks'] = array_map('intval', array_slice(array_values($r['json']['all']), -52));
            $etags['participation'] = $r['etag'];
        }
        $complete = $this->count($repo, 'commits', $data, $etags) && $complete;

        if ($daily) {
            $complete = $this->daily($repo, $data, $etags) && $complete;
            if ($complete) {
                $etags[self::DAILY_KEY] = now()->getTimestamp();
            }
        }
        if (! $complete && $before === []) {
            return 'failed';   // the first numbers of a repo are shown when all of them are there
        }

        $data['repo'] = $repo;
        $row->payload = $data;
        $row->etags = array_intersect_key(array_filter($etags), array_flip([...self::ENDPOINTS, self::DAILY_KEY]));
        $row->fetched_at = now();
        $row->save();

        return $before === $data ? 'unchanged' : 'updated';
    }

    /** The numbers that rarely change. False when one of the requests failed (they are asked again next time). */
    private function daily(string $repo, array &$data, array &$etags): bool
    {
        $r = $this->call($repo, '/languages', [], $etags['languages'] ?? null);
        $complete = $r !== null;
        if ($r && $r['status'] === 200 && is_array($r['json'])) {
            $data['languages'] = collect($r['json'])->filter(fn ($b) => is_int($b) && $b > 0)->all();
            $etags['languages'] = $r['etag'];
        }
        foreach (['contributors', 'releases'] as $key) {
            $complete = $this->count($repo, $key, $data, $etags) && $complete;
        }

        // The version: the latest release; without one, the newest tag.
        $r = $this->call($repo, '/releases/latest', [], $etags['release'] ?? null);
        $complete = $complete && $r !== null;
        if ($r && $r['status'] === 200 && is_array($r['json']) && ! empty($r['json']['tag_name'])) {
            $data['version'] = (string) $r['json']['tag_name'];
            $data['version_date'] = $this->iso($r['json']['published_at'] ?? $r['json']['created_at'] ?? null);
            $etags['release'] = $r['etag'];
        } elseif ($r && $r['status'] === 404) {
            unset($etags['release']);
            $t = $this->call($repo, '/tags', ['per_page' => 1], $etags['tags'] ?? null);
            $complete = $complete && $t !== null;
            if ($t && $t['status'] === 200 && is_array($t['json'])) {
                $data['version'] = $t['json'][0]['name'] ?? null;
                $data['version_date'] = null;
                $etags['tags'] = $t['etag'];
            }
        }

        return $complete;
    }

    /** The total of a paged list (commits, contributors, releases). False when the request failed. */
    private function count(string $repo, string $key, array &$data, array &$etags): bool
    {
        $query = ['per_page' => 1] + ($key === 'contributors' ? ['anon' => 1] : []);
        $r = $this->call($repo, '/'.$key, $query, $etags[$key] ?? null);
        if ($r && $r['status'] === 200 && is_array($r['json'])) {
            $data[$key] = $this->countFrom($r['link'], count($r['json']));
            $etags[$key] = $r['etag'];
        } elseif ($r && $r['status'] === 204 && $key === 'contributors') {
            $data[$key] = 0;
        }

        return $r !== null;
    }

    /**
     * One GET. null when the request failed (timeout, 5xx, network): the caller keeps old data.
     *
     * @param  array<string, scalar>  $query
     * @return array{status: int, json: mixed, etag: ?string, link: ?string}|null
     *
     * @throws GithubRateLimited
     */
    private function call(string $repo, string $path, array $query, ?string $etag): ?array
    {
        if ($this->room() < 1) {
            throw new GithubRateLimited;   // someone else on this address is spending too: the rest is theirs
        }
        $request = $this->http();
        if ($etag) {
            $request = $request->withHeaders(['If-None-Match' => $etag]);
        }
        $this->sent++;
        try {
            /** @var Response $res */
            $res = $request->get(rtrim((string) config('hop.github.api'), '/').'/repos/'.$repo.$path, $query);
        } catch (\Throwable) {
            return null;
        }
        if (is_numeric($left = $res->header('X-RateLimit-Remaining'))) {
            $this->remaining = (int) $left;
        }
        $status = $res->status();
        if ($status === 403 || $status === 429) {
            throw new GithubRateLimited;
        }
        if ($status >= 500) {
            return null;
        }

        return [
            'status' => $status,
            'json' => $status === 200 ? $res->json() : null,
            'etag' => $res->header('ETag') ?: null,
            'link' => $res->header('Link') ?: null,
        ];
    }

    private function http(): PendingRequest
    {
        $request = Http::withHeaders(['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28', 'User-Agent' => 'HOP-hub-stats/1'])
            ->timeout((int) config('hop.github.timeout', 10));
        $token = (string) config('hop.github.token');

        return $token === '' ? $request : $request->withToken($token);
    }

    /** With per_page=1 the page number of rel="last" is the total; without a Link header the body is the total. */
    private function countFrom(?string $link, int $bodyCount): int
    {
        if ($link && preg_match('/[?&]page=(\d+)[^>]*>;\s*rel="last"/', $link, $m)) {
            return (int) $m[1];
        }

        return $bodyCount;
    }

    private function iso(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            return Carbon::parse($value)->utc()->toIso8601String();
        } catch (\Throwable) {
            return null;
        }
    }
}
