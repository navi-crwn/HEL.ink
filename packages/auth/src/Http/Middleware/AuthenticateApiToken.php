<?php

namespace Hop\Auth\Http\Middleware;

use Closure;
use Hop\Auth\ApiLimits;
use Hop\Auth\Models\ApiToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `hop.token[:scope[,scope…]]`: Bearer keys from the shared api_tokens table.
 * It checks the key (and its expiry), the account (suspended or not) and the
 * scope, then counts the request against the account's allowance (ApiLimits)
 * and lets it through. With several scopes any one of them is enough.
 *
 * Refused keys are counted per IP address. The key is looked up first, so a
 * valid key is never refused for what others at its address send.
 */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next, ?string ...$scopes): Response
    {
        $header = (string) $request->header('Authorization', '');
        if (! str_starts_with($header, 'Bearer ')) {
            return $this->refuseKey($request, 'Missing or invalid Authorization header. Use: Authorization: Bearer YOUR_TOKEN');
        }
        $token = ApiToken::findByPlainToken(substr($header, 7));
        if (! $token) {
            return $this->refuseKey($request, 'Invalid API token');
        }
        if (! $token->isValid()) {
            return $this->refuseKey($request, 'API token has expired');
        }
        $user = $token->user;
        if (! $user || (method_exists($user, 'isSuspended') ? $user->isSuspended() : ($user->status ?? 'active') === 'suspended')) {
            return $this->fail(403, 'Forbidden', 'Account suspended');
        }
        $write = ! in_array($request->getMethod(), ['GET', 'HEAD'], true);
        $scopes = array_values(array_filter($scopes));
        if ($scopes !== [] && ! array_filter($scopes, fn (string $scope) => $token->can($scope))) {
            return ApiLimits::peek($token, $write)->addTo(
                $this->fail(403, 'Forbidden', 'This token does not have the '.implode(' or ', $scopes).' scope')
            );
        }
        $usage = ApiLimits::take($token, $write);
        if (! $usage->allowed) {
            return $usage->addTo($this->tooMany("Rate limit of {$usage->limit} {$usage->name} exceeded", $usage->reset));
        }
        $token->markAsUsed();
        $request->attributes->set('api_user', $user);
        $request->attributes->set('api_token', $token);
        $request->setUserResolver(fn () => $user);

        return $usage->addTo($next($request));
    }

    /** 401 for a missing, unknown or expired key; 429 once an address has sent too many of them. */
    private function refuseKey(Request $request, string $message): JsonResponse
    {
        $usage = ApiLimits::takeRefused((string) $request->ip());
        if (! $usage->allowed) {
            return $this->tooMany('Too many requests without a valid API token from this address', $usage->reset)->header('Retry-After', (string) $usage->reset);
        }

        return $this->fail(401, 'Unauthorized', $message);
    }

    private function tooMany(string $message, int $wait): JsonResponse
    {
        return $this->fail(429, 'Rate Limit Exceeded', $message, ['retry_after' => $wait]);
    }

    private function fail(int $status, string $error, string $message, array $extra = []): JsonResponse
    {
        return response()->json(['success' => false, 'error' => $error, 'message' => $message] + $extra, $status);
    }
}
