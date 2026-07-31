<?php

declare(strict_types=1);

namespace Stayio\Core\Exceptions;

use RuntimeException;

/**
 * An error with a deliberate HTTP status. Anything else is a 500.
 */
class HttpException extends RuntimeException
{
    /**
     * @param array<string, mixed> $extra Merged into the JSON body by the
     *        Handler. Used to carry machine-readable detail alongside the
     *        message — notably `code: TOKEN_EXPIRED`, which tells the client
     *        this 401 is worth a silent refresh rather than a trip to login.
     */
    public function __construct(
        string $message,
        private readonly int $status = 400,
        private readonly array $extra = [],
    ) {
        parent::__construct($message);
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    /**
     * @return array<string, mixed>
     */
    public function getExtra(): array
    {
        return $this->extra;
    }

    public static function notFound(string $what): self
    {
        return new self($what . ' not found', 404);
    }

    /**
     * 409: the request is well formed but the record is in the wrong state —
     * bumping a ticket nobody has started, sending an order twice.
     */
    public static function conflict(string $message): self
    {
        return new self($message, 409);
    }
}
