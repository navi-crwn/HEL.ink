<?php

namespace App\Services;

/** A new API key is refused: the account has the most keys it may have, or made too many in the last hour. */
final class ApiKeyRefused extends \RuntimeException
{
    /** @param  ?int  $retryAfter  seconds until it may be tried again; null when a key has to be revoked first */
    public function __construct(string $message, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }
}
