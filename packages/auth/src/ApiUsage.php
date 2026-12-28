<?php

namespace Hop\Auth;

use Symfony\Component\HttpFoundation\Response;

/** What is left of an account's API allowance, in the window closest to its end. */
final class ApiUsage
{
    public function __construct(
        public readonly bool $allowed,
        public readonly int $limit,
        public readonly int $remaining,
        /** Seconds until the window starts again. */
        public readonly int $reset,
        /** What the limit counts: "requests per minute", "writes per hour", … */
        public readonly string $name,
    ) {}

    /** Puts the RateLimit-* and X-RateLimit-* headers on an answer, and Retry-After when the request was refused. */
    public function addTo(Response $response): Response
    {
        foreach (['RateLimit-', 'X-RateLimit-'] as $prefix) {
            $response->headers->set($prefix.'Limit', (string) $this->limit);
            $response->headers->set($prefix.'Remaining', (string) $this->remaining);
        }
        $response->headers->set('RateLimit-Reset', (string) $this->reset);
        $response->headers->set('X-RateLimit-Reset', (string) (now()->getTimestamp() + $this->reset));
        if (! $this->allowed) {
            $response->headers->set('Retry-After', (string) $this->reset);
        }

        return $response;
    }
}
