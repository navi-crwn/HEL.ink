<?php

namespace App\Http\Middleware;

use Hop\Safety\ClientAddress;
use Illuminate\Routing\Middleware\ThrottleRequests;

/** `throttle`, with a guest counted per ClientAddress::group(): one counter for all addresses of an IPv6 connection. */
class ThrottlePerVisitor extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        if ($request->user() || ! $request->route()) {
            return parent::resolveRequestSignature($request);
        }

        return sha1($request->route()->getDomain().'|'.ClientAddress::group($request->ip()));
    }
}
