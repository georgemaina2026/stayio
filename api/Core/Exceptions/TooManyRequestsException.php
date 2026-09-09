<?php

declare(strict_types=1);

namespace Stayio\Core\Exceptions;

/**
 * 429, carrying how long to wait.
 *
 * A distinct class so the Handler can set a real `Retry-After` header. Putting
 * the number only in the JSON body would leave every generic HTTP client —
 * including the browser's own retry behaviour and anything monitoring the
 * endpoint — with nothing to read, and `Retry-After` is the standard place to
 * look.
 */
final class TooManyRequestsException extends HttpException
{
    public function __construct(string $message, private readonly int $retryAfter)
    {
        // Also in the body: the ExtJS client reads JSON, not headers, and it is
        // what puts a usable number in front of the person at the terminal.
        parent::__construct($message, 429, ['retry_after' => $retryAfter]);
    }

    public function getRetryAfter(): int
    {
        return $this->retryAfter;
    }
}
